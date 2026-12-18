<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Admin\Finance\Dre\Concerns\DrePermissions;
use App\Http\Controllers\Controller;
use App\Services\Dre\Import\DreImportException;
use App\Services\Dre\Import\DreImportStore;
use App\Services\Dre\Import\DreSpreadsheetImport;
use App\Services\Dre\Import\DreTemplateExporter;
use App\Tenancy\TenantBrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Importação de lançamentos do DRE por planilha (PRD 7.10.8): modelo do ano para baixar, envio com prévia (nada
 * gravado), nova prévia em outro ano, confirmação (grava pelo DreEntryWriter) e cancelamento. Respostas em JSON para
 * o modal; mensagens sem detalhe técnico. Só com «Editar» no DRE (rota); PASSEG sem DRE (404).
 */
class DreImportController extends Controller
{
    use DrePermissions;

    public function template(Request $request, DreTemplateExporter $exporter): Response
    {
        $year = $this->dreYear($request);

        return response($exporter->render($year, TenantBrand::legalName()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="dre-modelo-lancamentos-'.$year.'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function upload(Request $request, DreImportStore $store, DreSpreadsheetImport $import): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.DreImportStore::MAX_KILOBYTES],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'file.required' => 'Escolha a planilha.',
            'file.file' => 'Não foi possível receber o arquivo. Tente de novo.',
            'file.uploaded' => 'Não foi possível receber o arquivo (até 5 MB). Tente de novo.',
            'file.max' => 'O arquivo passa de 5 MB.',
            'year.*' => 'Ano inválido.',
        ]);

        return $this->respond(function () use ($request, $store, $import, $data) {
            $stored = $store->store($request->file('file'), $request->user());
            try {
                return $import->preview($stored['token'], $request->user(), isset($data['year']) ? (int) $data['year'] : null);
            } catch (Throwable $e) {
                $store->forget($stored['token']);
                throw $e;
            }
        });
    }

    public function preview(Request $request, string $token, DreSpreadsheetImport $import): JsonResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']], ['year.*' => 'Ano inválido.'])['year'];

        return $this->respond(fn () => $import->preview($token, $request->user(), $year));
    }

    public function confirm(Request $request, string $token, DreSpreadsheetImport $import): JsonResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']], ['year.*' => 'Ano inválido.'])['year'];

        return $this->respond(fn () => ['summary' => $import->confirm($token, $request->user(), $year)]);
    }

    public function cancel(Request $request, string $token, DreImportStore $store): JsonResponse
    {
        $store->forget($token);

        return response()->json(['ok' => true]);
    }

    /** @param callable(): array<string, mixed> $callback */
    private function respond(callable $callback): JsonResponse
    {
        try {
            return response()->json($callback());
        } catch (DreImportException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::warning('dre.import.failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return response()->json(['message' => 'Não foi possível ler a planilha. Confira o arquivo e tente de novo.'], 422);
        }
    }
}
