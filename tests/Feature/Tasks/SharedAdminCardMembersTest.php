<?php

namespace Tests\Feature\Tasks;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\TaskBoard;
use App\Models\TaskCard;
use App\Models\TaskList;
use App\Models\User;
use App\Support\Tasks\BoardPresenter;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Administrador de duas empresas nos cartões: vale o vínculo, nunca a última empresa que ele escolheu. */
class SharedAdminCardMembersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $first;

    private Company $second;

    private User $shared;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->first = Company::query()->create(['name' => 'Alfa', 'is_active' => true]);
        $this->second = Company::query()->create(['name' => 'Beta', 'is_active' => true]);
        // users.company_id fica em «Alfa» (a primeira).
        $this->shared = User::factory()->companyAdmin($this->first->id)->create();
        app(WorkspaceManager::class)->createCompanyWorkspace($this->shared, $this->second->id, UserRole::CompanyAdmin);
    }

    public function test_adding_an_admin_of_two_companies_does_not_pick_a_company_for_the_card(): void
    {
        $card = $this->card(null);

        $this->updateMembers($card, [$this->shared->id]);

        $this->assertNull($card->fresh()->company_id);
        $this->assertSame('internal', $card->fresh()->visibility);
    }

    public function test_members_of_a_single_company_still_share_the_card_with_it(): void
    {
        $card = $this->card(null);
        $only = User::factory()->companyAdmin($this->second->id)->create();

        $this->updateMembers($card, [$only->id]);

        $this->assertSame($this->second->id, $card->fresh()->company_id);
        $this->assertSame([$only->id], $card->members()->pluck('users.id')->all());
    }

    public function test_admin_of_two_companies_stays_on_the_card_of_the_other_company(): void
    {
        $card = $this->card($this->second->id);

        $this->updateMembers($card, [$this->shared->id]);
        $this->assertSame([$this->shared->id], $card->members()->pluck('users.id')->all());

        $this->updateMembers($card, [$this->shared->id]);
        $this->assertSame([$this->shared->id], $card->members()->pluck('users.id')->all());
    }

    public function test_admin_list_carries_every_company_and_no_single_one_for_a_shared_admin(): void
    {
        $row = BoardPresenter::allActiveCompanyUsers()->firstWhere('id', $this->shared->id);

        $this->assertSame([$this->first->id, $this->second->id], $row['company_ids']);
        $this->assertNull($row['company_id']);
        $this->assertSame('Alfa, Beta', $row['company_name']);
    }

    private function card(?int $companyId): TaskCard
    {
        $board = TaskBoard::query()->create(['company_id' => null, 'name' => 'Interno', 'is_archived' => false]);
        $list = TaskList::query()->create([
            'board_id' => $board->id, 'name' => 'A fazer', 'position' => 1000, 'visibility' => 'internal', 'is_archived' => false,
        ]);

        return TaskCard::query()->create([
            'list_id' => $list->id, 'company_id' => $companyId, 'title' => 'Cartão', 'position' => 1000,
            'visibility' => $companyId ? 'company' : 'internal', 'is_archived' => false,
        ]);
    }

    /** @param list<int> $ids */
    private function updateMembers(TaskCard $card, array $ids): void
    {
        $this->actingAsMfa($this->owner)->patch(route('admin.tarefas.cards.update', $card), ['member_ids' => $ids])
            ->assertSessionHasNoErrors();
    }
}
