<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesLinkLists;
use App\Models\Brand;
use App\Models\BrandProduct;
use App\Support\LocalTime;
use App\Support\Media;
use App\Support\Present;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The brand's products and services. Each entry has a share link. */
class BrandProductController extends Controller
{
    use HandlesLinkLists;

    public function create(Brand $brand): Response
    {
        $this->authorize('manageAssets', $brand);

        return Inertia::render('Brands/Products/Form', ['brand' => Present::brand($brand), 'item' => null]);
    }

    public function store(Request $request, Brand $brand): RedirectResponse
    {
        $this->authorize('manageAssets', $brand);

        $item = new BrandProduct(collect($data = $this->validated($request))->except(['photo', 'remove_photo'])->all());
        $item->brand_id = $brand->id;
        $item->created_by = $request->user()->id;
        if ($request->hasFile('photo')) {
            $item->photo_path = $request->file('photo')->store('product-photos', Media::DISK);
        }
        $item->save();

        return redirect()->route('brands.products.show', [$brand, $item])->with('success', 'Entry added.');
    }

    public function show(Request $request, Brand $brand, BrandProduct $product): Response
    {
        $this->authorize('view', $brand);

        return Inertia::render('Brands/Products/Show', [
            'brand' => Present::brand($brand),
            'item' => $this->present($product),
            'canManage' => $request->user()->can('manageAssets', $brand),
        ]);
    }

    public function edit(Brand $brand, BrandProduct $product): Response
    {
        $this->authorize('manageAssets', $brand);

        return Inertia::render('Brands/Products/Form', ['brand' => Present::brand($brand), 'item' => $this->present($product)]);
    }

    public function update(Request $request, Brand $brand, BrandProduct $product): RedirectResponse
    {
        $this->authorize('manageAssets', $brand);

        $product->fill(collect($this->validated($request))->except(['photo', 'remove_photo'])->all());
        $old = $product->photo_path;

        if ($request->hasFile('photo')) {
            $product->photo_path = $request->file('photo')->store('product-photos', Media::DISK);
        } elseif ($request->boolean('remove_photo')) {
            $product->photo_path = null;
        }

        $product->save();

        if ($old && $old !== $product->photo_path) {
            Media::disk()->delete($old);
        }

        return redirect()->route('brands.products.show', [$brand, $product])->with('success', 'Entry updated.');
    }

    public function destroy(Brand $brand, BrandProduct $product): RedirectResponse
    {
        $this->authorize('manageAssets', $brand);

        $photo = $product->photo_path;
        $product->delete();

        if ($photo) {
            Media::disk()->delete($photo);
        }

        return redirect()->route('brands.show', ['brand' => $brand, 'tab' => 'products'])->with('success', 'Entry deleted.');
    }

    /** Photos are private: only people who may view the brand can load them. */
    public function photo(Brand $brand, BrandProduct $product): StreamedResponse
    {
        $this->authorize('view', $brand);
        abort_unless($product->photo_path && Media::disk()->exists($product->photo_path), 404);

        return Media::response($product->photo_path, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validated(Request $request): array
    {
        $this->cleanLinks($request);
        $request->merge([
            'description' => RichText::clean($request->input('description')),
            'key_benefits' => RichText::clean($request->input('key_benefits')),
        ]);

        return $request->validate([
            'type' => ['required', Rule::in(BrandProduct::TYPES)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:60000', RichText::maxLength(5000)],
            'key_benefits' => ['nullable', 'string', 'max:60000', RichText::maxLength(3000)],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.Media::maxKb()],
            'remove_photo' => ['nullable', 'boolean'],
            'price' => ['nullable', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ] + $this->linkRules());
    }

    private function present(BrandProduct $item): array
    {
        return [
            'id' => $item->id,
            'type' => $item->type,
            'name' => $item->name,
            'description' => RichText::toEditable($item->description),
            'key_benefits' => RichText::toEditable($item->key_benefits),
            'photo_url' => $item->photoUrl(),
            'price' => $item->price,
            'is_active' => $item->is_active,
            'links' => $this->presentLinks($item->links),
            'share_url' => $item->shareUrl(),
            'created_by' => $item->creator?->name,
            'updated_label' => LocalTime::label($item->updated_at),
        ];
    }
}
