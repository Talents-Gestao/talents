<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Enums\DreGroup;
use App\Models\Company;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\DreMonthClosing;
use App\Models\DreServiceLine;
use App\Models\FinanceAuditLog;
use App\Models\User;
use App\Services\Dre\DreHistory;
use App\Services\Dre\DreReportBuilder;
use App\Services\Dre\Import\DreImportReader;
use App\Services\Dre\Import\DreImportStore;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Importação de lançamentos do DRE por planilha (PRD 7.10.8): modelo do ano, prévia sem gravar, confirmação pelo
 * DreEntryWriter com auditoria, regras de leitura (vazio, zero, pt-BR, erros, conta inexistente, mês fechado,
 * subtotais), idempotência, arquivo recusado, permissão, PASSEG sem DRE e números iguais aos do relatório.
 */
class DreImportTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const HEADER = ['Grupo', 'Conta', 'Linha de serviço', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

    private User $owner;

    private DreAccount $nr1;

    private DreAccount $team;

    private DreAccount $taxes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->talentsOwner()->create();
        $line = DreServiceLine::query()->create(['name' => 'NR-1']);
        $this->nr1 = DreAccount::query()->create(['group' => DreGroup::Revenue, 'name' => 'NR-1', 'service_line_id' => $line->id]);
        $this->taxes = DreAccount::query()->create(['group' => DreGroup::Taxes, 'name' => 'Simples Nacional (DAS)']);
        $this->team = DreAccount::query()->create(['group' => DreGroup::Costs, 'name' => 'Equipe de entrega']);
    }

    // ---- Apoio ----------------------------------------------------------------------------------------------------

    /**
     * Linha da planilha: grupo, conta, linha de serviço e os meses (índice 1…12).
     *
     * @param  array<int, mixed>  $months
     */
    private function row(string $group, string $account, string $line = '', array $months = []): array
    {
        $row = [$group, $account, $line];
        foreach (range(1, 12) as $month) {
            $row[] = $months[$month] ?? null;
        }

        return $row;
    }

    /** @param list<array<int, mixed>> $rows */
    private function xlsx(array $rows, ?int $year = 2026, string $name = 'lancamentos.xlsx', ?callable $tweak = null): UploadedFile
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Lançamentos');
        if ($year !== null) {
            $sheet->setCellValue('A2', 'Ano');
            $sheet->setCellValue('B2', $year);
        }
        $sheet->fromArray(self::HEADER, null, 'A4');
        $sheet->fromArray($rows, null, 'A5', true);
        if ($tweak) {
            $tweak($sheet);
        }
        $path = tempnam(sys_get_temp_dir(), 'dre').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function csv(string $content, string $name = 'lancamentos.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dre').'.csv';
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    private function upload(UploadedFile $file, ?int $year = null, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)
            ->post('/admin/dre/importacao', array_filter(['file' => $file, 'year' => $year]), ['Accept' => 'application/json']);
    }

    private function confirm(string $token, int $year = 2026): TestResponse
    {
        return $this->actingAs($this->owner)->postJson("/admin/dre/importacao/{$token}/confirmar", ['year' => $year]);
    }

    private function cents(DreAccount $account, int $month, int $year = 2026): ?int
    {
        $value = DreEntry::query()->where('account_id', $account->id)->where('year', $year)->where('month', $month)->value('amount_cents');

        return $value === null ? null : (int) $value;
    }

    private function messages(TestResponse $response, string $level = 'error'): array
    {
        return collect($response->json('issues'))->where('level', $level)->pluck('message')->all();
    }

    // ---- Modelo ---------------------------------------------------------------------------------------------------

    public function test_downloaded_template_reimports_without_changes(): void
    {
        DreEntry::query()->create(['account_id' => $this->nr1->id, 'service_line_id' => $this->nr1->service_line_id, 'year' => 2026, 'month' => 1, 'amount_cents' => 1_234_56]);
        DreEntry::query()->create(['account_id' => $this->team->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 0]);
        DreMonthClosing::query()->create(['year' => 2026, 'month' => 2, 'closed_at' => now(), 'closed_by' => $this->owner->id]);

        $path = tempnam(sys_get_temp_dir(), 'modelo').'.xlsx';
        file_put_contents($path, $this->actingAs($this->owner)->get('/admin/dre/importacao/modelo?ano=2026')->assertOk()->getContent());

        $preview = $this->upload(new UploadedFile($path, 'modelo.xlsx', null, null, true))->assertOk();
        $this->assertSame(2026, $preview->json('sheet_year'));
        $this->assertSame(0, $preview->json('counts.new') + $preview->json('counts.changed'));
        $this->assertSame(2, $preview->json('counts.unchanged'));
        $this->assertSame([], $this->messages($preview));
    }

    // ---- Importação válida -----------------------------------------------------------------------------------------

    public function test_valid_import_previews_without_saving_then_saves_and_audits(): void
    {
        DreEntry::query()->create(['account_id' => $this->team->id, 'year' => 2026, 'month' => 1, 'amount_cents' => 500_00]);

        $preview = $this->upload($this->xlsx([
            $this->row('Receitas', 'NR-1', 'NR-1', [1 => 10000, 2 => 12000.5]),
            $this->row('Custos', 'Equipe de entrega', '', [1 => 600, 2 => 500]),
        ], name: 'Fechamento março.xlsx'))->assertOk();

        $this->assertSame(['new' => 3, 'changed' => 1, 'unchanged' => 0, 'ignored' => 0, 'errors' => 0, 'warnings' => 0], $preview->json('counts'));
        $this->assertSame(2026, $preview->json('year'));
        $this->assertContains(['line' => 6, 'group' => 'Custos', 'account' => 'Equipe de entrega', 'service_line' => null, 'month' => 1, 'month_label' => 'Jan', 'status' => 'changed', 'old' => 'R$ 500,00', 'new' => 'R$ 600,00'], $preview->json('changes'));
        $this->assertNull($this->cents($this->nr1, 1), 'A prévia não grava nada.');

        $summary = $this->confirm($preview->json('token'))->assertOk()->json('summary');
        $this->assertSame(4, $summary['changed']);
        $this->assertSame(10_000_00, $this->cents($this->nr1, 1));
        $this->assertSame(12_000_50, $this->cents($this->nr1, 2));
        $this->assertSame($this->nr1->service_line_id, DreEntry::query()->where('account_id', $this->nr1->id)->value('service_line_id'));
        $this->assertSame(600_00, $this->cents($this->team, 1));

        $this->assertSame(4, FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_AMOUNT)->count());
        $import = FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_IMPORT)->sole();
        $this->assertSame('Importação de planilha (2026): 4 valores alterados — arquivo Fechamento março.xlsx', $import->reason);
        $this->assertSame($this->owner->id, $import->user_id);
        $this->assertContains('Importação de planilha (2026): 4 valores alterados — arquivo Fechamento março.xlsx', array_column(app(DreHistory::class)->page('values', 1)['items'], 'description'));

        // O arquivo temporário é apagado ao confirmar e o token não vale mais.
        $this->assertSame([], Storage::disk('local')->files(DreImportStore::DIRECTORY));
        $this->confirm($preview->json('token'))->assertStatus(422)->assertJson(['message' => 'A importação expirou. Envie a planilha de novo.']);
    }

    public function test_empty_cell_keeps_the_value_and_explicit_zero_saves_zero(): void
    {
        DreEntry::query()->create(['account_id' => $this->team->id, 'year' => 2026, 'month' => 1, 'amount_cents' => 700_00]);
        DreEntry::query()->create(['account_id' => $this->team->id, 'year' => 2026, 'month' => 2, 'amount_cents' => 800_00]);

        $preview = $this->upload($this->xlsx([$this->row('Custos', 'Equipe de entrega', '', [2 => 0, 3 => '0,00'])]))->assertOk();
        $this->assertSame(1, $preview->json('counts.changed'));
        $this->assertSame(1, $preview->json('counts.unchanged'), 'Zero sem lançamento anterior: nada muda.');
        $this->confirm($preview->json('token'))->assertOk();

        $this->assertSame(700_00, $this->cents($this->team, 1), 'Célula vazia não altera.');
        $this->assertSame(0, $this->cents($this->team, 2), 'Zero explícito grava zero.');
    }

    public function test_pt_br_text_values_numbers_and_formulas_are_read(): void
    {
        $preview = $this->upload($this->xlsx([
            $this->row('receitas', '  nr-1 ', ' NR-1 ', []),
            $this->row('RECEITAS', 'NR-1', 'NR-1', [1 => '1.234,56', 2 => '1234,56', 3 => 'R$ 1.234,56', 4 => 1234, 5 => 99.9]),
            $this->row('(−) Impostos', 'simples nacional (das)', '', [1 => null]),
            $this->row('Custos', 'Equipe  de   entrega', '', []),
        ], tweak: function ($sheet) {
            $sheet->setCellValue('J6', 100);
            $sheet->setCellValue('K6', '=J6*2');
            $sheet->setCellValue('D7', 50);
            $sheet->setCellValue('D8', '=SUM(5,5)');
        }))->assertOk();
        $this->assertSame([], $this->messages($preview));
        $this->confirm($preview->json('token'))->assertOk();

        $this->assertSame([1, 2, 3, 4, 5, 7, 8], DreEntry::query()->where('account_id', $this->nr1->id)->orderBy('month')->pluck('month')->all());
        $this->assertSame(1_234_56, $this->cents($this->nr1, 1));
        $this->assertSame(1_234_56, $this->cents($this->nr1, 2));
        $this->assertSame(1_234_56, $this->cents($this->nr1, 3));
        $this->assertSame(1_234_00, $this->cents($this->nr1, 4));
        $this->assertSame(99_90, $this->cents($this->nr1, 5));
        $this->assertSame(200_00, $this->cents($this->nr1, 8), 'Fórmula vale o resultado.');
        $this->assertSame(50_00, $this->cents($this->taxes, 1), 'Grupo com sinal «(−)» e maiúsculas/acentos indiferentes.');
        $this->assertSame(10_00, $this->cents($this->team, 1), 'Espaços extras no nome não atrapalham.');
    }

    public function test_csv_in_pt_br_is_read_as_text(): void
    {
        $csv = "\u{FEFF}Ano;2026\n\nGrupo;Conta;Linha de serviço;Jan;Fev;Mar;Abr;Mai;Jun;Jul;Ago;Set;Out;Nov;Dez\n"
            ."Receitas;NR-1;NR-1;\"1.234,56\";R$ 10,00;1.234;;;;;;;;;\n"
            ."Custos;Equipe de entrega;;=1+1;;;;;;;;;;;\n";

        $preview = $this->upload($this->csv($csv))->assertOk();
        $this->assertSame(2026, $preview->json('sheet_year'));
        $this->assertSame(['Linha 5, Jan: valor inválido «=1+1».'], $this->messages($preview), 'No .csv, fórmula é texto: nunca é calculada.');
        $this->confirm($preview->json('token'))->assertOk();

        $this->assertSame(1_234_56, $this->cents($this->nr1, 1));
        $this->assertSame(10_00, $this->cents($this->nr1, 2));
        $this->assertSame(1_234_00, $this->cents($this->nr1, 3), '«1.234» é mil duzentos e trinta e quatro.');
        $this->assertNull($this->cents($this->team, 1));
    }

    // ---- Erros e avisos --------------------------------------------------------------------------------------------

    public function test_invalid_negative_and_too_many_decimals_are_errors_and_the_row_is_left_out(): void
    {
        $preview = $this->upload($this->xlsx([
            $this->row('Receitas', 'NR-1', 'NR-1', [1 => 'abc', 2 => 100]),
            $this->row('Impostos', 'Simples Nacional (DAS)', '', [1 => -5, 2 => '-10,00']),
            $this->row('Custos', 'Equipe de entrega', '', [1 => 10.123, 2 => '10,123', 3 => '1.000.000.000,00']),
        ]))->assertOk();

        $this->assertSame([
            'Linha 5, Jan: valor inválido «abc».',
            'Linha 6, Jan: valor negativo não permitido.',
            'Linha 6, Fev: valor negativo não permitido.',
            'Linha 7, Jan: use no máximo 2 casas decimais (10,123).',
            'Linha 7, Fev: use no máximo 2 casas decimais («10,123»).',
            'Linha 7, Mar: valor acima do máximo (R$ 999.999.999,99).',
        ], $this->messages($preview));
        $this->assertSame(6, $preview->json('counts.errors'));
        $this->assertSame(0, $preview->json('counts.new'), 'Linha com erro fica inteira de fora (o Fev válido da linha 5 também).');
        $this->confirm($preview->json('token'))->assertStatus(422)->assertJson(['message' => 'Não há valores novos ou alterados para gravar.']);
        $this->assertSame(0, DreEntry::query()->count());
    }

    public function test_unknown_account_is_an_error_and_no_account_is_created(): void
    {
        $preview = $this->upload($this->xlsx([
            $this->row('Custos', 'Xyz', '', [1 => 10]),
            $this->row('Grupo inventado', 'Aluguel', '', [1 => 10]),
            $this->row('Receitas', 'NR-1', 'Contratação', [1 => 10]),
            $this->row('Custos', 'Equipe de entrega', '', [1 => 10]),
        ]))->assertOk();

        $this->assertSame([
            'Linha 5: a conta «Xyz» não existe no plano de contas (Custos).',
            'Linha 6: o grupo «Grupo inventado» não existe no DRE.',
            'Linha 7: a conta «NR-1» não existe no plano de contas (Receitas).',
        ], $this->messages($preview));
        $this->assertSame('Adicione a conta em Plano de contas e importe de novo.', $preview->json('issues.0.hint'));

        $this->confirm($preview->json('token'))->assertOk();
        $this->assertSame(3, DreAccount::query()->count(), 'Nenhuma conta é criada.');
        $this->assertSame(10_00, $this->cents($this->team, 1), 'As linhas válidas são gravadas.');
    }

    public function test_inactive_and_repeated_accounts_are_errors(): void
    {
        $this->taxes->update(['is_active' => false]);

        $preview = $this->upload($this->xlsx([
            $this->row('Impostos', 'Simples Nacional (DAS)', '', [1 => 10]),
            $this->row('Custos', 'Equipe de entrega', '', [1 => 10]),
            $this->row('Custos', 'Equipe de entrega', '', [1 => 20]),
        ]))->assertOk();

        $this->assertSame([
            'Linha 5: a conta «Simples Nacional (DAS)» está desativada.',
            'Linha 7: a conta «Equipe de entrega» já apareceu na linha 6.',
        ], $this->messages($preview));
    }

    public function test_closed_month_is_ignored_with_a_warning_and_not_reopened(): void
    {
        DreMonthClosing::query()->create(['year' => 2026, 'month' => 3, 'closed_at' => now(), 'closed_by' => $this->owner->id]);

        $preview = $this->upload($this->xlsx([
            $this->row('Receitas', 'NR-1', 'NR-1', [2 => 10, 3 => 20]),
            $this->row('Custos', 'Equipe de entrega', '', [3 => 'abc']),
        ]))->assertOk();

        $this->assertSame(['Mês de Março fechado — 2 valores ignorados. Reabra o mês para importar esses valores.'], $this->messages($preview, 'warning'));
        $this->assertSame([], $this->messages($preview));
        $this->assertSame(2, $preview->json('counts.ignored'));
        $this->confirm($preview->json('token'))->assertOk();

        $this->assertSame(10_00, $this->cents($this->nr1, 2));
        $this->assertNull($this->cents($this->nr1, 3));
        $this->assertNotNull(DreMonthClosing::query()->where('month', 3)->value('closed_at'), 'O mês continua fechado.');
    }

    public function test_month_closed_between_preview_and_confirmation_saves_nothing(): void
    {
        $preview = $this->upload($this->xlsx([$this->row('Receitas', 'NR-1', 'NR-1', [1 => 10, 2 => 20])]))->assertOk();
        DreMonthClosing::query()->create(['year' => 2026, 'month' => 2, 'closed_at' => now(), 'closed_by' => $this->owner->id]);

        // A confirmação refaz a prévia: o mês fechado agora é ignorado; o resto é gravado.
        $this->confirm($preview->json('token'))->assertOk()->assertJsonPath('summary.ignored', 1);
        $this->assertSame(10_00, $this->cents($this->nr1, 1));
        $this->assertNull($this->cents($this->nr1, 2));
    }

    public function test_subtotal_group_and_empty_rows_are_ignored(): void
    {
        $preview = $this->upload($this->xlsx([
            $this->row('Receitas', '', '', []),
            $this->row('Receitas', 'NR-1', 'NR-1', [1 => 100]),
            $this->row('', '', '', []),
            $this->row('(=) Receita líquida', '', '', [1 => 90]),
            $this->row('', 'Lucro bruto', '', [1 => 80]),
            $this->row('Resultados', 'Lucro 1 (resultado operacional)', '', [1 => 70]),
            $this->row('', 'Lucro 2', '', [1 => 60]),
            $this->row('', 'LUCRO LÍQUIDO', '', [1 => 50]),
        ], tweak: fn ($sheet) => $sheet->setCellValue('P4', 'Total')->setCellValue('P6', 999)))->assertOk();

        $this->assertSame([], $this->messages($preview));
        $this->assertSame(5, $preview->json('counts.ignored'));
        $this->assertSame(1, $preview->json('counts.new'));
    }

    // ---- Idempotência e relatório ----------------------------------------------------------------------------------

    public function test_importing_the_same_sheet_twice_changes_nothing_the_second_time(): void
    {
        $rows = [$this->row('Receitas', 'NR-1', 'NR-1', [1 => 100, 2 => 200]), $this->row('Custos', 'Equipe de entrega', '', [1 => 50])];

        $this->confirm($this->upload($this->xlsx($rows))->json('token'))->assertOk();
        $again = $this->upload($this->xlsx($rows))->assertOk();

        $this->assertSame(0, $again->json('counts.new') + $again->json('counts.changed'));
        $this->assertSame(3, $again->json('counts.unchanged'));
        $this->confirm($again->json('token'))->assertStatus(422);
        $this->assertSame(3, DreEntry::query()->count());
        $this->assertSame(3, FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_AMOUNT)->count());
        $this->assertSame(1, FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_IMPORT)->count());
    }

    public function test_dre_numbers_after_the_import_match_the_report_builder(): void
    {
        $preview = $this->upload($this->xlsx([
            $this->row('Receitas', 'NR-1', 'NR-1', [1 => 10000, 2 => 5000]),
            $this->row('Impostos', 'Simples Nacional (DAS)', '', [1 => 600]),
            $this->row('Custos', 'Equipe de entrega', '', [1 => 3000.25]),
        ]))->assertOk();
        $this->confirm($preview->json('token'))->assertOk();

        $january = array_column(app(DreReportBuilder::class)->build(DrePeriod::month(2026, 1))['statement'], null, 'key');
        $this->assertSame(10_000_00, $january['revenue']['amount_cents']);
        $this->assertSame(9_400_00, $january['net_revenue']['amount_cents']);
        $this->assertSame(6_399_75, $january['gross_profit']['amount_cents']);
        $ytd = array_column(app(DreReportBuilder::class)->build(DrePeriod::yearToDate(2026, 2))['statement'], null, 'key');
        $this->assertSame(15_000_00, $ytd['revenue']['amount_cents']);
    }

    // ---- Ano ------------------------------------------------------------------------------------------------------

    public function test_year_comes_from_the_sheet_and_can_be_changed_before_confirming(): void
    {
        $preview = $this->upload($this->xlsx([$this->row('Custos', 'Equipe de entrega', '', [1 => 10])], year: 2025))->assertOk();
        $this->assertSame(2025, $preview->json('year'));

        $other = $this->actingAs($this->owner)->postJson('/admin/dre/importacao/'.$preview->json('token').'/previa', ['year' => 2027])->assertOk();
        $this->assertSame(2027, $other->json('year'));
        $this->confirm($preview->json('token'), 2027)->assertOk();

        $this->assertSame(10_00, $this->cents($this->team, 1, 2027));
        $this->assertNull($this->cents($this->team, 1, 2025));

        // O ano escolhido no envio vale mais que o da planilha.
        $this->assertSame(2024, $this->upload($this->xlsx([$this->row('Custos', 'Equipe de entrega', '', [1 => 10])], year: 2025), 2024)->json('year'));
    }

    // ---- Arquivo --------------------------------------------------------------------------------------------------

    public function test_macro_files_fake_types_and_large_files_are_refused(): void
    {
        $this->upload($this->xlsx([], name: 'planilha.xlsm'))->assertStatus(422)
            ->assertJson(['message' => 'Planilhas com macro não são aceitas. Salve como .xlsx (Pasta de Trabalho do Excel) e envie de novo.']);
        $this->upload($this->csv('Grupo;Conta', 'planilha.xls'))->assertStatus(422)->assertJson(['message' => 'Envie um arquivo .xlsx ou .csv.']);
        $this->upload($this->csv('isto não é um zip', 'falso.xlsx'))->assertStatus(422)->assertJson(['message' => 'O arquivo não é uma planilha .xlsx válida.']);
        $this->upload($this->csv("PK\x03\x04\0\0binário", 'falso.csv'))->assertStatus(422)->assertJson(['message' => 'O arquivo não é um .csv válido.']);

        // .xlsx com projeto VBA dentro (renomeado de .xlsm): recusado.
        $macro = $this->xlsx([]);
        $zip = new \ZipArchive;
        $zip->open($macro->getRealPath());
        $zip->addFromString('xl/vbaProject.bin', 'vba');
        $zip->close();
        $this->upload($macro)->assertStatus(422)->assertJson(['message' => 'Planilhas com macro não são aceitas. Salve como .xlsx sem macros e envie de novo.']);

        $this->upload(UploadedFile::fake()->create('grande.xlsx', DreImportStore::MAX_KILOBYTES + 1))->assertStatus(422)->assertJsonValidationErrors(['file' => 'O arquivo passa de 5 MB.']);
        $this->upload($this->csv('Sem cabeçalho;nenhum'))->assertStatus(422)->assertJson(['message' => 'Não encontramos o cabeçalho «Grupo | Conta | Linha de serviço | Jan … Dez». Use o modelo do DRE (botão «Baixar modelo»).']);

        $this->assertSame([], Storage::disk('local')->files(DreImportStore::DIRECTORY), 'Nada recusado fica guardado.');
    }

    public function test_too_many_rows_are_refused(): void
    {
        $rows = array_fill(0, DreImportReader::MAX_ROWS + 1, $this->row('Custos', 'Equipe de entrega', '', [1 => 1]));

        $this->upload($this->xlsx($rows))->assertStatus(422)->assertJson(['message' => 'A planilha tem linhas demais. O limite é de 1.000 contas.']);
    }

    public function test_file_is_private_tied_to_the_user_and_removed_on_cancel_or_after_a_day(): void
    {
        Storage::fake('public');
        $token = $this->upload($this->xlsx([$this->row('Custos', 'Equipe de entrega', '', [1 => 10])]))->json('token');
        $files = Storage::disk('local')->files(DreImportStore::DIRECTORY);
        $this->assertSame([DreImportStore::DIRECTORY.'/'.$token.'.xlsx'], $files);
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Outro usuário (outra sessão) não usa o token.
        $other = User::factory()->talentsOwner()->create();
        $this->flushSession();
        $this->actingAs($other)->postJson("/admin/dre/importacao/{$token}/confirmar", ['year' => 2026])->assertStatus(422);
        $this->assertSame(0, DreEntry::query()->count());

        $this->actingAs($this->owner)->deleteJson("/admin/dre/importacao/{$token}")->assertOk();
        $this->assertSame([], Storage::disk('local')->files(DreImportStore::DIRECTORY));

        // Abandonado há mais de 24 h: a rotina apaga.
        Storage::disk('local')->put(DreImportStore::DIRECTORY.'/antigo.xlsx', 'x');
        touch(Storage::disk('local')->path(DreImportStore::DIRECTORY.'/antigo.xlsx'), now()->subHours(25)->timestamp);
        Storage::disk('local')->put(DreImportStore::DIRECTORY.'/recente.xlsx', 'x');
        $this->artisan('dre:prune-imports')->assertSuccessful();
        $this->assertSame([DreImportStore::DIRECTORY.'/recente.xlsx'], Storage::disk('local')->files(DreImportStore::DIRECTORY));
    }

    // ---- Acesso ---------------------------------------------------------------------------------------------------

    public function test_without_dre_edit_access_every_import_route_is_refused(): void
    {
        $token = $this->upload($this->xlsx([$this->row('Custos', 'Equipe de entrega', '', [1 => 10])]))->json('token');
        $company = Company::query()->create(['name' => 'Cliente', 'is_active' => true]);

        foreach ([User::factory()->companyAdmin($company->id)->create(), User::factory()->companyUser($company->id)->create()] as $who) {
            $this->actingAs($who)->get('/admin/dre/importacao/modelo?ano=2026')->assertForbidden();
            $this->actingAs($who)->post('/admin/dre/importacao', ['file' => $this->xlsx([])], ['Accept' => 'application/json'])->assertForbidden();
            $this->actingAs($who)->postJson("/admin/dre/importacao/{$token}/previa", ['year' => 2026])->assertForbidden();
            $this->actingAs($who)->postJson("/admin/dre/importacao/{$token}/confirmar", ['year' => 2026])->assertForbidden();
            $this->actingAs($who)->deleteJson("/admin/dre/importacao/{$token}")->assertForbidden();
        }
        $this->assertSame(0, DreEntry::query()->count());
        $this->assertCount(1, Storage::disk('local')->files(DreImportStore::DIRECTORY));
    }

    public function test_passeg_has_no_dre_import(): void
    {
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->create());

        $this->actingAs($passegOwner)->get('/passeg/admin/dre/importacao/modelo?ano=2026')->assertNotFound();
        $this->actingAs($passegOwner)->post('/passeg/admin/dre/importacao', ['file' => $this->xlsx([])], ['Accept' => 'application/json'])->assertNotFound();
        $this->actingAs($passegOwner)->postJson('/passeg/admin/dre/importacao/'.Str::uuid().'/confirmar', ['year' => 2026])->assertNotFound();
        $this->inPasseg(fn () => $this->assertSame(0, DreEntry::query()->count()));
    }
}
