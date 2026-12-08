<?php

namespace App\Console\Commands\Tenants;

use App\Enums\UserRole;
use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Cria o primeiro Owner (Admin) da equipe interna de um inquilino e envia o convite para definir
 * a senha (link já com o prefixo do inquilino). Depois disso, a equipe é gerida pela tela Equipe.
 */
class TenantsCreateOwnerCommand extends Command
{
    protected $signature = 'tenants:create-owner
        {tenant : Chave do inquilino (ex.: passeg)}
        {--name= : Nome do Owner}
        {--email= : E-mail do Owner}
        {--no-mail : Não envia o convite (mostra o link no terminal)}';

    protected $description = 'Cria o primeiro Owner da equipe interna de um inquilino';

    public function handle(TenantManager $tenants, WorkspaceManager $workspaces): int
    {
        $tenant = $tenants->find((string) $this->argument('tenant'));
        if ($tenant === null || $tenant->isDefault) {
            $this->error('Informe um inquilino que não seja o padrão.');

            return self::INVALID;
        }

        $data = ['name' => (string) $this->option('name'), 'email' => Str::lower(trim((string) $this->option('email')))];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ], [], ['name' => 'nome', 'email' => 'e-mail']);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::INVALID;
        }

        if (! $tenants->isAvailable($tenant)) {
            $this->error("O banco do inquilino {$tenant->key} não está pronto (tenants:create-database e tenants:migrate).");

            return self::FAILURE;
        }

        return $tenants->run($tenant, function () use ($data, $workspaces, $tenant) {
            if (User::query()->where('email', $data['email'])->exists()) {
                $this->error("Já existe uma conta com {$data['email']} em {$tenant->name()}.");

                return self::FAILURE;
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make(Str::password(32)),
                'role' => UserRole::SuperAdmin,
                'company_id' => null,
                'email_verified_at' => now(),
                'is_active' => true,
            ]);
            $workspaces->createTalentsWorkspace($user, isOwner: true, isActive: true);
            $workspaces->syncLegacyUserColumns($user);

            $token = InvitationPassword::createToken($user);
            $url = InvitationPassword::setPasswordUrl($user, $token);

            if ($this->option('no-mail')) {
                $this->info("Owner criado em {$tenant->name()}. Link para definir a senha:");
                $this->line($url);
            } else {
                Mail::to($user->email)->send(new UserInvitationMail($user, null, $url));
                $this->info("Owner criado em {$tenant->name()}; convite enviado para {$user->email}.");
            }

            return self::SUCCESS;
        });
    }
}
