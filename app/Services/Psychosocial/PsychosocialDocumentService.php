<?php

declare(strict_types=1);

namespace App\Services\Psychosocial;

use App\Exceptions\PsychosocialDocumentException;
use App\Models\PsychosocialAccessLog;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialDocumentVersion;
use App\Models\Survey;
use App\Models\User;
use App\Services\ExecutiveBriefSnapshotBuilder;
use App\Services\ReportGenerator;
use App\Support\CanonicalJson;
use App\Support\TalentsLogoDataUri;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Ciclo de vida dos documentos (resumo executivo, subsídio AEP/PGR e Inventário de Riscos Psicossocial):
 * liberar congela o snapshot numa versão released, e o PDF é sempre a impressão desse snapshot. Fluxo: liberar versão →
 * publicar, sem etapa de validação. Versões validadas e dossiês já emitidos ficam no banco só como histórico.
 */
class PsychosocialDocumentService
{
    public const DISK = 'local';

    /** Nome de arquivo dos tipos que não geram mais versão nova (histórico já emitido continua baixando). */
    private const HISTORICAL_FILES = [
        PsychosocialDocument::TYPE_EVIDENCE_DOSSIER => 'dossie-evidencias',
    ];

    /** @var array<string, array{builder: class-string<DocumentSnapshotBuilder>, view: string, prefix: string, file: string, label: string}> */
    private const TYPES = [
        PsychosocialDocument::TYPE_EXECUTIVE_BRIEF => [
            'builder' => ExecutiveBriefSnapshotBuilder::class,
            'view' => 'psychosocial.executive_brief',
            'prefix' => 'RE',
            'file' => 'resumo-executivo',
            'label' => 'Resumo executivo',
        ],
        PsychosocialDocument::TYPE_PGR_SUBSIDY => [
            'builder' => PgrSubsidySnapshotBuilder::class,
            'view' => 'psychosocial.pgr_subsidy',
            'prefix' => 'SUB',
            'file' => 'subsidio-aep-pgr',
            'label' => 'Inventário de Riscos PGR',
        ],
        PsychosocialDocument::TYPE_TECHNICAL_REPORT => [
            'builder' => TechnicalReportSnapshotBuilder::class,
            'view' => 'psychosocial.technical_report',
            'prefix' => 'RT',
            'file' => 'inventario-riscos-psicossocial',
            'label' => 'Inventário de Riscos Psicossocial',
        ],
    ];

    /** Documentos finais do fluxo V11 (Caderno §12). Subsídio AEP/PGR fica só nas campanhas antigas. */
    public const FINAL_TYPES = [
        PsychosocialDocument::TYPE_EXECUTIVE_BRIEF,
        PsychosocialDocument::TYPE_TECHNICAL_REPORT,
    ];

    public function __construct(private readonly ReportGenerator $reportGenerator) {}

