<?php

namespace App\Http\Controllers;

use App\Models\shipping_method;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShippingMethodsController extends Controller
{
    /**
     * Daftar metode pengiriman.
     */
    public function index()
    {
        $shippingMethods = shipping_method::orderBy('sort_order')->orderBy('id')->paginate(15);

        return view('shipping_methods.index', compact('shippingMethods'));
    }

    /**
     * Form tambah metode pengiriman.
     */
    public function create()
    {
        $nextSort = (int) shipping_method::max('sort_order') + 1;

        return view('shipping_methods.create', compact('nextSort'));
    }

    /**
     * Simpan metode pengiriman baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());

        $validated['code'] = $this->uniqueCode($validated['code'] ?? null, $validated['name']);
        $validated['cost'] = $validated['cost'] ?? 0;
        $validated['free_on_promo'] = (bool) ($validated['free_on_promo'] ?? false);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);
        $validated['sort_order'] = $validated['sort_order'] ?? ((int) shipping_method::max('sort_order') + 1);

        shipping_method::create($validated);

        return redirect()->route('shipping_methods.index')
            ->with('success', 'Metode pengiriman berhasil ditambahkan.');
    }

    /**
     * Detail (dialihkan ke form edit).
     */
    public function show($id)
    {
        return redirect()->route('shipping_methods.edit', $id);
    }

    /**
     * Form edit metode pengiriman.
     */
    public function edit($id)
    {
        $shippingMethod = shipping_method::findOrFail($id);

        return view('shipping_methods.edit', compact('shippingMethod'));
    }

    /**
     * Update metode pengiriman. Kode tidak boleh berubah agar data pesanan lama tetap valid.
     */
    public function update(Request $request, $id)
    {
        $shippingMethod = shipping_method::findOrFail($id);

        $validated = $request->validate($this->rules($shippingMethod->id));

        $validated['free_on_promo'] = (bool) ($validated['free_on_promo'] ?? false);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);
        $validated['sort_order'] = $validated['sort_order'] ?? $shippingMethod->sort_order;

        $shippingMethod->update($validated);

        return redirect()->route('shipping_methods.index')
            ->with('success', 'Metode pengiriman berhasil diperbarui.');
    }

    /**
     * Hapus metode pengiriman.
     */
    public function destroy($id)
    {
        $shippingMethod = shipping_method::findOrFail($id);

        if ($shippingMethod->is_active && shipping_method::where('is_active', true)->count() <= 1) {
            return redirect()->route('shipping_methods.index')
                ->with('error', 'Metode pengiriman aktif terakhir tidak boleh dihapus. Nonaktifkan atau tambah metode lain dulu.');
        }

        $shippingMethod->delete();

        return redirect()->route('shipping_methods.index')
            ->with('success', 'Metode pengiriman berhasil dihapus.');
    }

    /**
     * Aturan validasi form.
     */
    protected function rules(?int $ignoreId = null): array
    {
        return [
            'code' => [
                'nullable', 'string', 'max:50', 'alpha_dash',
                Rule::unique('shipping_methods', 'code')->ignore($ignoreId),
            ],
            'name' => 'required|string|max:100',
            'badge' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:50',
            'eta' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
            'cost' => 'required|numeric|min:0',
            'free_on_promo' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ];
    }

    /**
     * Kode unik dari input manual atau otomatis dari nama.
     */
    protected function uniqueCode(?string $input, string $name): string
    {
        $base = Str::slug($input ?: $name) ?: 'kurir';
        $code = $base;
        $i = 2;

        while (shipping_method::where('code', $code)->exists()) {
            $code = $base . '-' . $i;
            $i++;
        }

        return $code;
    }
}
