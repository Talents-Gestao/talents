<?php

namespace Tests\Feature\Tenancy;

use App\Models\TenantBrandSetting;
use App\Models\User;
use App\Support\BrandPalette;
use App\Tenancy\TenantBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Paleta por inquilino: nenhuma cor de marca (roxos da Talents) fixa fora de resources/css/tokens.css e das exceções
 * abaixo; todo token usado existe; o /passeg injeta os tons da PASSEG e a Talents os dela; PDF do /passeg na cor dela.
 */
class BrandPaletteRulesTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const ROOTS = ['resources/js', 'resources/css', 'resources/views', 'app'];

    private const EXTRA_FILES = ['tailwind.config.js'];

    /**
     * Exceções explícitas. '*' = arquivo inteiro; senão, só as ocorrências listadas.
     *
     * @var array<string, list<string>>
     */
    private const EXCEPTIONS = [
        // Fonte dos tokens.
        'resources/css/tokens.css' => ['*'],
        // Landing pública: marca Talents fixa (fora do escopo do inquilino; só existe na Talents).
        'resources/views/landing/' => ['*'],
        'resources/js/Pages/NossosClientes.vue' => ['*'],
        'resources/js/Components/Landing/' => ['*'],
        'resources/js/Pages/Landing/' => ['*'],
        'resources/views/mail/landing-interest.blade.php' => ['*'],
        // Modelos jurídicos de contrato (conteúdo versionado e gravado por contrato; Comercial só existe na Talents).
        'app/Support/CanonicalContractTemplates.php' => ['*'],
        'app/Services/Commercial/ContractPlaceholderService.php' => ['*'],
        // Paleta de e-mail da Talents (TenantBrand::palette; o inquilino deriva a dele da cor principal).
        'app/Tenancy/TenantBrand.php' => ['*'],
        // Âncora do gerador de tema por cor (mesmo tom do --brand-632a7e).
        'resources/js/utils/brandTheme.js' => ['*'],
        // Cores de dados com significado: dimensões, grupos e escala Likert do NR-1.
        'resources/js/Components/Nr1Shell/nr1Theme.js' => ['*'],
        // Cor escolhida pelo usuário («Roxo») e paletas categóricas (avatares, categorias, séries, confete, métricas).
        'resources/js/utils/taskColorPresets.js' => ['#8b5cf6'],
        'resources/js/Components/Tasks/CardModal.vue' => ['#8b5cf6'],
        'resources/js/Components/Tasks/KanbanBoard.vue' => ['#8b5cf6'],
        'resources/js/utils/taskCardMeta.js' => ['bg-violet-500', 'bg-fuchsia-500'],
        'resources/js/Components/Tasks/BoardHeader.vue' => ['bg-violet-500', 'bg-fuchsia-500'],
        'resources/js/utils/strategicCalendarThemes.js' => ['#7c3aed'],
        'resources/js/utils/rhidJustificationsAnalytics.js' => ['#632a7e', '#c026d3'],
        'resources/js/Components/StrategicCalendar/BirthdayConfetti.vue' => ['#a78bfa'],
        'resources/js/Components/Commercial/ProposalBoardMetrics.vue' => ['bg-violet-50', 'border-violet-200', 'text-violet-800'],
        'resources/js/Pages/Admin/Dashboard.vue' => ['#7c3aed'],
    ];

    public function test_no_fixed_brand_color_outside_the_tokens_file_and_the_exceptions(): void
    {
        $offenders = [];
        foreach ($this->files() as $file) {
            $allowed = $this->allowedFor($file);
            if ($allowed === ['*']) {
                continue;
            }
            foreach (explode("\n", (string) file_get_contents(base_path($file))) as $i => $line) {
                foreach ($this->brandColorsIn($line) as $hit) {
                    if (! in_array($hit, $allowed, true)) {
                        $offenders[] = $file.':'.($i + 1).': '.$hit;
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Cor de marca fixa: use um token --brand-* (resources/css/tokens.css).\n".implode("\n", $offenders));
    }

    public function test_every_brand_token_used_is_declared(): void
    {
        $declared = array_flip(BrandPalette::keys());
        $this->assertGreaterThan(100, count($declared));
        $this->assertArrayHasKey(BrandPalette::ANCHOR, $declared);

        $missing = [];
        foreach ($this->files() as $file) {
            if ($file === 'resources/css/tokens.css') {
                continue;
            }
            $src = (string) file_get_contents(base_path($file));
            preg_match_all("/(?:--brand-|\\bbrand-|brandColor\\('|brandVar\\('|\\['doc'\\]\\[')([0-9a-f]{6})\\b/", $src, $m);
            foreach (array_unique($m[1]) as $key) {
                if (! isset($declared[$key])) {
                    $missing[] = "{$file}: {$key}";
                }
            }
        }

        $this->assertSame([], $missing, "Token de marca sem declaração no bloco brand-palette de tokens.css:\n".implode("\n", $missing));
    }

    public function test_talents_keeps_every_tone_and_another_brand_moves_them_to_its_hue(): void
    {
        foreach (BrandPalette::keys() as $key) {
            $this->assertSame('#'.$key, BrandPalette::map($key, null));
            $this->assertSame('#'.$key, BrandPalette::map($key, '#632a7e'));
        }

        $this->assertNull(BrandPalette::vars(null));
        $this->assertNull(BrandPalette::vars('#632A7E'));
        // A âncora vira a própria cor da marca; tons claros continuam claros e escuros continuam escuros.
        $this->assertSame('#1b2a4a', BrandPalette::map('632a7e', '#1b2a4a'));
        $this->assertGreaterThan(0.9, $this->lightness(BrandPalette::map('f5ecfa', '#1b2a4a')));
        $this->assertLessThan(0.2, $this->lightness(BrandPalette::map('2a1042', '#1b2a4a')));
    }

    public function test_passeg_page_injects_the_passeg_tones_and_talents_injects_none(): void
    {
        $talents = $this->get('/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('--brand-632a7e:', $talents);

        $passeg = $this->get('/passeg/login')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<style id="brand-theme">[^<]*--brand-632a7e:27 42 74#', $passeg);
        $this->assertStringContainsString('<meta name="theme-color" content="#', $passeg);
        $this->assertStringNotContainsString('content="#632a7e"', $passeg);
    }

    public function test_passeg_colors_come_only_from_config_and_an_old_brand_row_is_ignored(): void
    {
        $this->inPasseg(function () {
            TenantBrandSetting::query()->create(['name' => 'PASSEG', 'primary_color' => '#0b6e4f']);
            TenantBrand::forgetCache();
        });

        $passeg = $this->get('/passeg/login')->assertOk()->getContent();
        $this->assertStringContainsString('--brand-632a7e:27 42 74', $passeg);
        $this->assertStringNotContainsString('--brand-632a7e:11 110 79', $passeg);

        $this->assertSame(
            strtolower((string) config('tenants.tenants.passeg.brand.primary_color')),
            strtolower((string) $this->inPasseg(fn () => TenantBrand::current()['primary_color'])),
        );
    }

    public function test_owner_override_changes_the_injected_tones_in_a_tenant_with_the_brand_screen(): void
    {
        config(['tenants.tenants.passeg.allowed_modules' => ['nr1', 'companies', 'settings']]);
        $this->inPasseg(function () {
            TenantBrandSetting::query()->create(['name' => 'PASSEG', 'primary_color' => '#0b6e4f']);
            TenantBrand::forgetCache();
        });

        $passeg = $this->get('/passeg/login')->assertOk()->getContent();
        $this->assertStringContainsString('--brand-632a7e:11 110 79', $passeg);
    }

    public function test_passeg_documents_use_the_passeg_tones(): void
    {
        [$doc, $html] = $this->inPasseg(fn () => [
            TenantBrand::documentColors(),
            view('psychosocial.questionnaire', $this->questionnaireData())->render(),
        ]);

        $this->assertSame('#1b2a4a', $doc['632a7e']);
        $this->assertNotSame('#4a2070', $doc['4a2070']);
        $this->assertStringContainsString($doc['4a2070'], $html);
        $this->assertStringNotContainsString('#4a2070', $html);
        $this->assertStringNotContainsString('#2a1042', $html);

        $this->assertSame('#4a2070', TenantBrand::documentColors()['4a2070']);
    }

    public function test_admin_page_of_each_tenant_ships_its_palette(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $talents = $this->actingAsMfa($owner)->get('/admin/companies')->assertOk()->getContent();
        $this->assertStringNotContainsString('--brand-632a7e:', $talents);

        [$passegOwner] = $this->inPasseg(fn () => [User::factory()->talentsOwner()->mfaVerified()->create()]);
        $html = $this->actingAsMfa($passegOwner)->get('/passeg/admin/companies')->assertOk()->getContent();
        $this->assertStringContainsString('--brand-632a7e:27 42 74', $html);
    }

    /** @return list<string> */
    private function files(): array
    {
        $out = self::EXTRA_FILES;
        foreach (self::ROOTS as $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($root), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (preg_match('/\.(vue|js|mjs|css|php)$/', $f->getFilename())) {
                    $out[] = str_replace('\\', '/', substr($f->getPathname(), strlen(base_path()) + 1));
                }
            }
        }
        sort($out);

        return $out;
    }

    /** @return list<string> */
    private function allowedFor(string $file): array
    {
        foreach (self::EXCEPTIONS as $prefix => $allowed) {
            if ($file === $prefix || (str_ends_with($prefix, '/') && str_starts_with($file, $prefix))) {
                return $allowed;
            }
        }

        return [
            'title' => 'Questionário NR-1',
            'logoBase64' => null,
            'total' => 0,
            'dimensions' => [],
            'versionLabel' => 'v1',
            'scales' => ['frequency' => [1 => 'Nunca', 5 => 'Sempre']],
        ];
    }

    /** @return list<string> */
    private function brandColorsIn(string $line): array
    {
        $hits = [];
        preg_match_all('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![\w-])/', $line, $m);
        foreach ($m[1] as $i => $hex) {
            if ($this->isBrand($hex)) {
                $hits[] = strtolower($m[0][$i]);
            }
        }
        preg_match_all('/rgba?\(\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*[, ]\s*(\d{1,3})/', $line, $m, PREG_SET_ORDER);
        foreach ($m as $rgb) {
            if ($this->isBrand(sprintf('%02x%02x%02x', $rgb[1], $rgb[2], $rgb[3]))) {
                $hits[] = $rgb[0];
            }
        }
        preg_match_all('/:\s*(\d{1,3}) (\d{1,3}) (\d{1,3})\s*;/', $line, $m, PREG_SET_ORDER);
        foreach ($m as $rgb) {
            if ($this->isBrand(sprintf('%02x%02x%02x', $rgb[1], $rgb[2], $rgb[3]))) {
                $hits[] = trim($rgb[0]);
            }
        }
        preg_match_all('/\b(?:[a-z]+:)*(?:bg|text|border|ring|from|to|via|fill|stroke|shadow|outline|divide|decoration|accent|caret|placeholder)-(?:violet|purple|fuchsia)-\d{2,3}\b/', $line, $m);
        foreach ($m[0] as $class) {
            $hits[] = preg_replace('/^(?:[a-z]+:)+/', '', $class);
        }

        return $hits;
    }

    /** Roxo da família da marca: matiz 255–320°, saturação ≥ 18%, nem preto nem branco. */
    private function isBrand(string $hex): bool
    {
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split($hex, 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min || $l <= 0.04 || $l >= 0.97) {
            return false;
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        } * 60;

        return $h >= 255 && $h <= 320 && $s >= 0.18;
    }

    private function lightness(string $hex): float
    {
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));

        return (max($r, $g, $b) + min($r, $g, $b)) / 2;
    }

    /** @return array<string, mixed> */
    private function questionnaireData(): array
    {
        return [
            'title' => 'Questionário NR-1',
            'logoBase64' => null,
            'total' => 0,
            'dimensions' => [],
            'versionLabel' => 'v1',
            'scales' => ['frequency' => [1 => 'Nunca', 5 => 'Sempre']],
        ];
    }
}
