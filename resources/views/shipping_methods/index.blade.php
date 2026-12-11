@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    {{-- Notifikasi Flash Message --}}
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                <div>{{ session('success') }}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div>{{ session('error') }}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-bold text-dark">Metode Pengiriman Kurir</h5>
                <small class="text-muted">Daftar ekspedisi, tarif ongkir, dan promo gratis ongkir di halaman checkout</small>
            </div>
            <a href="{{ route('shipping_methods.create') }}" class="btn btn-primary btn-sm px-3 py-2 fw-medium">
                + Tambah Kurir
            </a>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;">
                    <thead class="table-light text-secondary text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">
                        <tr>
                            <th class="text-center py-3" style="width: 60px;">No</th>
                            <th>Kurir</th>
                            <th>Layanan</th>
                            <th class="text-end">Ongkir</th>
                            <th class="text-center">Gratis Ongkir</th>
                            <th class="text-center">Status</th>
                            <th class="text-center" style="width: 70px;">Urutan</th>
                            <th class="text-center" style="width: 140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="border-top-0">
                        @forelse ($shippingMethods as $item)
                            <tr>
                                <td class="text-center text-muted fw-bold">{{ $loop->iteration }}</td>

                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-light text-dark border fw-semibold" style="min-width: 56px;">
                                            @if ($item->badge)
                                                {{ $item->badge }}
                                            @else
                                                <i class="bi bi-truck"></i>
                                            @endif
                                        </span>
                                        <div>
                                            <div class="fw-semibold text-dark">{{ $item->name }}</div>
                                            <div class="small text-muted font-monospace">{{ $item->code }}</div>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <div class="text-secondary small">{{ $item->eta ?? '-' }}</div>
                                    @if ($item->note)
                                        <div class="text-muted small text-truncate" style="max-width: 300px;" title="{{ $item->note }}">
                                            {{ $item->note }}
                                        </div>
                                    @endif
                                </td>

                                <td class="text-end fw-semibold text-dark">
                                    {{ (int) $item->cost === 0 ? 'Rp 0' : 'Rp ' . number_format((int) $item->cost, 0, ',', '.') }}
                                </td>

                                <td class="text-center">
                                    @if ($item->free_on_promo)
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-2 py-1">
                                            Ikut promo
                                        </span>
                                    @else
                                        <span class="badge bg-light text-secondary border px-2 py-1">Tidak</span>
                                    @endif
                                </td>

                                <td class="text-center">
                                    @if ($item->is_active)
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-2 py-1">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle px-2 py-1">
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>

                                <td class="text-center text-muted">{{ $item->sort_order }}</td>

                                <td class="text-center">
                                    <div class="btn-group btn-group-sm" role="group">
                                        <a href="{{ route('shipping_methods.edit', $item->id) }}" class="btn btn-outline-primary" title="Edit">Edit</a>
                                        <form action="{{ route('shipping_methods.destroy', $item->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" onclick="return confirm('Yakin ingin menghapus metode pengiriman ini?')" title="Hapus">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-5">
                                    <p class="mb-0">Belum ada metode pengiriman. Checkout tidak bisa diproses sebelum ada kurir aktif.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($shippingMethods->hasPages())
            <div class="card-footer bg-white border-top py-3 d-flex justify-content-end">
                {{ $shippingMethods->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
