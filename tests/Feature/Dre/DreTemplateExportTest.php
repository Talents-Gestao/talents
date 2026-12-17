<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Enums\DreGroup;
use App\Models\Company;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\DreMonthClosing;
use App\Models\DreServiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Modelo de planilha do DRE para download (PRD 7.10.8): aba «Lançamentos» do ano com as contas ativas na ordem do
 * DRE e os valores gravados, cabeçalho Grupo | Conta | Linha de serviço | Jan … Dez | Total (informativo), mês fechado
 * marcado, valores em R$ e a aba «Instruções». Só com «Editar» no DRE; PASSEG sem DRE.
 */
class DreTemplateExportTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private User $owner;

    private DreAccount $nr1;

    private DreAccount $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->create();
        $line = DreServiceLine::query()->create(['name' => 'NR-1']);
        $this->nr1 = DreAccount::query()->create(['group' => DreGroup::Revenue, 'name' => 'NR-1', 'service_line_id' => $line->id]);
        DreAccount::query()->create(['group' => DreGroup::Taxes, 'name' => 'Simples Nacional (DAS)']);
        $this->team = DreAccount::query()->create(['group' => DreGroup::Costs, 'name' => 'Equipe de entrega']);
    }

    public function test_template_has_the_active_accounts_in_dre_order_with_the_year_values(): void
    {
        DreEntry::query()->create(['account_id' => $this->nr1->id, 'service_line_id' => $this->nr1->service_line_id, 'year' => 2026, 'month' => 1, 'amount_cents' => 1_234_56]);
        DreEntry::query()->create(['account_id' => $this->team->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 0]);
        DreEntry::query()->create(['account_id' => $this->team->id, 'year' => 2025, 'month' => 3, 'amount_cents' => 999]);
        DreAccount::query()->create(['group' => DreGroup::Costs, 'name' => 'Conta antiga', 'is_active' => false]);
        DreMonthClosing::query()->create(['year' => 2026, 'month' => 2, 'closed_at' => now(), 'closed_by' => $this->owner->id]);

        $response = $this->actingAs($this->owner)->get('/admin/dre/importacao/modelo?ano=2026')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('dre-modelo-lancamentos-2026.xlsx', (string) $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'modelo').'.xlsx';
        file_put_contents($path, $response->getContent());
        $book = IOFactory::load($path);
        $this->assertSame(['Lançamentos', 'Instruções'], $book->getSheetNames());
        $sheet = $book->getSheet(0);

        $this->assertSame(2026, $sheet->getCell('B2')->getValue());
        $this->assertSame(['Grupo', 'Conta', 'Linha de serviço', 'Jan', 'Fev (fechado)', 'Mar'], array_slice($sheet->rangeToArray('A4:P4')[0], 0, 6));
        $this->assertSame('Total (informativo)', $sheet->getCell('P4')->getValue());

        // Ordem do DRE (Receitas, Impostos, Custos) e só contas ativas.
        $this->assertSame([['Receitas', 'NR-1', 'NR-1'], ['Impostos', 'Simples Nacional (DAS)', ''], ['Custos', 'Equipe de entrega', '']], array_map(
            fn ($r) => array_map(fn ($v) => (string) $v, array_slice($r, 0, 3)),
            $sheet->rangeToArray('A5:C7'),
        ));
        $this->assertNull($sheet->getCell('A8')->getValue());

        // Valores do ano em reais, formato R$; vazio onde não há lançamento; zero gravado aparece como zero.
        $this->assertEqualsWithDelta(1234.56, $sheet->getCell('D5')->getValue(), 0.001);
        $this->assertStringContainsString('R$', $sheet->getStyle('D5')->getNumberFormat()->getFormatCode());
        $this->assertNull($sheet->getCell('E5')->getValue());
        $this->assertSame(0, (int) $sheet->getCell('F7')->getValue());
        $this->assertNotNull($sheet->getCell('F7')->getValue());
        $this->assertSame('=SUM(D5:O5)', $sheet->getCell('P5')->getValue());
        $this->assertSame('E2E8F0', $sheet->getStyle('B5')->getFill()->getStartColor()->getRGB());
        $this->assertStringContainsString('Célula vazia não altera', implode(' ', array_column($book->getSheet(1)->toArray(), 0)));
    }

    public function test_template_of_a_year_without_accounts_has_only_the_header(): void
    {
        DreAccount::query()->delete();

        $path = tempnam(sys_get_temp_dir(), 'modelo').'.xlsx';
        file_put_contents($path, $this->actingAs($this->owner)->get('/admin/dre/importacao/modelo?ano=2031')->assertOk()->getContent());
        $sheet = IOFactory::load($path)->getSheet(0);

        $this->assertSame(2031, $sheet->getCell('B2')->getValue());
        $this->assertSame('Grupo', $sheet->getCell('A4')->getValue());
        $this->assertNull($sheet->getCell('A5')->getValue());
    }

    public function test_template_needs_dre_edit_and_does_not_exist_in_passeg(): void
    {
        $company = Company::query()->create(['name' => 'Cliente', 'is_active' => true]);
        foreach ([User::factory()->companyAdmin($company->id)->create(), User::factory()->companyUser($company->id)->create()] as $who) {
            $this->actingAs($who)->get('/admin/dre/importacao/modelo?ano=2026')->assertForbidden();
        }

        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->create());
        $this->actingAs($passegOwner)->get('/passeg/admin/dre/importacao/modelo?ano=2026')->assertNotFound();
    }
}
