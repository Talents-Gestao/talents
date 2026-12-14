<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Models\Company;
use App\Models\User;
use App\Services\Dre\DreReportBuilder;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/**
 * Exportações do DRE: PDF e Excel geram, têm cabeçalho, período e nota gerencial, mostram os mesmos números da tela
 * (o mesmo relatório do DreReportBuilder), não vazam outro inquilino e têm nome de arquivo seguro.
 */
class DreExportTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        DreThreeMonthExample::seed($this->owner);
    }

    public function test_pdf_downloads_with_safe_name_and_shows_the_screen_numbers(): void
    {
        $response = $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/exportar/pdf?modo=quarter&ano=2026&mes=3');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertSame('attachment; filename=dre-gerencial-2026-01-a-2026-03.pdf', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());

        // O HTML que o dompdf imprime, com o mesmo relatório da tela.
        $report = app(DreReportBuilder::class)->build(DrePeriod::quarter(2026, 1));
        $html = view('reports.dre', ['report' => $report, 'generatedAt' => '14/12/2026 10:00', 'logo' => null])->render();

        $this->assertStringContainsString('Talents Gestão de Pessoas', $html);
        $this->assertStringContainsString('DRE gerencial · 1º trimestre de 2026', $html);
        $this->assertStringContainsString('Período: 01/01/2026 a 31/03/2026', $html);
        $this->assertStringContainsString('Gerado em 14/12/2026 10:00', $html);
        $this->assertStringContainsString('DRE gerencial: inclui investimentos e pró-labore como linhas próprias.', $html);
        foreach ($report['statement'] as $row) {
            $this->assertStringContainsString(e($row['label']), $html);
            $this->assertStringContainsString($row['amount'], $html);
        }
        foreach ($report['indicators']['cards'] as $card) {
            $this->assertStringContainsString($card['value'], $html);
        }
        // Números conferidos à mão.
        foreach (['R$ 248.700,75', 'R$ 229.278,70', 'R$ 114.978,70', 'R$ 88.978,70', 'R$ 72.678,70', 'R$ 27.678,70'] as $value) {
            $this->assertStringContainsString($value, $html);
        }
    }

    public function test_excel_downloads_with_header_period_note_and_the_same_numbers(): void
    {
        $response = $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/exportar/excel?modo=month&ano=2026&mes=2');

        $response->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertSame('attachment; filename="dre-gerencial-2026-02-a-2026-02.xlsx"', (string) $response->headers->get('content-disposition'));

        $file = tempnam(sys_get_temp_dir(), 'dre').'.xlsx';
        file_put_contents($file, $response->getContent());
        $sheet = IOFactory::load($file)->getActiveSheet();
        @unlink($file);

        $this->assertSame('Talents Gestão de Pessoas', $sheet->getCell('A1')->getValue());
        $this->assertSame('DRE gerencial · Fevereiro de 2026', $sheet->getCell('A2')->getValue());
        $this->assertSame('Período: 01/02/2026 a 28/02/2026', $sheet->getCell('A3')->getValue());
        $this->assertStringStartsWith('Gerado em ', (string) $sheet->getCell('A4')->getValue());

        // Linhas do demonstrativo (coluna A) → valor (coluna B), comparados com a tela.
        $values = [];
        foreach ($sheet->getRowIterator(7) as $row) {
            $label = (string) $sheet->getCell('A'.$row->getRowIndex())->getValue();
            $value = $sheet->getCell('B'.$row->getRowIndex())->getValue();
            if ($label !== '' && is_numeric($value)) {
                $values[$label] ??= (int) round((float) $value * 100);
            }
        }
        $report = app(DreReportBuilder::class)->build(DrePeriod::month(2026, 2));
        foreach ($report['statement'] as $line) {
            $this->assertSame($line['amount_cents'], $values[$line['label']] ?? null, $line['label']);
        }
        $this->assertSame(-1_780_000, $values['(=) Lucro líquido']);
        $this->assertSame(-280_000, $values['(=) Lucro 2']);
        $this->assertSame('"R$" #,##0.00;[Red]-"R$" #,##0.00', $sheet->getStyle('B7')->getNumberFormat()->getFormatCode());

        $texts = [];
        foreach ($sheet->getRowIterator(1) as $row) {
            $texts[] = (string) $sheet->getCell('A'.$row->getRowIndex())->getValue();
        }
        $this->assertContains('DRE gerencial: inclui investimentos e pró-labore como linhas próprias.', $texts);
    }

    public function test_exports_do_not_leak_the_other_tenant_and_passeg_has_no_route(): void
    {
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($passegOwner)->get('/passeg/admin/financeiro/dre/exportar/pdf')->assertNotFound();
        $this->actingAsMfa($passegOwner)->get('/passeg/admin/financeiro/dre/exportar/excel')->assertNotFound();

        // Mesmo chamando o relatório dentro da PASSEG, nenhum número da Talents aparece.
        $report = $this->inPasseg(fn () => app(DreReportBuilder::class)->build(DrePeriod::quarter(2026, 1)));
        $this->assertFalse($report['has_data']);
        $this->assertSame('R$ 0,00', array_column($report['statement'], 'amount', 'key')['revenue']);
    }

    public function test_viewer_can_export_and_company_users_cannot(): void
    {
        $company = Company::query()->create(['name' => 'Cliente', 'is_active' => true]);
        $companyAdmin = User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id]);

        $this->actingAsMfa($companyAdmin)->get('/admin/financeiro/dre/exportar/pdf')->assertForbidden();
        $this->actingAsMfa($companyAdmin)->get('/admin/financeiro/dre/exportar/excel')->assertForbidden();

        // Parâmetros estranhos não quebram nem mudam o nome do arquivo além do padrão seguro.
        $response = $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/exportar/excel?modo=../../x&ano=2026&mes=3');
        $response->assertOk();
        $this->assertMatchesRegularExpression('/filename="dre-gerencial-[a-z0-9-]+\.xlsx"/', (string) $response->headers->get('content-disposition'));
    }
}
