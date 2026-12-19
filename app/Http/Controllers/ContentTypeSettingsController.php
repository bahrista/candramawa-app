<?php

namespace App\Http\Controllers;

use App\Models\CustomContentType;
use App\Support\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings > Content Types: extra content types that appear under "Other" when planning content. */
class ContentTypeSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Settings/ContentTypes', [
            'types' => CustomContentType::query()->orderBy('id')->get()->map(fn (CustomContentType $t) => [
                'id' => $t->id, 'label' => $t->label, 'has_text' => $t->has_text, 'max_media' => $t->max_media, 'in_use' => $t->inUse(),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = CustomContentType::create($this->data($request));
        ActivityLog::record('content_type.created', "Added content type {$type->label}");

        return back()->with('success', "Content type \"{$type->label}\" added under Other.");
    }

    public function update(Request $request, CustomContentType $type): RedirectResponse
    {
        $type->update($this->data($request, $type));

        return back()->with('success', 'Content type updated.');
    }

    public function destroy(CustomContentType $type): RedirectResponse
    {
        if ($type->inUse()) {
            return back()->withErrors(['type' => "\"{$type->label}\" is used by existing content and cannot be deleted."]);
        }
        $type->delete();

        return back()->with('success', 'Content type deleted.');
    }

    private function data(Request $request, ?CustomContentType $ignore = null): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'has_text' => ['boolean'],
            'max_media' => ['required', 'integer', 'min:1', 'max:50'],
        ]);
        $data['has_text'] = (bool) ($data['has_text'] ?? false);

        return $data;
    }
}
