<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    /** Pick the workspace: all, one agency or one brand. Invalid picks are dropped when it is read back. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['all', 'agency', 'brand'])],
            'id' => ['required_unless:type,all', 'nullable', 'integer'],
        ]);

        if ($data['type'] === 'all') {
            $request->session()->forget('workspace');
        } else {
            $request->session()->put('workspace', ['type' => $data['type'], 'id' => (int) $data['id']]);
        }

        // A page that belongs to one brand or agency may be outside the new workspace.
        $path = (string) parse_url(url()->previous(), PHP_URL_PATH);
        if (str_contains($path, '/brands/')) {
            if ($data['type'] === 'brand' && \App\Models\Brand::query()->visibleTo($request->user())->whereKey((int) $data['id'])->exists()) {
                return redirect()->route('brands.show', ['brand' => (int) $data['id'], 'tab' => 'profile']);
            }

            return redirect()->route('home');
        }

        if (str_contains($path, '/agencies/')) {
            return redirect()->route('home');
        }

        return redirect()->back();
    }
}
