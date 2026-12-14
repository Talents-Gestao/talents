<?php

namespace App\Http\Controllers\Admin\Tasks;

use App\Actions\Tasks\ArchiveTaskCard;
use App\Actions\Tasks\LogTaskActivity;
use App\Actions\Tasks\MoveTaskCard;
use App\Actions\Tasks\RestoreTaskCard;
use App\Actions\Tasks\ToggleTaskCardCompletion;
use App\Enums\TaskCardRecurrence;
use App\Enums\WorkspaceType;
use App\Http\Controllers\Controller;
use App\Models\TaskCard;
use App\Models\TaskList;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Notifications\TaskCardMemberAssignedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

class TaskBoardCardController extends Controller
{
    public function store(Request $request, TaskList $list, LogTaskActivity $log): RedirectResponse
    {
        $board = $list->board;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'visibility' => ['required', 'in:internal,company,inherit'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'position' => ['nullable', 'numeric'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'recurrence' => ['nullable', 'string', 'in:'.implode(',', TaskCardRecurrence::values())],
            'recurrence_ends_on' => ['nullable', 'date'],
        ]);

        if (! empty($data['recurrence']) && empty($data['due_date'])) {
            return back()->withErrors(['due_date' => 'Defina uma data de vencimento para usar repetição.']);
        }

        $max = (float) $list->cards()->max('position');
        $data['position'] = $data['position'] ?? ($max + 1000);

        $list->loadMissing('board');
        $board = $list->board;
        if ($board && $board->company_id !== null && empty($data['company_id'])) {
            $data['company_id'] = $board->company_id;
        }

        $card = $list->cards()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'visibility' => $data['visibility'],
            'company_id' => $data['company_id'] ?? null,
            'position' => $data['position'],
            'start_date' => $data['start_date'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'recurrence' => $data['recurrence'] ?? null,
            'recurrence_ends_on' => $data['recurrence_ends_on'] ?? null,
            'created_by_user_id' => $request->user()->id,
        ]);

        $log->handle($board, $card, 'card.created', $request->user(), []);

