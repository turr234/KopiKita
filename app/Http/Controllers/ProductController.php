<?php

namespace App\Http\Controllers;

use App\Models\product;
use App\Models\product_image;
use App\Support\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\JenisProducts;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // 1. Ambil data produk terbaru dengan pagination (10 item per halaman)
        $product = product::with('images')->latest()->paginate(10);

        // 2. Kirim data $product beserta variabel $i untuk penomoran pagination yang konsisten
        return view('products.index', compact('product'))
            ->with('i', (request()->input('page', 1) - 1) * 10);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $jenisProducts = JenisProducts::all();
        return view('products.create', compact('jenisProducts'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'slug' => 'nullable|string|max:180',
            'sku' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'detail' => 'nullable|string',
            'origin' => 'nullable|string|max:100',
            'tasting_notes' => 'nullable|string|max:255',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'weight' => 'required|numeric|min:0',
            'main_image' => 'nullable|file|max:2048|mimes:jpeg,gif,png,jpg,webp',
            'main_image_url' => 'nullable|string|max:255',
            'sold_count' => 'nullable|integer|min:0',
            'grind_options'   => 'nullable|array',
            'grind_options.*' => 'integer|exists:jenis_products,id',
            'is_featured' => 'required|boolean',
            'is_active' => 'required|boolean',
            'sold_count' => 'nullable|integer|min:0'
        ]);

        $data = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? ($validated['detail'] ?? ''),
            'origin' => $validated['origin'] ?? null,
            'grind_options' => implode(',', $validated['grind_options'] ?? []),
            'tasting_notes' => $validated['tasting_notes'] ?? null,
            'price' => $validated['price'],
            'discount_price' => $validated['discount_price'] ?? null,
            'stock' => $validated['stock'],
            'weight' => $validated['weight'],
            'is_featured' => $validated['is_featured'],
            'is_active' => $validated['is_active'],
            'sold_count' => $validated['sold_count'] ?? 0,
        ];

        if ($request->hasFile('main_image')) {
            $data['main_image'] = MediaUrl::storeUploadedFile($request, 'main_image', 'main_image');
        } elseif (!empty($validated['main_image_url'])) {
            $data['main_image'] = trim($validated['main_image_url']);
        }

        $created = product::create($data);

        if (!empty($created->main_image)) {
            $this->syncPrimaryProductImage($created);
        }

        return redirect()->route('products.index')->with('success', 'Data Berhasil Ditambah');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $product = product::with('images')->findOrFail($id);
        return view('products.show', compact('product'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $product = product::with('images')->findOrFail($id);
        $jenisProducts = JenisProducts::all();
        return view('products.edit', compact('product', 'jenisProducts'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'slug' => 'nullable|string|max:180',
            'sku'  => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'detail' => 'nullable|string',
            'origin' => 'nullable|string|max:100',
            'tasting_notes' => 'nullable|string|max:255',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'weight' => 'required|numeric|min:0',
            'main_image' => 'nullable|file|max:2048|mimes:jpeg,png,jpg,gif,webp',
            'main_image_url' => 'nullable|string|max:255',
            'is_featured' => 'required|boolean',
            'is_active' => 'required|boolean',
            'sold_count' => 'nullable|integer|min:0',
            'grind_options'   => 'nullable|array',
            'grind_options.*' => 'integer|exists:jenis_products,id'
        ]);

        $product = product::findOrFail($id);

        $data = [
            'name' => $validated['name'],
            'grind_options' => implode(',', $validated['grind_options'] ?? []),
            'slug' => ($validated['slug'] ?? null) ?: $product->slug,
            'sku'  => ($validated['sku']  ?? null) ?: $product->sku,
            'description' => $validated['description'] ?? ($validated['detail'] ?? $product->description),
            'origin' => $validated['origin'] ?? $product->origin,
            'tasting_notes' => $validated['tasting_notes'] ?? $product->tasting_notes,
            'price' => $validated['price'],
            'discount_price' => $validated['discount_price'] ?? null,
            'stock' => $validated['stock'],
            'weight' => $validated['weight'],
            'is_featured' => $validated['is_featured'],
            'is_active' => $validated['is_active'],
            'sold_count' => $validated['sold_count'] ?? $product->sold_count ?? 0,
        ];

        $imageChanged = false;
        if ($request->hasFile('main_image')) {
            $data['main_image'] = MediaUrl::storeUploadedFile($request, 'main_image', 'main_image', $product->main_image);
            $imageChanged = true;
        } elseif ($request->filled('main_image_url') && trim($validated['main_image_url']) !== $product->main_image) {
            $data['main_image'] = trim($validated['main_image_url']);
            $imageChanged = true;
        }

        $product->update($data);

        if ($imageChanged && !empty($product->main_image)) {
            $this->syncPrimaryProductImage($product);
        }

        return redirect()->route('products.index')->with('success', 'Data Berhasil Diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(product $product)
    {
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Data Berhasil Dihapus');
    }

    private function syncPrimaryProductImage(product $product): void
    {
        product_image::where('product_id', $product->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);

        product_image::updateOrCreate(
            ['product_id' => $product->id, 'image' => $product->main_image],
            ['is_primary' => true, 'sort_order' => 0]
        );
    }
}
