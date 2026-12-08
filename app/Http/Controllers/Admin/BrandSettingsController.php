<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TenantBrandSetting;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Marca do inquilino (Configuração → Marca, só do Owner: módulo `settings`). Só existe fora do inquilino padrão:
 * a marca da Talents é a de config/tenants.php e não muda por aqui (404).
 */
class BrandSettingsController extends Controller
{
    private const HEX = 'regex:/^#[0-9a-fA-F]{6}$/';

    public function update(Request $request, TenantManager $tenants): RedirectResponse
    {
        abort_if($tenants->current()->isDefault, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'primary_color' => ['required', 'string', self::HEX],
            'secondary_color' => ['nullable', 'string', self::HEX],
            'website' => ['nullable', 'string', 'max:160'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'mail_from_name' => ['nullable', 'string', 'max:80'],
            'reply_to_email' => ['nullable', 'email', 'max:160'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'primary_color.regex' => 'Informe a cor no formato #RRGGBB.',
            'secondary_color.regex' => 'Informe a cor no formato #RRGGBB.',
            'logo.image' => 'O logo precisa ser uma imagem PNG ou JPG.',
            'logo.mimes' => 'O logo precisa ser uma imagem PNG ou JPG.',
            'logo.max' => 'O logo pode ter até 2 MB.',
        ], [
            'name' => 'nome',
            'legal_name' => 'razão social',
            'primary_color' => 'cor principal',
            'secondary_color' => 'cor secundária',
            'contact_email' => 'e-mail de contato',
            'mail_from_name' => 'nome do remetente',
            'reply_to_email' => 'e-mail de resposta',
        ]);

        $row = TenantBrandSetting::query()->first() ?? new TenantBrandSetting;
        $disk = Storage::disk('public');
        $oldLogo = $row->logo_path;

        $row->fill([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'primary_color' => strtolower($data['primary_color']),
            'secondary_color' => isset($data['secondary_color']) ? strtolower($data['secondary_color']) : null,
            'website' => $data['website'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'mail_from_name' => $data['mail_from_name'] ?? null,
            'reply_to_email' => $data['reply_to_email'] ?? null,
        ]);

        if ($request->hasFile('logo')) {
            $row->logo_path = $request->file('logo')->store('brand', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $row->logo_path = null;
        }

        $row->save();

        if ($oldLogo !== null && $oldLogo !== $row->logo_path) {
            $disk->delete($oldLogo);
        }

        return back()->with('success', 'Marca atualizada.');
    }
}
