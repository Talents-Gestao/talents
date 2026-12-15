<?php

declare(strict_types=1);

namespace App\Http\Controllers\Perception;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionJourney;
use App\Support\Perception\PerceptionQuestionnaire;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Link dos colaboradores (PRD 7.14): vídeo do colaborador → pesquisa NR-1 de 39 perguntas da campanha ativa da
 * empresa, por redirecionamento do navegador (`/pesquisa/{token}`, ou o link «Time» quando a campanha tem links por
 * público). O colaborador não responde as 7 perguntas. Anônimo: nada que identifique a pessoa é pedido ou guardado
 * aqui; anonimato, grupo mínimo, limite de envios e resposta única ficam com a pesquisa.
 */
class PublicEmployeeController extends Controller
{
    public function __construct(
        private readonly PerceptionEmployeeLinks $links,
        private readonly PerceptionJourney $journey,
    ) {}

    public function show(Request $request, string $token): Response|HttpResponse
    {
        $link = $this->links->findActive($token);

        // Link desativado, trocado, inexistente, de empresa inativa ou do outro inquilino: 404 com uma página amigável.
        if ($link === null) {
            return $this->notice(null, 'Link indisponível', 'Este link foi desativado ou não existe. Peça à sua empresa o link atualizado.')
                ->toResponse($request)
                ->setStatusCode(404);
        }

        $company = $link->company;
        $state = $this->journey->employeeState($company);

        if ($state['state'] !== PerceptionJourney::STATE_OPEN) {
            return match ($state['state']) {
                PerceptionJourney::STATE_CLOSED => $this->notice(
                    $company,
                    'A pesquisa foi encerrada',
                    "O período de respostas da pesquisa da {$company->name} terminou. Obrigado pelo interesse.",
                ),
                PerceptionJourney::STATE_INVITATIONS_ONLY => $this->notice(
                    $company,
                    'Esta pesquisa é por convite',
                    "A pesquisa da {$company->name} é respondida pelo convite individual que cada pessoa recebe. Procure o seu convite ou fale com o RH.",
                ),
                default => $this->notice(
                    $company,
                    'A pesquisa ainda não foi aberta',
                    "Avisaremos quando estiver disponível. Obrigado por contribuir com a {$company->name}.",
                ),
            };
        }

        $flow = PerceptionQuestionnaire::videoOnlyPayload(PerceptionQuestionnaire::EMPLOYEE);

        // Sem vídeo configurado: direto para a pesquisa.
        if (empty($flow['video']['src'])) {
            return Inertia::location((string) $state['url']);
        }

        return Inertia::render('Perception/Employee', [
            'company' => ['name' => (string) $company->name],
            // Próxima etapa: o navegador segue para a pesquisa depois do vídeo. O servidor não guarda nada de quem abriu.
            'survey_url' => $state['url'],
            'flow' => $flow,
        ]);
    }

    /**
     * O colaborador não responde mais as 7 perguntas (PRD 7.14). A rota fica para envios de páginas antigas ainda
     * abertas, que são recusados sem gravar; as respostas já gravadas e a tabela continuam.
     */
    public function store(string $token): never
    {
        $this->links->findActiveOrFail($token);

        abort(404);
    }

    /** Endereço antigo da página de agradecimento: volta ao link. */
    public function thanks(string $token): RedirectResponse
    {
        $this->links->findActiveOrFail($token);

        return redirect()->route('perception.employee.show', ['token' => $token]);
    }

    private function notice(?Company $company, string $title, string $message): Response
    {
        return Inertia::render('Perception/EmployeeNotice', [
            'company' => $company ? ['name' => (string) $company->name] : null,
            'title' => $title,
            'message' => $message,
        ]);
    }
}
