<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Toda variável NR1_* lida pelo config precisa estar no .env.example, com padrão seguro para produção. */
class EnvExampleCoversNr1Test extends TestCase
{
    public function test_every_nr1_variable_is_documented_in_the_env_example(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));
        preg_match_all("/env\\('(NR1_[A-Z0-9_]+)'/", (string) file_get_contents(config_path('nr1.php')), $m);

        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $variable) {
            $this->assertMatchesRegularExpression('/^'.$variable.'=/m', $example, "{$variable} falta no .env.example");
        }
    }

    public function test_the_example_keeps_the_protections_on_and_lists_no_removed_switch(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^NR1_SOLUTIONS_REQUIRE_REVIEW=true$/m', $example);

        // A revisão externa (PASSEG) foi removida em 04/12/2026 e a verificação em duas etapas em 17/12/2026.
        $this->assertStringNotContainsString('NR1_EXTERNAL_REVIEW', $example);
        $this->assertDoesNotMatchRegularExpression('/^#?\s*MFA_/m', $example);
        $this->assertFileDoesNotExist(config_path('mfa.php'));
    }
}
