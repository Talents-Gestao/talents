<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** O logo da empresa cliente não existe mais: criar e editar funcionam sem ele e um `logo` enviado é ignorado. */
class CompanyWithoutLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_and_editing_a_company_ignore_a_sent_logo(): void
    {
        Storage::fake('public');
        Mail::fake();
        $owner = User::factory()->talentsOwner()->create();

        $this->actingAs($owner)
            ->post(route('admin.companies.store'), [
                'name' => 'Empresa Sem Logo',
                'contact_email' => 'admin@semlogo.test',
                'is_active' => true,
                'logo' => UploadedFile::fake()->image('logo.png'),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $company = Company::query()->where('name', 'Empresa Sem Logo')->firstOrFail();

        $this->actingAs($owner)
            ->put(route('admin.companies.update', $company), [
                'name' => 'Empresa Renomeada',
                'is_active' => true,
                'strategic_calendar_access_mode' => 'inherit',
                'tasks_access_mode' => 'inherit',
                'rhid_access_mode' => 'inherit',
                'denuncias_access_mode' => 'inherit',
                'ferias_access_mode' => 'inherit',
                'desligamento_access_mode' => 'inherit',
                'acompanhamento_access_mode' => 'inherit',
                'logo' => UploadedFile::fake()->create('qualquer.exe', 5000),
                'remove_logo' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $company->refresh();
        $this->assertSame('Empresa Renomeada', $company->name);
        $this->assertNull($company->getAttributes()['logo_path'] ?? null);
        $this->assertNull($company->getAttributes()['logo_disk'] ?? null);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertArrayNotHasKey('logo_url', $company->toArray());
        $this->assertArrayNotHasKey('logo_path', $company->toArray());

        $this->actingAs($owner)
            ->get(route('admin.companies.show', $company))
            ->assertInertia(fn (Assert $page) => $page->missing('company.logo_url')->missing('company.logo_path'));
    }
}
