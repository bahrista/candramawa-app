<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\BrandDigitalAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The brand's social media accounts and other online addresses. */
class BrandDigitalAssetController extends Controller
{
    public function store(Request $request, Brand $brand): RedirectResponse
    {
        $this->authorize('manageAssets', $brand);

        $asset = new BrandDigitalAsset($this->data($request));
        $asset->brand_id = $brand->id;
        $asset->created_by = $request->user()->id;
        $asset->save();

        return back()->with('success', 'Digital asset added.');
    }

    public function update(Request $request, Brand $brand, BrandDigitalAsset $digitalAsset): RedirectResponse
    {
        $this->authorize('manageAssets', $brand);
        abort_unless($digitalAsset->brand_id === $brand->id, 404);

        $digitalAsset->update($this->data($request));

        return back()->with('success', 'Digital asset updated.');
    }

    public function destroy(Brand $brand, BrandDigitalAsset $digitalAsset): RedirectResponse
    {
        $this->authorize('manageAssets', $brand);
        abort_unless($digitalAsset->brand_id === $brand->id, 404);

        $digitalAsset->delete();

        return back()->with('success', 'Digital asset deleted.');
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'platform' => ['required', Rule::in(array_keys(BrandDigitalAsset::PLATFORMS))],
            'username' => ['nullable', 'string', 'max:150'],
            'url' => ['required', 'url:http,https', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
