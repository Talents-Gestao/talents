<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Models\Company;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Models\SurveyMethodVersion;
use App\Models\User;
use App\Support\Companies\PassegMark;
use App\Tenancy\CrossTenantReader;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Cartões da escolha de empresa do painel NR-1 (Talents). Só identificação da campanha: nome e marca da empresa,
 * estado, método, quantidade e período das campanhas. Nenhum resultado, índice, resposta, setor ou dado de colaborador.
 * Consultas fixas (empresas com as campanhas em eager loading, a última rodada de revisão em lote e o id do método V11),
 * sem uma consulta por empresa ou por campanha.
 */
final class Nr1ShellCompanyPicker
{
    private const SURVEY_COLUMNS = ['id', 'company_id', 'title', 'starts_at', 'ends_at', 'status', 'requires_publication', 'published_at', 'method_version_id', 'created_at'];

    /**
     * @return list<array<string, mixed>>
     */
    public static function cards(): array
    {
        $companies = Company::query()
            ->whereHas('surveys')
            ->with(['surveys' => fn ($query) => $query->select(self::SURVEY_COLUMNS)->orderByDesc('starts_at')->orderByDesc('id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $campaign = self::campaignMapper($companies->flatMap(fn (Company $company) => $company->surveys));

        return $companies->map(function (Company $company) use ($campaign) {
            $campaigns = $company->surveys->map($campaign)->values();

            $latest = $campaigns->first();

            return [
                'id' => (int) $company->id,
                'name' => (string) $company->name,
                'campaigns' => $campaigns->count(),
                'href' => route('nr1.visao-geral', ['empresa' => $company->id], false),
                'latest' => $latest === null ? null : collect($latest)->except('collecting')->all(),
                'others' => $campaigns->slice(1)->map(fn (array $c) => ['id' => $c['id'], 'title' => $c['title'], 'year' => $c['year'], 'method' => $c['method'], 'href' => $c['href']])->values()->all(),
                'flags' => [
                    'active' => $campaigns->contains('collecting', true),
                    'review' => $campaigns->contains(fn (array $c) => $c['status']['label'] === 'Em revisão'),
                    'published' => $campaigns->contains(fn (array $c) => $c['status']['label'] === 'Publicado'),
                ],
            ];
        })->values()->all();
    }

    /**
     * Campanhas de uma empresa do inquilino corrente (todas, da mais recente para a mais antiga), com o mesmo estado e
     * período dos cartões. Usado no painel somente leitura e na ficha de cliente de outro inquilino (dentro do readAs).
     *
     * @return list<array<string, mixed>>
     */
    public static function campaignsFor(int $companyId): array
    {
        $surveys = Survey::query()->where('company_id', $companyId)->select(self::SURVEY_COLUMNS)->orderByDesc('starts_at')->orderByDesc('id')->get();

        return $surveys->map(self::campaignMapper($surveys))->values()->all();
    }

    /**
     * Linha de campanha (estado, método, período), com a última rodada de revisão em lote e o id do método V11.
     *
     * @param  Collection<int, Survey>  $surveys
     * @return Closure(Survey): array<string, mixed>
     */
    private static function campaignMapper(Collection $surveys): Closure
    {
        $v11Id = (int) SurveyMethodVersion::idForCode(SurveyMethodVersion::CODE_TALENTS39_V1);
        $pendingReview = $surveys->filter(fn (Survey $s) => (int) $s->method_version_id === $v11Id && $s->requires_publication && $s->published_at === null)->pluck('id');
        $rounds = $pendingReview->isEmpty() ? collect() : PsychosocialReviewRound::query()
            ->whereIn('survey_id', $pendingReview->all())
            ->orderByDesc('round_number')
            ->get(['survey_id', 'status', 'round_number'])
            ->unique('survey_id')
            ->keyBy('survey_id');

        $now = Carbon::now();

        return function (Survey $survey) use ($v11Id, $rounds, $now): array {
            $v11 = (int) $survey->method_version_id === $v11Id;

            return [
                'id' => (int) $survey->id,
                'title' => (string) $survey->title,
                'year' => ($survey->starts_at ?? $survey->created_at)?->year,
                'period' => self::period($survey),
                'method' => $v11 ? 'v11' : 'legacy',
                'status' => Nr1ShellCampaignStatus::badge($survey, $v11, $rounds->get($survey->id)?->status),
                'collecting' => $survey->status === 'active' && ($survey->ends_at === null || $survey->ends_at->greaterThanOrEqualTo($now)),
                'href' => route('nr1.visao-geral', ['empresa' => $survey->company_id, 'campanha' => $survey->id], false),
            ];
        };
    }

    /**
     * Cartões do seletor com a origem do cadastro: na Talents, os próprios (origem Talents) e os clientes da PASSEG
     * com todas as campanhas (rascunho, em coleta, em revisão, publicada), com links para o painel somente leitura. Sem
     * leitura cruzada (ex.: no /passeg), os cartões de sempre.
     *
     * @return list<array<string, mixed>>
     */
    public static function cardsFor(?User $user): array
    {
        $reader = app(CrossTenantReader::class);
        $cards = self::cards();
        if (! $reader->allowedFor($user)) {
            // Fora do admin da Talents (ex.: /passeg) o cartão segue como sempre: sem cor nem selo de origem.
            return $cards;
        }

        // A cor e o selo vêm só da marcação «Cliente PASSEG» da empresa (ou de ser cadastro lido da PASSEG).
        $marked = PassegMark::markedAmong(array_column($cards, 'id'));
        $own = array_map(fn (array $card) => $card + ['origin' => PassegMark::origin(isset($marked[$card['id']]))], $cards);

        $foreign = $reader->collectFromSources(fn (string $key) => array_map(
            fn (array $card) => $card + ['tenant' => $key],
            self::cards(),
        ))->map(function (array $card) {
            // Links montados fora do contexto do inquilino dono: levam ao painel somente leitura da Talents.
            $url = fn (?int $campaign = null) => route('nr1.foreign.show', array_filter(['empresa' => $card['id'], 'campanha' => $campaign]));
            $card['href'] = $url();
            if ($card['latest'] !== null) {
                $card['latest']['href'] = $url((int) $card['latest']['id']);
            }
            $card['others'] = array_map(fn (array $other) => ['href' => $url((int) $other['id'])] + $other, $card['others']);
            $card['origin'] = PassegMark::origin(true, true) + ['note' => CrossTenantReader::MANAGED_BY];
            unset($card['tenant']);

            return $card;
        })->all();

        return collect([...$own, ...$foreign])
            ->sortBy(fn (array $card) => mb_strtolower($card['name']).'|'.$card['id'])
            ->values()
            ->all();
    }

    private static function period(Survey $survey): ?string
    {
        $start = $survey->starts_at?->timezone('America/Sao_Paulo');
        $end = $survey->ends_at?->timezone('America/Sao_Paulo');
        if ($start === null) {
            return null;
        }

        return $end === null ? 'desde '.$start->format('d/m/Y') : $start->format('d/m/Y').' – '.$end->format('d/m/Y');
    }
}
