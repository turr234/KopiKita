<?php

namespace App\Http\Controllers;

use App\Models\product;
use App\Models\product_image;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class ProductImageController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $product_image = product_image::with('product')->latest()->paginate(10);
        return view('product_images.index', compact('product_image'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $products = product::all();
        return view('product_images.create', compact('products'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'image' => 'required|file|max:2048|mimes:jpeg,jpg,png,gif,webp',
            'is_primary' => 'required|boolean',
            'sort_order' => 'nullable|integer|min:0'
        ]);

        $validated['sort_order'] = $validated['sort_order'] ?? 0;
        $validated['image'] = MediaUrl::storeUploadedFile($request, 'image', 'images');

        if ($validated['is_primary']) {
            product_image::where('product_id', $validated['product_id'])
                ->update(['is_primary' => false]);
        }

        $created = product_image::create($validated);

        $product = product::find($created->product_id);
        if ($product && ($created->is_primary || empty($product->main_image))) {
            $product->update(['main_image' => $created->image]);
        }

        return redirect()->route('product_images.index')->with('success', 'Data Berhasil Ditambah');
    }

    /**
     * Display the specified resource.
     */
    public function show(product_image $product_image)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $product_image = product_image::findOrFail($id);
        return view('product_images.edit', compact('product_image'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'image' => 'nullable|file|max:2048|mimes:jpeg,jpg,png,gif,webp',
            'is_primary' => 'required|boolean',
            'sort_order' => 'required|numeric|min:0'
        ]);
        $product_image = product_image::findOrFail($id);

        if ($request->hasFile('image')) {
            $validated['image'] = MediaUrl::storeUploadedFile($request, 'image', 'images', $product_image->image);
        }

        if ($validated['is_primary']) {
            product_image::where('product_id', $validated['product_id'])
                ->where('id', '!=', $product_image->id)
                ->update(['is_primary' => false]);
        }

        $product_image->update($validated);

        $product = product::find($product_image->product_id);
        if ($product && ($product_image->is_primary || empty($product->main_image))) {
            $product->update(['main_image' => $product_image->image]);
        }

        return redirect()->route('product_images.index')->with('success', 'Data Foto Produk Berhasil Diupdate');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $product_image = product_image::findOrFail($id);
        $product_image->delete();
        return redirect()->route('product_images.index')->with('success', 'Data Foto Berhasil Dihapus');
    }
}
