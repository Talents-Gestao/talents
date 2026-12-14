<?php

declare(strict_types=1);

namespace App\Services\Dre;

use RuntimeException;

/** Regra do DRE recusada (mês fechado, conta desativada, conta com lançamento…). A mensagem vai para a tela. */
final class DreException extends RuntimeException {}
