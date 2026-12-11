<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Convite não enviado por um motivo conhecido, com mensagem já escrita para a tela (ex.: SMTP não configurado em
 * produção). Qualquer outra falha de envio mostra só uma mensagem genérica; o detalhe técnico vai para o log.
 */
class InvitationNotSentException extends RuntimeException {}
