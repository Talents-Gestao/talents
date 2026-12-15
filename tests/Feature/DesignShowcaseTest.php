<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_showcase_opens_in_testing_for_both_tenants(): void
    {
        foreach (['/_vitrine', '/passeg/_vitrine'] as $uri) {
            $this->get($uri)->assertOk()->assertInertia(fn ($page) => $page->component('Dev/Vitrine'));
        }
    }

    public function test_showcase_is_not_found_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        foreach (['/_vitrine', '/passeg/_vitrine'] as $uri) {
            $this->get($uri)->assertNotFound();
        }
    }
}
