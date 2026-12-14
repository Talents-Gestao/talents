<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Company\CreateCompanyWithAdmin;
use App\Actions\Leads\CreateLandingInterestSubmission;
use App\Enums\LandingInterestSource;
use App\Http\Controllers\Controller;
use App\Models\LandingInterestSubmission;
use App\Models\User;
use App\Support\Companies\CompanyAdminAccount;
use App\Support\Nr1ActionPlanQuotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LandingInterestSubmissionController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'string', Rule::enum(LandingInterestSource::class)],
            'qualified' => ['nullable', 'string', Rule::in(['yes', 'no', 'pending'])],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
        ], [
            'created_to.after_or_equal' => 'A data final deve ser igual ou posterior à data inicial.',
        ]);

        $filters = [
            'search' => trim((string) ($validated['search'] ?? '')),
            'source' => (string) ($validated['source'] ?? ''),
            'qualified' => (string) ($validated['qualified'] ?? ''),
            'created_from' => (string) ($validated['created_from'] ?? ''),
            'created_to' => (string) ($validated['created_to'] ?? ''),
        ];

        $paginator = LandingInterestSubmission::query()
            ->with(['creator:id,name', 'assignee:id,name', 'convertedCompany:id,name'])
            ->filtered($filters)
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (LandingInterestSubmission $s) => self::submissionRow($s));

        return Inertia::render('Admin/LandingInterest/Index', [
            'submissions' => self::scrubPaginatorArray($paginator->toArray()),
            'sourceOptions' => LandingInterestSource::options(),
            'correspondentUsers' => $this->correspondentUsers($request->user()),
            'filters' => $filters,
            // «Orçamentos solicitados» do NR-1, de todas as empresas (mesmo modal do Plano de ação). Só admin Talents
            // com acesso a Empresas: o pedido traz contato de quem pediu; sem a permissão, a prop nem chega.
            'actionPlanQuotes' => Nr1ActionPlanQuotes::canView($request->user())
                ? app(Nr1ActionPlanQuotes::class)->forAll($request->user())
                : null,
        ]);
    }

    public function store(Request $request, CreateLandingInterestSubmission $create): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'company' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
            'source' => ['required', 'string', Rule::enum(LandingInterestSource::class)],
            'assigned_to' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(function ($query) use ($actor): void {
                    $query->where('is_active', true)
                        ->where(function ($inner) use ($actor): void {
                            $inner->where('is_commercial', true);
                            if ($actor !== null) {
                                $inner->orWhere('id', $actor->id);
                            }
                        });
                }),
            ],
        ], [
            'assigned_to.exists' => 'Selecione um responsável comercial ativo.',
        ]);

        $submission = $create->execute($data, $actor);
        $assigneeName = $submission->assignee?->name;
        $createdForOther = $submission->assigned_to !== null
            && $actor !== null
            && (int) $submission->assigned_to !== (int) $actor->id;

        $success = $createdForOther && $assigneeName
            ? "Lead cadastrado para {$assigneeName}. Administradores e os perfis comerciais foram avisados."
            : 'Lead cadastrado com sucesso.';

        return redirect()
            ->route('admin.landing-interest.index')
            ->with('success', $success);
    }

    public function update(Request $request, LandingInterestSubmission $submission): RedirectResponse
    {
        if ($request->exists('is_qualified') && $request->input('is_qualified') === '') {
            $request->merge(['is_qualified' => null]);
        }

        $data = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:10000'],
            'is_qualified' => ['nullable', 'boolean'],
        ], [
            'admin_notes.max' => 'As anotações não podem ter mais de 10000 caracteres.',
            'is_qualified.boolean' => 'Informe se o lead está qualificado (Sim ou Não).',
        ]);

        $payload = [
            'admin_notes' => $data['admin_notes'] ?? null,
        ];

        if (array_key_exists('is_qualified', $data)) {
            $payload['is_qualified'] = $data['is_qualified'];
        }

        $submission->update($payload);

        return redirect()
            ->route('admin.landing-interest.index')
            ->with('success', 'Lead atualizado.');
    }

    /**
     * «Converter em cliente»: cria a empresa com os dados do lead pelo mesmo fluxo do cadastro de empresa
     * (primeiro company_admin + convite) e marca o lead como convertido. Um lead só é convertido uma vez.
     */
    public function convert(LandingInterestSubmission $submission, CreateCompanyWithAdmin $createCompany): RedirectResponse
    {
        $back = redirect()->route('admin.landing-interest.index');

        if ($submission->isConverted()) {
            return $back->with('error', 'Este lead já foi convertido em cliente.');
        }

        $email = mb_strtolower(trim((string) $submission->email));
        if ($email === '' || CompanyAdminAccount::isReserved($email)) {
            return $back->with('error', $email === ''
                ? 'O lead não tem e-mail; informe um e-mail antes de converter.'
                : CompanyAdminAccount::RESERVED_MESSAGE);
        }

        $companyName = trim((string) $submission->company) !== '' ? trim((string) $submission->company) : trim((string) $submission->name);

        $result = DB::transaction(function () use ($submission, $createCompany, $companyName, $email) {
            // Trava o lead: dois cliques ao mesmo tempo não criam duas empresas.
            $locked = LandingInterestSubmission::query()->whereKey($submission->id)->lockForUpdate()->first();
            if ($locked === null || $locked->isConverted()) {
                return null;
            }

            return $createCompany->execute(
                [
                    'name' => $companyName,
                    'contact_email' => $email,
                    'admin_name' => trim((string) $submission->name) ?: $companyName,
                    'is_active' => true,
                ],
                function ($company) use ($locked): void {
                    $locked->update([
                        'converted_company_id' => $company->id,
                        'converted_at' => now(),
                    ]);
                },
            );
        });

        if ($result === null) {
            return $back->with('error', 'Este lead já foi convertido em cliente.');
        }

        $registered = $result['linked'] && $result['admin']->hasCompletedRegistration();
        $message = "Lead convertido: empresa «{$companyName}» criada."
            .($registered ? ' Conta existente vinculada; o administrador já pode acessar pelo login atual.' : '')
            .match (true) {
                // Sem o texto da exceção (pode trazer host e porta do SMTP): o detalhe já foi para o log.
                $result['invitation_failed'] => $registered
                    ? ' O e-mail de aviso não pôde ser enviado.'
                    : ' O e-mail de convite não pôde ser enviado; reenvie em Acessos da empresa.',
                $registered => '',
                default => " O convite de acesso ao portal foi enviado para {$email}.",
            };

        return redirect()->route('admin.companies.show', $result['company'])->with('success', $message);
    }

    public function destroy(LandingInterestSubmission $submission): RedirectResponse
    {
        $name = $submission->name;
        $submission->delete();

        return redirect()
            ->route('admin.landing-interest.index')
            ->with('success', "Lead «{$name}» excluído.");
    }

    /**
     * @return array<string, mixed>
     */
    private static function submissionRow(LandingInterestSubmission $s): array
    {
        $source = $s->sourceEnum();

        return [
            'id' => $s->id,
            'name' => self::asUtf8String($s->name, ''),
            'email' => self::asUtf8String($s->email, ''),
            'phone' => self::asUtf8String($s->phone),
            'company' => self::asUtf8String($s->company),
            'message' => self::asUtf8String($s->message),
            'admin_notes' => self::asUtf8String($s->admin_notes),
            'is_qualified' => $s->is_qualified,
            'source' => $source->value,
            'source_label' => $source->label(),
            'created_by' => $s->created_by,
            'created_by_name' => self::asUtf8String($s->creator?->name),
            'assigned_to' => $s->assigned_to,
            'assigned_to_name' => self::asUtf8String($s->assignee?->name),
            'mail_sent_at' => $s->mail_sent_at?->toIso8601String(),
            'mail_error' => self::humanizeStoredMailError(self::asUtf8String($s->mail_error)),
            'converted_at' => $s->converted_at?->toIso8601String(),
            'converted_company' => $s->convertedCompany
                ? ['id' => $s->convertedCompany->id, 'name' => self::asUtf8String($s->convertedCompany->name, '')]
                : null,
            'created_at' => $s->created_at?->toIso8601String(),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Garante string UTF-8 válida para JSON/Inertia (evita null e bytes inválidos no htmlspecialchars interno).
     */
    private static function asUtf8String(mixed $value, ?string $whenEmpty = null): ?string
    {
        if ($value === null) {
            return $whenEmpty;
        }
        if (! is_string($value)) {
            $value = (string) $value;
        }
        if ($value === '') {
            return $whenEmpty;
        }

        $clean = mb_scrub($value, 'UTF-8');

        return $clean === '' ? $whenEmpty : $clean;
    }

    /**
     * Substitui erros técnicos antigos (ex.: TypeError do htmlspecialchars) por texto legível.
     */
    private static function humanizeStoredMailError(?string $error): ?string
    {
        if ($error === null || $error === '') {
            return $error;
        }

        if (str_contains($error, 'htmlspecialchars()')) {
            return 'Falha ao montar o e-mail de aviso (registro antigo; o envio já foi corrigido para novos leads).';
        }

        return $error;
    }

    /**
     * @param  array<string, mixed>  $paginator
     * @return array<string, mixed>
     */
    private static function scrubPaginatorArray(array $paginator): array
    {
        $links = $paginator['links'] ?? [];
        if (! is_array($links)) {
            $paginator['links'] = [];

            return $paginator;
        }

        $paginator['links'] = array_values(array_map(function (mixed $link): array {
            if (! is_array($link)) {
                return ['url' => null, 'label' => '', 'active' => false];
            }

            $label = $link['label'] ?? '';
            if (! is_string($label)) {
                $label = (string) $label;
            }
            $label = mb_scrub($label, 'UTF-8');

            return [
                'url' => $link['url'] ?? null,
                'label' => $label,
                'active' => (bool) ($link['active'] ?? false),
            ];
        }, $links));

        return $paginator;
    }

    /**
     * Perfis comerciais ativos, mais o usuário atual (para cadastrar em nome próprio).
     *
     * @return list<array{id: int, name: string}>
     */
    private function correspondentUsers(?User $actor): array
    {
        return User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($actor): void {
                $query->where('is_commercial', true);
                if ($actor !== null) {
                    $query->orWhere('id', $actor->id);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name'])
            ->unique('id')
            ->values()
            ->map(fn (User $user) => [
                'id' => (int) $user->id,
                'name' => $user->name,
            ])
            ->all();
    }
}
