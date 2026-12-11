@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center mb-2">
                        <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                        <strong class="mb-0">Terdapat beberapa kesalahan pengisian:</strong>
                    </div>
                    <ul class="mb-0 ps-3 small">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-0 fw-bold text-dark">Tambah Metode Pengiriman</h5>
                        <small class="text-muted">Metode aktif otomatis muncul di halaman checkout</small>
                    </div>
                    <a href="{{ route('shipping_methods.index') }}" class="btn btn-outline-secondary btn-sm px-3">
                        &larr; Kembali
                    </a>
                </div>

                <div class="card-body p-4">
                    <form action="{{ route('shipping_methods.store') }}" method="POST">
                        @csrf

                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="name" class="form-label fw-semibold small text-secondary">Nama Layanan <span class="text-danger">*</span></label>
                                <input type="text" id="name" name="name"
                                       class="form-control @error('name') is-invalid @enderror"
                                       value="{{ old('name') }}" placeholder="Contoh: JNE Reguler (REG)" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <label for="badge" class="form-label fw-semibold small text-secondary">Badge / Logo</label>
                                <input type="text" id="badge" name="badge"
                                       class="form-control @error('badge') is-invalid @enderror"
                                       value="{{ old('badge') }}" placeholder="JNE" maxlength="20">
                                <div class="form-text small">Teks singkat di kotak logo (kosongkan untuk pakai ikon).</div>
                                @error('badge')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label for="code" class="form-label fw-semibold small text-secondary">Kode</label>
                                <input type="text" id="code" name="code"
                                       class="form-control @error('code') is-invalid @enderror"
                                       value="{{ old('code') }}" placeholder="jne-reg">
                                <div class="form-text small">Kosongkan untuk dibuat otomatis dari nama.</div>
                                @error('code')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label for="icon" class="form-label fw-semibold small text-secondary">Ikon</label>
                                <input type="text" id="icon" name="icon"
                                       class="form-control @error('icon') is-invalid @enderror"
                                       value="{{ old('icon', 'fa-truck-fast') }}" placeholder="fa-truck-fast">
                                <div class="form-text small">Nama ikon FontAwesome, mis. <code>fa-truck-fast</code>.</div>
                                @error('icon')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12">
                                <label for="eta" class="form-label fw-semibold small text-secondary">Estimasi Tiba</label>
                                <input type="text" id="eta" name="eta"
                                       class="form-control @error('eta') is-invalid @enderror"
                                       value="{{ old('eta') }}" placeholder="Estimasi tiba 2–4 hari kerja">
                                @error('eta')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12">
                                <label for="note" class="form-label fw-semibold small text-secondary">Catatan Tambahan</label>
                                <textarea id="note" name="note" rows="2"
                                          class="form-control @error('note') is-invalid @enderror"
                                          placeholder="Contoh: Tarif flat untuk area dalam kota.">{{ old('note') }}</textarea>
                                @error('note')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <label for="cost" class="form-label fw-semibold small text-secondary">Ongkir (Rp) <span class="text-danger">*</span></label>
                                <input type="number" id="cost" name="cost" min="0" step="500"
                                       class="form-control @error('cost') is-invalid @enderror"
                                       value="{{ old('cost', 0) }}" required>
                                @error('cost')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <label for="free_on_promo" class="form-label fw-semibold small text-secondary">Promo Gratis Ongkir</label>
                                <select id="free_on_promo" name="free_on_promo" class="form-select">
                                    <option value="0" {{ old('free_on_promo', '0') == '0' ? 'selected' : '' }}>Tidak ikut</option>
                                    <option value="1" {{ old('free_on_promo') == '1' ? 'selected' : '' }}>Ikut promo</option>
                                </select>
                                <div class="form-text small">Berlaku bila subtotal belanja mencapai batas promo.</div>
                            </div>

                            <div class="col-md-2">
                                <label for="is_active" class="form-label fw-semibold small text-secondary">Status</label>
                                <select id="is_active" name="is_active" class="form-select">
                                    <option value="1" {{ old('is_active', '1') == '1' ? 'selected' : '' }}>Aktif</option>
                                    <option value="0" {{ old('is_active') == '0' ? 'selected' : '' }}>Nonaktif</option>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label for="sort_order" class="form-label fw-semibold small text-secondary">Urutan</label>
                                <input type="number" id="sort_order" name="sort_order" min="0"
                                       class="form-control @error('sort_order') is-invalid @enderror"
                                       value="{{ old('sort_order', $nextSort) }}">
                                @error('sort_order')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                            <a href="{{ route('shipping_methods.index') }}" class="btn btn-light px-4">Batal</a>
                            <button type="submit" class="btn btn-primary px-4 fw-medium">Simpan Kurir</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
