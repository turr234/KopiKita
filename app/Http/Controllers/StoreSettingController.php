<?php

namespace App\Http\Controllers;

use App\Models\store_setting;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class StoreSettingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $store_setting = store_setting::latest()->paginate(10);
        return view('store_settings.index', compact('store_setting'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('store_settings.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'store_name' => 'required|string|max:100',
            'tagline' => 'nullable|string|max:150',
            'logo' => 'nullable|file|max:2048|mimes:jpeg,jpg,png,gif,webp,svg',
            'favicon' => 'nullable|file|max:2048|mimes:jpeg,jpg,png,gif,webp,ico,svg',
            'email' => 'required|string',
            'phone' => 'nullable|string',
            'whatsapp' => 'nullable|string',
            'address' => 'nullable|string',
            'instagram_url' => 'nullable|string',
            'tiktok_url' => 'nullable|string',
            'facebook_url' => 'nullable|string',
            'about' => 'nullable|string',
            'minimum_stock_warning' => 'required|integer|min:0'
        ]);

        if ($request->hasFile('logo')) {
            $validated['logo'] = MediaUrl::storeUploadedFile($request, 'logo', 'store_settings');
        }
        if ($request->hasFile('favicon')) {
            $validated['favicon'] = MediaUrl::storeUploadedFile($request, 'favicon', 'store_settings');
        }

        store_setting::create($validated);
        return redirect()->route('store_settings.index')->with('success', 'Data Berhasil Ditambah');
    }

    /**
     * Display the specified resource.
     */
    public function show(store_setting $store_setting)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $store_setting = store_setting::findOrFail($id);
        return view('store_settings.edit', compact('store_setting'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'store_name' => 'required|string|max:100',
            'tagline' => 'nullable|string|max:150',
            'logo' => 'nullable|file|max:2048|mimes:jpeg,jpg,png,gif,webp,svg',
            'favicon' => 'nullable|file|max:2048|mimes:jpeg,jpg,png,gif,webp,ico,svg',
            'email' => 'required|string',
            'phone' => 'nullable|string',
            'whatsapp' => 'nullable|string',
            'address' => 'nullable|string',
            'instagram_url' => 'nullable|string',
            'tiktok_url' => 'nullable|string',
            'facebook_url' => 'nullable|string',
            'about' => 'nullable|string',
            'minimum_stock_warning' => 'required|integer|min:0'
        ]);

        $store_setting = store_setting::findOrFail($id);

        if ($request->hasFile('logo')) {
            $validated['logo'] = MediaUrl::storeUploadedFile($request, 'logo', 'store_settings', $store_setting->logo);
        } else {
            unset($validated['logo']);
        }

        if ($request->hasFile('favicon')) {
            $validated['favicon'] = MediaUrl::storeUploadedFile($request, 'favicon', 'store_settings', $store_setting->favicon);
        } else {
            unset($validated['favicon']);
        }

        $store_setting->update($validated);

        return redirect()->route('store_settings.index')->with('success', 'Pengaturan Toko Berhasil Diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(store_setting $store_setting)
    {
        $store_setting->delete();
        return redirect()->route('store_settings.index')->with('success', 'Data Berhasil Dihapus');
    }
}
