<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserSearchController extends Controller
{
    /** People you can start a chat with. Empty search lists recent sign-ups. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = trim((string) $request->input('q', ''));
        $escaped = addcslashes($q, '%_\\');

        $users = User::query()
            ->whereKeyNot($request->user()->id)
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', "%{$escaped}%")
                ->orWhere('username', 'like', "%{$escaped}%")
                ->orWhere('email', 'like', "{$escaped}%")))
            ->orderBy('name')
            ->limit(25)
            ->get()
            ->map->toPublicArray();

        return response()->json(['users' => $users]);
    }
}
