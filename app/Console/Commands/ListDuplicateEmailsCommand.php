<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserWorkspace;
use App\Support\EmailAddress;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

/**
 * SOMENTE LEITURA: lista as contas cujo e-mail só difere em maiúsculas ou espaços (lower(trim(email))), com ids e
 * empresas, para a unificação ser decidida à mão. Não altera nada. Roda no inquilino corrente; para todos:
 * `php artisan tenants:run "users:duplicate-emails"`.
 */
class ListDuplicateEmailsCommand extends Command
{
    protected $signature = 'users:duplicate-emails';

    protected $description = 'Lista (somente leitura) contas com o mesmo e-mail a menos de maiúsculas e espaços';

    public function handle(TenantManager $tenants): int
    {
        $groups = User::query()
            ->with(['workspaces.company:id,name'])
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'company_id', 'is_active', 'password_set_at', 'created_at'])
            ->groupBy(fn (User $user) => EmailAddress::normalize($user->email))
            ->filter(fn ($users) => $users->count() > 1)
            ->sortKeys();

        $tenant = $tenants->current()->key;

        if ($groups->isEmpty()) {
            $this->info("Inquilino {$tenant}: nenhum e-mail duplicado.");

            return self::SUCCESS;
        }

        $this->warn("Inquilino {$tenant}: {$groups->count()} e-mail(s) com mais de uma conta. Nada foi alterado.");

        foreach ($groups as $email => $users) {
            $this->newLine();
            $this->line("<options=bold>{$email}</> ({$users->count()} contas)");
            $this->table(
                ['Conta', 'E-mail gravado', 'Nome', 'Empresas', 'Equipe', 'Ativa', 'Senha definida', 'Criada em'],
                $users->map(fn (User $user) => [
                    "#{$user->id}",
                    '"'.$user->email.'"',
                    $user->name,
                    $this->companies($user),
                    $user->workspaces->contains(fn (UserWorkspace $w) => $w->isTalents()) ? 'sim' : 'não',
                    $user->is_active ? 'sim' : 'não',
                    $user->password_set_at ? 'sim' : 'não',
                    $user->created_at?->format('d/m/Y H:i'),
                ])->all(),
            );
        }

        return self::SUCCESS;
    }

    private function companies(User $user): string
    {
        $names = $user->workspaces
            ->filter(fn (UserWorkspace $w) => $w->isCompany() && $w->company !== null)
            ->map(fn (UserWorkspace $w) => "{$w->company->name} (#{$w->company_id})")
            ->values();

        return $names->isEmpty() ? '—' : $names->implode(', ');
    }
}
