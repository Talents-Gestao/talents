<?php

namespace App\Http\Controllers\Admin\Tasks;

use App\Http\Controllers\Controller;
use App\Models\TaskBoard;
use App\Tenancy\TenantDb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TaskBoardFavoriteController extends Controller
{
    public function store(Request $request, TaskBoard $board): RedirectResponse
    {
        $this->authorize('view', $board);

        if (! Schema::hasTable('task_board_user_favorites')) {
            return back()->with('error', 'Recurso de favoritos indisponível: execute as migrations.');
        }

        TenantDb::table('task_board_user_favorites')->updateOrInsert(
            ['board_id' => $board->id, 'user_id' => $request->user()->id],
            ['updated_at' => now(), 'created_at' => now()],
        );

        return back();
    }

    public function destroy(Request $request, TaskBoard $board): RedirectResponse
    {
        $this->authorize('view', $board);

        if (! Schema::hasTable('task_board_user_favorites')) {
            return back();
        }

        TenantDb::table('task_board_user_favorites')
            ->where('board_id', $board->id)
            ->where('user_id', $request->user()->id)
            ->delete();

        return back();
    }
}
