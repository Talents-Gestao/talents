<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Companies\CompanyModuleAccess;
use Illuminate\Support\Str;

/** Assinaturas, empresas e estado efetivo dos módulos, para os testes de módulos por empresa. */
trait BuildsCompanyModules
{
    /** @param list<string> $keys */
    private function plan(array $keys): Plan
    {
        $plan = Plan::query()->create(['name' => 'Plano '.Str::random(6), 'slug' => Str::random(10), 'is_active' => true]);
        $plan->modules()->sync(array_map(
            fn (string $key) => Module::query()->firstOrCreate(['key' => $key], ['name' => $key])->id,
            $keys,
        ));

        return $plan;
    }

    private function company(?Plan $plan, array $attributes = [], string $status = 'active'): Company
    {
        $company = Company::query()->create(['name' => 'Empresa '.Str::random(6), 'is_active' => true] + $attributes);

        if ($plan !== null) {
            Subscription::query()->create([
                'company_id' => $company->id, 'plan_id' => $plan->id,
                'starts_at' => now(), 'ends_at' => now()->addYear(), 'status' => $status,
            ]);
        }

        return $company;
    }

    /** @return array<string, bool> */
    private function effective(Company $company): array
    {
        $fresh = Company::query()->findOrFail($company->id);
        $state = [];
        foreach (array_keys(CompanyModuleAccess::MODULES) as $key) {
            $state[$key] = CompanyModuleAccess::enabled($fresh, $key);
        }

        return $state;
    }
}
