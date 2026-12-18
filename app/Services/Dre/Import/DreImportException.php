<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use RuntimeException;

/** Recusa da importação de planilha do DRE, com mensagem pronta para a tela (sem detalhe técnico). */
final class DreImportException extends RuntimeException {}
