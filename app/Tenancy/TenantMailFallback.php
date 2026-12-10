<?php

namespace App\Tenancy;

use App\Models\MailSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Schema;

/**
 * Único ponto em que um inquilino sem SMTP próprio usa o SMTP salvo no painel do inquilino principal (Talents).
 *
 * Fallback explícito e de leitura: lê só a linha de `mail_settings` do inquilino principal (fora do filtro de
 * inquilino, de propósito) e a aplica à configuração do processo. Não grava nada, não troca de inquilino. A senha
 * continua cifrada no banco com a chave do principal: aqui é decifrada com essa chave só em memória e nunca vai a log.
 * Sem SMTP no principal também, nada muda (fica o MAIL_* do .env).
 */
final class TenantMailFallback
{
    /** @return bool true quando o SMTP do principal foi aplicado */
    public static function apply(Tenant $source, Encrypter $sourceEncrypter): bool
    {
        if (! Schema::hasTable('mail_settings')) {
            return false;
        }

        $row = MailSetting::withoutTenantScope()->where('tenant_key', $source->key)->orderBy('id')->first();
        if ($row === null || ! $row->is_enabled || empty($row->host)) {
            return false;
        }

        $cipher = $row->getRawOriginal('password');
        if (! is_string($cipher) || $cipher === '') {
            return false;
        }

        try {
            $password = $sourceEncrypter->decryptString($cipher);
        } catch (DecryptException) {
            return false;
        }

        if ($password === '') {
            return false;
        }

        MailSetting::applyToConfig($row, $password);

        return true;
    }
}