        return back()->with('success', 'Cartão criado.');
    }

    public function update(
        Request $request,
        TaskCard $card,
        LogTaskActivity $log,
        ToggleTaskCardCompletion $toggleCompletion,
    ): RedirectResponse {
        $board = $card->list->board;

        if ($request->has('complete')) {
            $data = $request->validate([
                'complete' => ['required', 'boolean'],
            ]);

            $toggleCompletion->handle($card, (bool) $data['complete'], $request->user());

            $message = $data['complete'] ? 'Tarefa concluída.' : 'Tarefa reaberta.';

            return back()->with('success', $message);
        }

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'visibility' => ['sometimes', 'in:internal,company,inherit'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'position' => ['sometimes', 'numeric'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'recurrence' => ['nullable', 'string', 'in:'.implode(',', TaskCardRecurrence::values())],
            'recurrence_ends_on' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'cover_color' => ['nullable', 'string', 'max:32'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
            'label_ids' => ['nullable', 'array'],
            'label_ids.*' => ['integer', 'exists:task_labels,id'],
        ]);

        $memberIds = $data['member_ids'] ?? null;
        $labelIds = $data['label_ids'] ?? null;
        unset($data['member_ids'], $data['label_ids']);

        $mergedRecurrence = array_key_exists('recurrence', $data) ? $data['recurrence'] : ($card->recurrence?->value);
        $mergedDueDate = array_key_exists('due_date', $data) ? $data['due_date'] : $card->due_date?->toDateString();
        if (! empty($mergedRecurrence) && empty($mergedDueDate)) {
            return back()->withErrors(['due_date' => 'Defina uma data de vencimento para usar repetição.']);
        }

        $mergedCompanyId = array_key_exists('company_id', $data) ? $data['company_id'] : $card->company_id;
        $mergedVisibility = $data['visibility'] ?? $card->visibility;

        // Se atribuir responsáveis de uma única empresa e o cartão ainda não estiver
        // partilhado, assume essa empresa para aparecer no portal do cliente.
        if (empty($mergedCompanyId) && is_array($memberIds)) {
            $inferredCompanyId = self::inferCompanyIdFromMemberIds($memberIds);
            if ($inferredCompanyId !== null) {
                $data['company_id'] = $inferredCompanyId;
                $mergedCompanyId = $inferredCompanyId;
            }
        }

        if (! empty($mergedCompanyId) && $mergedVisibility === 'internal') {
            $data['visibility'] = 'company';
        }

        if ($data !== []) {
            $card->update($data);
        }

        if (is_array($memberIds)) {
            $targetCompanyId = $data['company_id'] ?? $card->company_id;
            $validIds = self::resolveAssignableMemberIds($memberIds, $targetCompanyId);
            $previous = $card->members()->pluck('users.id')->all();
            $card->members()->sync($validIds);
            $added = array_diff($validIds, $previous);
            if ($added !== []) {
                $users = User::query()->whereIn('id', $added)->get();
                Notification::send($users, new TaskCardMemberAssignedNotification($card, $request->user()));
            }
        }

        if (is_array($labelIds)) {
            $allowedLabels = $board->labels()->whereIn('id', $labelIds)->pluck('id')->all();
            $card->labels()->sync($allowedLabels);
        }

        $log->handle($board, $card, 'card.updated', $request->user(), []);

        return back()->with('success', 'Cartão atualizado.');
    }

    public function move(Request $request, TaskCard $card, MoveTaskCard $moveTaskCard): RedirectResponse
    {
        $data = $request->validate([
            'list_id' => ['required', 'exists:task_lists,id'],
            'position' => ['required', 'numeric'],
        ]);

        $targetList = TaskList::query()->findOrFail($data['list_id']);

        $moveTaskCard->handle(
            $card,
            $targetList,
            (float) $data['position'],
            $request->user(),
            true,
        );

        return back()->with('success', 'Cartão movido.');
    }

    public function destroy(TaskCard $card, LogTaskActivity $log): RedirectResponse
    {
        $board = $card->list->board;

        foreach ($card->attachments()->get(['id', 'disk', 'path']) as $attachment) {
            if (Storage::disk($attachment->disk)->exists($attachment->path)) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
        }

        $card->delete();
        $log->handle($board, null, 'card.deleted', request()->user(), []);

        return back()->with('success', 'Cartão removido.');
    }

    public function archive(TaskCard $card, ArchiveTaskCard $archive): RedirectResponse
    {
        $archive->handle($card, request()->user());

        return back()->with('success', 'Tarefa arquivada.');
    }

    public function restore(TaskCard $card, RestoreTaskCard $restore): RedirectResponse
    {
        $restore->handle($card, request()->user());

        return back()->with('success', 'Tarefa restaurada.');
    }

    /**
     * @param  list<int>  $memberIds
     * @return list<int>
     */
    private static function resolveAssignableMemberIds(array $memberIds, ?int $companyId): array
    {
        return User::query()
            ->whereIn('id', $memberIds)
            ->where(function (Builder $q) use ($companyId) {
                $q->whereHas('workspaces', function (Builder $team) {
                    $team->where('workspace_type', WorkspaceType::Talents)
                        ->where('is_active', true);
                });

                if ($companyId) {
                    // Pelo vínculo: quem tem várias empresas continua membro, qualquer que seja a última escolhida.
                    $q->orWhere(fn (Builder $company) => $company->withActiveCompanyAccess($companyId));
                }
            })
            ->pluck('id')
            ->all();
    }

    /**
     * Infere a empresa a partilhar quando os vínculos ativos de todos os membros atribuídos apontam para uma única
     * (ex.: usuário dual Talents + cliente). Alguém com duas empresas não define nenhuma: a escolha é manual.
     *
     * @param  list<int>  $memberIds
     */
    private static function inferCompanyIdFromMemberIds(array $memberIds): ?int
    {
        $companyIds = UserWorkspace::query()
            ->where('workspace_type', WorkspaceType::Company)
            ->whereNotNull('company_id')
            ->where('is_active', true)
            ->whereIn('user_id', User::query()->whereIn('id', $memberIds)->where('is_active', true)->select('id'))
            ->distinct()
            ->pluck('company_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (count($companyIds) !== 1) {
            return null;
        }

        return $companyIds[0];
    }
}
