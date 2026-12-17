<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Arquivo da importação de planilha do DRE entre a pré-visualização e a confirmação: confere o tipo real (não só a
 * extensão), recusa macro, guarda no disco privado do inquilino (pasta temporária) e apaga ao confirmar, ao cancelar
 * ou depois de 24 h ({@see prune}, também pela rotina dre:prune-imports). A sessão liga o token ao usuário que enviou.
 */
final class DreImportStore
{
    public const DIRECTORY = 'dre-imports';

    public const MAX_KILOBYTES = 5120;

    public const TTL_HOURS = 24;

    private const SESSION_KEY = 'dre_imports';

    /** @return array{token: string, name: string, extension: string} */
    public function store(UploadedFile $file, User $user): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (in_array($extension, ['xlsm', 'xltm', 'xlsb', 'xla', 'xlam'], true)) {
            throw new DreImportException('Planilhas com macro não são aceitas. Salve como .xlsx (Pasta de Trabalho do Excel) e envie de novo.');
        }
        if (! in_array($extension, ['xlsx', 'csv'], true)) {
            throw new DreImportException('Envie um arquivo .xlsx ou .csv.');
        }
        if ($file->getSize() > self::MAX_KILOBYTES * 1024) {
            throw new DreImportException('O arquivo passa de 5 MB.');
        }

        $path = (string) $file->getRealPath();
        $extension === 'xlsx' ? $this->guardXlsx($path) : $this->guardCsv($path);

        $this->prune();
        $token = (string) Str::uuid();
        Storage::disk('local')->putFileAs(self::DIRECTORY, $file, $token.'.'.$extension);

        $name = Str::limit(preg_replace('/[^\pL\pN ._()-]/u', '', $file->getClientOriginalName()) ?: 'planilha.'.$extension, 120, '');
        session()->put(self::SESSION_KEY.'.'.$token, [
            'user_id' => $user->id,
            'name' => $name,
            'extension' => $extension,
            'created_at' => now()->timestamp,
        ]);

        return ['token' => $token, 'name' => $name, 'extension' => $extension];
    }

    /** @return array{path: string, name: string, extension: string} */
    public function get(string $token, User $user): array
    {
        $meta = Str::isUuid($token) ? session()->get(self::SESSION_KEY.'.'.$token) : null;
        $relative = self::DIRECTORY.'/'.$token.'.'.($meta['extension'] ?? 'x');
        if (! is_array($meta) || (int) $meta['user_id'] !== (int) $user->id
            || now()->timestamp - (int) $meta['created_at'] > self::TTL_HOURS * 3600
            || ! Storage::disk('local')->exists($relative)) {
            throw new DreImportException('A importação expirou. Envie a planilha de novo.');
        }

        return ['path' => Storage::disk('local')->path($relative), 'name' => (string) $meta['name'], 'extension' => (string) $meta['extension']];
    }

    public function forget(string $token): void
    {
        if (! Str::isUuid($token)) {
            return;
        }
        $meta = session()->pull(self::SESSION_KEY.'.'.$token);
        foreach (['xlsx', 'csv'] as $extension) {
            if (! is_array($meta) || $meta['extension'] === $extension) {
                Storage::disk('local')->delete(self::DIRECTORY.'/'.$token.'.'.$extension);
            }
        }
    }

    /** Apaga os arquivos deixados para trás há mais de 24 h. */
    public function prune(): int
    {
        $disk = Storage::disk('local');
        $limit = now()->subHours(self::TTL_HOURS)->timestamp;
        $removed = 0;
        foreach ($disk->files(self::DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
                $removed++;
            }
        }

        return $removed;
    }

    /** .xlsx de verdade: pacote zip com a pasta de trabalho, sem projeto VBA e sem tipo «macroEnabled». */
    private function guardXlsx(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new DreImportException('O arquivo não é uma planilha .xlsx válida.');
        }
        try {
            $types = (string) $zip->getFromName('[Content_Types].xml');
            if ($types === '' || $zip->locateName('xl/workbook.xml') === false) {
                throw new DreImportException('O arquivo não é uma planilha .xlsx válida.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_contains(strtolower((string) $zip->getNameIndex($i)), 'vbaproject')) {
                    throw new DreImportException('Planilhas com macro não são aceitas. Salve como .xlsx sem macros e envie de novo.');
                }
            }
            if (stripos($types, 'macroEnabled') !== false) {
                throw new DreImportException('Planilhas com macro não são aceitas. Salve como .xlsx sem macros e envie de novo.');
            }
        } finally {
            $zip->close();
        }
    }

    /** .csv de verdade: texto, sem bytes binários. */
    private function guardCsv(string $path): void
    {
        $head = (string) file_get_contents($path, false, null, 0, 8192);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (str_contains($head, "\0") || ! (str_starts_with($mime, 'text/') || in_array($mime, ['application/csv', 'application/x-empty'], true))) {
            throw new DreImportException('O arquivo não é um .csv válido.');
        }
    }
}
