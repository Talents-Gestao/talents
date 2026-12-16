<?php

declare(strict_types=1);

namespace App\Actions\Surveys;

use App\Models\Survey;
use App\Models\SurveyMethodVersion;
use App\Models\SurveyTemplate;
use App\Support\Companies\CompanyDepartments;
use App\Support\Nr1GroupPrivacy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Criação de campanha NR-1: regras e valores padrão únicos para o portal da empresa e para o admin. */
final class CreateSurveyCampaign
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'survey_template_id' => ['required', 'exists:survey_templates,id'],
            'title' => ['required', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['nullable', 'string', 'in:draft,active,closed'],
            'min_group_size' => ['nullable', 'integer', 'min:'.Nr1GroupPrivacy::FLOOR, 'max:1000'],
        ];
    }

    /**
     * Modelos ativos vinculados à empresa; o do instrumento atual (V11, 39 itens) vem no topo (e é o padrão). Sem rótulo
     * de versão no título.
     *
     * @return Collection<int, SurveyTemplate>
     */
    public static function templates(int $companyId): Collection
    {
        return SurveyTemplate::query()
            ->whereHas('companies', fn ($q) => $q->where('companies.id', $companyId))
            ->where('is_active', true)
            ->get(['id', 'title', 'description'])
            ->sortBy(fn (SurveyTemplate $template) => self::isCurrentInstrument($template) ? 0 : 1)
            ->values();
    }

    /**
     * Modelos ativos do instrumento atual (V11, 39 itens) do inquilino corrente: vão para toda empresa nova, para o
     * padrão da criação de campanha existir também na PASSEG.
     *
     * @return list<int>
     */
    public static function currentInstrumentTemplateIds(): array
    {
        return SurveyTemplate::query()
            ->where('is_active', true)
            ->get(['id', 'title'])
            ->filter(fn (SurveyTemplate $template) => self::isCurrentInstrument($template))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @param Collection<int, SurveyTemplate> $templates */
    public static function defaultTemplateId(Collection $templates): ?int
    {
        return $templates->first(fn (SurveyTemplate $template) => self::isCurrentInstrument($template))?->id;
    }

    /**
     * @param  array<string, mixed>  $data  Campos validados por {@see self::rules()}.
     *
     * @throws ModelNotFoundException modelo não vinculado à empresa
     * @throws ValidationException empresa sem setor ativo (regra única para admin, /passeg e portal)
     */
    public function execute(int $companyId, array $data): Survey
    {
        if (! CompanyDepartments::hasActive($companyId)) {
            throw ValidationException::withMessages(['departments' => CompanyDepartments::REQUIRED_FOR_SURVEY]);
        }

        $template = SurveyTemplate::query()
            ->where('id', $data['survey_template_id'])
            ->whereHas('companies', fn ($q) => $q->where('companies.id', $companyId))
            ->firstOrFail();

        return Survey::create([
            'company_id' => $companyId,
            'survey_template_id' => $template->id,
            'title' => $data['title'],
            'public_token' => (string) Str::uuid(),
            'starts_at' => $data['starts_at'] ?? now(),
            'ends_at' => $data['ends_at'] ?? now()->addMonth(),
            'status' => $data['status'] ?? 'active',
            'min_group_size' => $data['min_group_size'] ?? Nr1GroupPrivacy::FLOOR,
            // Campanhas novas só mostram resultado à empresa depois de "Publicado" (T02).
            'requires_publication' => true,
        ]);
    }

    private static function isCurrentInstrument(SurveyTemplate $template): bool
    {
        return Survey::methodCodeForTemplate($template->id) === SurveyMethodVersion::CODE_TALENTS39_V1;
    }
}
