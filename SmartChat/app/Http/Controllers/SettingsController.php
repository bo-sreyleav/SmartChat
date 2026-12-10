<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.edit', [
            'user' => $request->user(),
            'prefs' => $request->user()->allPreferences(),
        ]);
    }

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'theme' => ['required', 'in:system,light,dark'],
            'enter_to_send' => ['boolean'],
            'sounds' => ['boolean'],
            'desktop_notifications' => ['boolean'],
        ]);

        // Unchecked checkboxes are not sent by browsers, so default them to false.
        foreach (['enter_to_send', 'sounds', 'desktop_notifications'] as $key) {
            $data[$key] = $request->boolean($key);
        }

        $request->user()->forceFill(['preferences' => $data])->save();

        if ($request->expectsJson()) {
            return response()->json(['preferences' => $request->user()->allPreferences()]);
        }

        return redirect()->route('settings.edit')->with('status', 'Settings saved.');
    }
}
