<?php

namespace App\Models;

use App\Concerns\SafelyDecryptsAttributes;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantMailFallback;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class MailSetting extends Model
{
    use BelongsToTenant;
    use SafelyDecryptsAttributes;

    protected $fillable = [
        'host',
        'port',
        'encryption',
        'username',
        'password',
        'from_address',
        'from_name',
        'is_enabled',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'is_enabled' => 'boolean',
            'port' => 'integer',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): ?self
    {
        return static::query()->orderBy('id')->first();
    }

    /**
     * Senha SMTP descriptografada; null se vazia ou ilegível com a APP_KEY atual.
     */
    public function safePassword(): ?string
    {
        $password = $this->safeDecrypt('password');

        return ($password !== null && $password !== '') ? $password : null;
    }

    /**
     * SMTP configurado e ligado no painel (com senha legível): só então os avisos do NR-1 também saem por e-mail.
     */
    public static function smtpConfigured(): bool
    {
        if (! Schema::hasTable('mail_settings')) {
            return false;
        }

        $row = static::current();

        return $row !== null && $row->is_enabled && ! empty($row->host) && $row->safePassword() !== null;
    }

    public static function applyToRuntimeConfig(): void
    {
        if (! Schema::hasTable('mail_settings')) {
            return;
        }

        $row = static::current();
        if (! $row || ! $row->is_enabled || empty($row->host)) {
            return;
        }

        $password = $row->safePassword();
        if ($password === null) {
            return;
        }

        static::applyToConfig($row, $password);
    }

    /**
     * Grava o SMTP da linha na configuração do processo (a senha só vive em memória, nunca em log).
     * Usado também pelo fallback explícito da Talents para inquilinos sem SMTP ({@see TenantMailFallback}).
     */
    public static function applyToConfig(self $row, string $password): void
    {
        $encryption = $row->encryption;
        if ($encryption === '') {
            $encryption = null;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $row->host,
            'mail.mailers.smtp.port' => (int) $row->port,
            'mail.mailers.smtp.encryption' => $encryption,
            'mail.mailers.smtp.username' => $row->username,
            'mail.mailers.smtp.password' => $password,
            'mail.mailers.smtp.timeout' => null,
            'mail.from.address' => $row->from_address ?: config('mail.from.address'),
            'mail.from.name' => $row->from_name ?: config('mail.from.name'),
        ]);
    }
}