    /**
     * @return list<string>
     */
    public static function supportedTypes(): array
    {
        return array_keys(self::TYPES);
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type]['label'] ?? $type;
    }

    public function release(Survey $survey, string $type): PsychosocialDocumentVersion
    {
        $builder = $this->builder($type);
        $builder->assertReleasable($survey);
        $snapshot = $builder->build($survey);

        $version = DB::transaction(function () use ($survey, $type, $builder, $snapshot): PsychosocialDocumentVersion {
            $document = $this->lockedDocument($survey, $type);
            $versionNumber = $this->nextVersionNumber($document);

            $version = PsychosocialDocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_number' => $versionNumber,
                'public_identifier' => $this->publicIdentifier($survey, $type, $versionNumber),
                'kind' => PsychosocialDocumentVersion::KIND_RELEASED,
                'method_version_id' => $survey->method_version_id,
                'instrument_version_id' => $survey->instrument_version_id,
                'snapshot_schema' => $builder->schema(),
                'snapshot' => $snapshot,
                'snapshot_sha256' => CanonicalJson::sha256($snapshot),
                'content_sha256' => self::contentHash($snapshot),
                // Coluna mantida por compatibilidade com o histórico (o model exige o selo da versão liberada);
                // não aparece mais na interface nem no PDF.
                'seal' => PsychosocialDocumentVersion::SEAL_PENDING_VALIDATION,
                'pdf_status' => PsychosocialDocumentVersion::PDF_QUEUED,
            ]);

            $document->update(['current_version_id' => $version->id]);

            return $version;
        });

        $this->printPdf($version, $type);

        return $version->fresh();
    }

    public function currentVersion(Survey $survey, string $type): ?PsychosocialDocumentVersion
    {
        return PsychosocialDocument::query()
            ->where('survey_id', $survey->id)
            ->where('type', $type)
            ->first()
            ?->currentVersion;
    }

    /**
     * Situação da versão atual (versões validadas antigas aparecem como qualquer versão: o selo saiu da interface).
     *
     * @return array{type: string, label: string, version_number: int, pdf_status: ?string, released_at: ?string, ready: bool}|null
     */
    public function currentVersionSummary(Survey $survey, string $type): ?array
    {
        $version = $this->currentVersion($survey, $type);

        return $version ? [
            'type' => $type,
            'label' => self::label($type),
            'version_number' => $version->version_number,
            'pdf_status' => $version->pdf_status,
            'released_at' => $version->created_at?->toIso8601String(),
            'ready' => $version->pdf_status === PsychosocialDocumentVersion::PDF_READY,
        ] : null;
    }

    /**
     * Entrega o arquivo gravado de uma versão. Nunca chama o DomPDF nem regenera.
     *
     * @param  bool  $inline  true = visualizar no navegador/modal; false = forçar download
     */
    public function download(
        PsychosocialDocumentVersion $version,
        User $user,
        ?string $ip,
        bool $inline = false,
    ): StreamedResponse {
        if ($version->pdf_status === PsychosocialDocumentVersion::PDF_QUEUED) {
            throw new PsychosocialDocumentException('O PDF desta versão está em preparação.');
        }

        if ($version->pdf_status !== PsychosocialDocumentVersion::PDF_READY) {
            throw new PsychosocialDocumentException('O PDF desta versão não foi gerado. Libere uma nova versão.');
        }

        $disk = Storage::disk(self::DISK);
        if (! $version->pdf_path || ! $disk->exists($version->pdf_path)) {
            throw new PsychosocialDocumentException('O arquivo desta versão não foi encontrado.');
        }

        $bytes = $disk->get($version->pdf_path);
        if (! hash_equals((string) $version->pdf_sha256, hash('sha256', (string) $bytes))) {
            throw new PsychosocialDocumentException('O arquivo desta versão não confere com o hash registrado.');
        }

        $document = $version->document;
        PsychosocialAccessLog::query()->create([
            'user_id' => $user->id,
            'company_id' => $document->company_id,
            'survey_id' => $document->survey_id,
            'resource' => 'document_download',
            'document_version_id' => $version->id,
            'ip' => $ip,
        ]);

        $file = self::TYPES[$document->type]['file'] ?? self::HISTORICAL_FILES[$document->type] ?? 'documento';
        $filename = $file.'-'.$version->public_identifier.'.pdf';
        $disposition = ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"';

        return response()->stream(
            function () use ($bytes): void {
                echo $bytes;
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition,
            ],
        );
    }

    /**
     * PDF ao vivo a partir do snapshot atual (sem congelar versão) — para o modal de pré-visualização.
     */
    public function preview(Survey $survey, string $type): SymfonyResponse
    {
        $config = $this->config($type);
        $builder = $this->builder($type);
        $snapshot = $builder->build($survey);

        $pdf = Pdf::loadView($config['view'], [
            'snapshot' => $snapshot,
            'logoBase64' => TalentsLogoDataUri::get(),
            'meta' => [
                'version_number' => null,
                'public_identifier' => 'prévia',
            ],
        ])->setPaper('a4');
        $bytes = $this->reportGenerator->applyDompdfOptions($pdf)->output();
        $filename = $config['file'].'-previa.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function renderHtml(string $type, array $snapshot): string
    {
        return view($this->config($type)['view'], ['snapshot' => $snapshot])->render();
    }

    /**
     * Hash do conteúdo da versão. A fórmula guarda a chave `validation_block` (sempre nula agora) para que o hash das
     * versões novas siga comparável ao das já emitidas.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public static function contentHash(array $snapshot): string
    {
        return CanonicalJson::sha256(['snapshot' => $snapshot, 'validation_block' => null]);
    }

    private function printPdf(PsychosocialDocumentVersion $version, string $type): void
    {
        $path = sprintf(
            'psychosocial-documents/%d/%s/v%d-%s.pdf',
            $version->document->survey_id,
            $type,
            $version->version_number,
            $version->public_identifier,
        );
        $disk = Storage::disk(self::DISK);

        try {
            $pdf = Pdf::loadView($this->config($type)['view'], [
                'snapshot' => $version->snapshot,
                'logoBase64' => TalentsLogoDataUri::get(),
                // Identificação da versão no rodapé; não entra no hash do conteúdo (que é só o snapshot).
                'meta' => [
                    'version_number' => $version->version_number,
                    'public_identifier' => $version->public_identifier,
                ],
            ])->setPaper('a4');
            $bytes = $this->reportGenerator->applyDompdfOptions($pdf)->output();

            if (! $disk->put($path, $bytes)) {
                throw new PsychosocialDocumentException('Não foi possível gravar o arquivo do PDF.');
            }

            $version->update([
                'pdf_status' => PsychosocialDocumentVersion::PDF_READY,
                'pdf_path' => $path,
                'pdf_sha256' => hash('sha256', $bytes),
                'pdf_error' => null,
            ]);
        } catch (Throwable $exception) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }

            Log::warning('Falha ao gerar o PDF de documento psicossocial.', [
                'version_id' => $version->id,
                'type' => $type,
                'error' => $exception->getMessage(),
            ]);

            $version->update([
                'pdf_status' => PsychosocialDocumentVersion::PDF_FAILED,
                'pdf_path' => null,
                'pdf_sha256' => null,
                'pdf_error' => Str::limit($exception->getMessage(), 1000),
            ]);
        }
    }

    private function lockedDocument(Survey $survey, string $type): PsychosocialDocument
    {
        $document = PsychosocialDocument::query()->firstOrCreate(
            ['survey_id' => $survey->id, 'type' => $type],
            ['company_id' => $survey->company_id],
        );

        return PsychosocialDocument::query()->lockForUpdate()->findOrFail($document->id);
    }

    private function nextVersionNumber(PsychosocialDocument $document): int
    {
        return (int) $document->versions()->max('version_number') + 1;
    }

    private function publicIdentifier(Survey $survey, string $type, int $versionNumber): string
    {
        return sprintf('%s-%d-%d-%s', $this->config($type)['prefix'], $survey->id, $versionNumber, Str::upper(Str::random(8)));
    }

    private function builder(string $type): DocumentSnapshotBuilder
    {
        return app($this->config($type)['builder']);
    }

    /**
     * @return array{builder: class-string<DocumentSnapshotBuilder>, view: string, prefix: string, file: string, label: string}
     */
    private function config(string $type): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new PsychosocialDocumentException("Tipo de documento não suportado nesta fase: «{$type}».");
        }

        return self::TYPES[$type];
    }
}
