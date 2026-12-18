<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Dre\Import\DreImportStore;
use Illuminate\Console\Command;

/** Apaga planilhas de importação do DRE não confirmadas nem canceladas há mais de 24 h (disco privado do inquilino). */
class DrePruneImportsCommand extends Command
{
    protected $signature = 'dre:prune-imports';

    protected $description = 'Apaga as planilhas temporárias de importação do DRE com mais de 24 h';

    public function handle(DreImportStore $store): int
    {
        $removed = $store->prune();
        $this->info($removed === 1 ? '1 arquivo apagado.' : $removed.' arquivos apagados.');

        return self::SUCCESS;
    }
}
