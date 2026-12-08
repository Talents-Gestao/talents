<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PositionController extends Controller
{
    public function index(Request $request): Response
    {
        $positions = Position::query()
            ->where('company_id', $request->user()->company_id)
            ->orderBy('name')
            ->paginate(30);

        return Inertia::render('Client/Positions/Index', [
            'positions' => $positions,
            'editingId' => $request->integer('editar') ?: null,
        ]);
    }

    /** O cadastro é feito na própria listagem: o endereço /create leva até ela. */
    public function create(): RedirectResponse
    {
        return redirect()->route('client.positions.index');
    }

    /** A edição é feita na própria listagem: o endereço /edit abre a renomeação do item. */
    public function edit(Request $request, Position $position): RedirectResponse
    {
        $this->authorizeCompany($request, $position);

        return redirect()->route('client.positions.index', ['editar' => $position->id]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        Position::create([
            'company_id' => $request->user()->company_id,
            'name' => $data['name'],
        ]);

        return back()->with('success', 'Cargo cadastrado.');
    }

    public function update(Request $request, Position $position): RedirectResponse
    {
        $this->authorizeCompany($request, $position);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $position->update($data);

        return back()->with('success', 'Cargo atualizado.');
    }

    public function destroy(Request $request, Position $position): RedirectResponse
    {
        $this->authorizeCompany($request, $position);

        $position->delete();

        return back()->with('success', 'Cargo removido.');
    }

    private function authorizeCompany(Request $request, Position $position): void
    {
        abort_unless($position->company_id === $request->user()->company_id, 403);
    }
}
