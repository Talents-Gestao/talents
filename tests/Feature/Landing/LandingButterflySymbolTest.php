<?php

namespace Tests\Feature\Landing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingButterflySymbolTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_inlines_the_same_butterfly_file_used_by_the_login(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $svg = (string) file_get_contents(public_path('brands/talents/borboleta.svg'));
        preg_match_all('/<path[^>]*>/', $svg, $paths);

        $this->assertStringContainsString('<symbol id="borboleta" viewBox="0 0 1056 1584">', $html);
        $this->assertCount(2, $paths[0]);
        foreach ($paths[0] as $path) {
            $this->assertStringContainsString($path, $html);
        }
    }
}
