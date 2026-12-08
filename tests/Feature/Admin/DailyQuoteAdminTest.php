<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\DailyQuote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Frases do dia: catálogo do inquilino editado só pelo Owner (Configuração), refletido no Painel.
 */
class DailyQuoteAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_owner_lists_creates_edits_and_removes_quotes(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get(route('admin.frases-do-dia.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/DailyQuotes/Index')
                ->has('quotes', 52));

        $this->actingAsMfa($owner)->post(route('admin.frases-do-dia.store'), [
            'number' => 53, 'word' => 'Escuta', 'phrase' => 'Ouvir também é agir.', 'is_active' => true,
        ])->assertRedirect(route('admin.frases-do-dia.index'));
        $created = DailyQuote::query()->where('number', 53)->firstOrFail();

        $this->actingAsMfa($owner)->put(route('admin.frases-do-dia.update', $created), [
            'number' => 53, 'word' => 'Escuta ativa', 'phrase' => 'Ouvir também é agir.', 'is_active' => false,
        ])->assertRedirect(route('admin.frases-do-dia.index'));
        $this->assertSame('Escuta ativa', $created->fresh()->word);
        $this->assertFalse($created->fresh()->is_active);

        $this->actingAsMfa($owner)->delete(route('admin.frases-do-dia.destroy', $created))
            ->assertRedirect(route('admin.frases-do-dia.index'));
        $this->assertModelMissing($created);
    }

    public function test_card_number_is_unique(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->post(route('admin.frases-do-dia.store'), [
            'number' => 1, 'word' => 'Repetida', 'phrase' => 'Número já usado.',
        ])->assertSessionHasErrors(['number' => 'Já existe uma carta com este número.']);
    }

    public function test_edit_shows_up_in_the_daily_quote_prop(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        DailyQuote::query()->update(['word' => 'Mesma', 'phrase' => 'Frase editada pelo Owner.']);

        $this->actingAsMfa($owner)->get(route('admin.frases-do-dia.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('dailyQuote.word', 'Mesma')
                ->where('dailyQuote.phrase', 'Frase editada pelo Owner.'));
    }

    public function test_non_owner_and_company_users_are_refused(): void
    {
        $member = User::factory()->superAdmin()->mfaVerified()->create();
        $companyAdmin = User::factory()->companyAdmin()->mfaVerified()->create();
        $quote = DailyQuote::query()->firstOrFail();

        foreach ([$member, $companyAdmin] as $user) {
            $this->actingAsMfa($user)->get(route('admin.frases-do-dia.index'))->assertForbidden();
            $this->actingAsMfa($user)->put(route('admin.frases-do-dia.update', $quote), [
                'number' => $quote->number, 'word' => 'Invasão', 'phrase' => 'Não deveria gravar.',
            ])->assertForbidden();
        }

        $this->assertNotSame('Invasão', $quote->fresh()->word);
    }
}
