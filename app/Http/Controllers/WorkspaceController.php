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

        // A page that belongs to one brand may be outside the new workspace, so start from the brand list.
        $back = url()->previous();
        return str_contains((string) parse_url($back, PHP_URL_PATH), '/brands/') ? redirect()->route('brands.index') : redirect()->back();
    }
}
