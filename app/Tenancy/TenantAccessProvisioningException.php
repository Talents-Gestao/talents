<?php

namespace App\Tenancy;

use RuntimeException;

/** O login no inquilino vinculado não pôde ser criado ou atualizado; a mensagem vai para o admin. */
class TenantAccessProvisioningException extends RuntimeException {}
