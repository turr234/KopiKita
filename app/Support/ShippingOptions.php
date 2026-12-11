<?php

namespace App\Support;

use App\Models\shipping_method;
use Throwable;

class ShippingOptions
{
    /**
     * Semua metode pengiriman aktif dari database (key => detail).
     * Key = kolom code. Fallback ke config hanya bila tabel belum ada.
     */
    public static function all(): array
    {
        try {
            $rows = shipping_method::active()->get();
        } catch (Throwable $e) {
            return config('shipping.options', []);
        }

        return $rows->mapWithKeys(function (shipping_method $row) {
            return [$row->code => [
                'id' => $row->id,
                'label' => $row->name,
                'badge' => $row->badge,
                'icon' => $row->icon,
                'eta' => $row->eta,
                'note' => $row->note,
                'cost' => (int) $row->cost,
                'free_on_promo' => (bool) $row->free_on_promo,
            ]];
        })->all();
    }

    /**
     * Batas minimal subtotal untuk gratis ongkir.
     */
    public static function freeMinimum(): int
    {
        return (int) config('shipping.free_shipping_min', 150000);
    }

    /**
     * Terima code, id, label sekarang, atau label lama -> kembalikan code.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $options = static::all();

        if (array_key_exists($value, $options)) {
            return $value;
        }

        if (ctype_digit($value)) {
            foreach ($options as $code => $option) {
                if ((string) ($option['id'] ?? '') === $value) {
                    return $code;
                }
            }
        }

        foreach ($options as $code => $option) {
            if (($option['label'] ?? null) === $value) {
                return $code;
            }
        }

        $legacy = config('shipping.legacy', []);

        if (isset($legacy[$value]) && array_key_exists($legacy[$value], $options)) {
            return $legacy[$value];
        }

        return null;
    }

    /**
     * Detail satu metode pengiriman.
     */
    public static function find(?string $value): ?array
    {
        $code = static::normalize($value);

        return $code ? (static::all()[$code] ?? null) : null;
    }

    /**
     * Nama metode siap tampil (disimpan ke orders.shipping_method).
     */
    public static function label(?string $value): ?string
    {
        $option = static::find($value);

        return $option['label'] ?? $value;
    }

    /**
     * Ongkir final setelah promo gratis ongkir.
     */
    public static function cost(?string $value, int $subtotal): int
    {
        $option = static::find($value);

        if (!$option) {
            return 0;
        }

        $cost = (int) ($option['cost'] ?? 0);

        if ($cost > 0 && !empty($option['free_on_promo']) && $subtotal >= static::freeMinimum()) {
            return 0;
        }

        return $cost;
    }

    /**
     * Nilai yang boleh dikirim form (code, id, label baru, dan label lama).
     */
    public static function allowedValues(): array
    {
        $values = [];

        foreach (static::all() as $code => $option) {
            $values[] = (string) $code;
            $values[] = (string) ($option['id'] ?? '');
            $values[] = (string) ($option['label'] ?? '');
        }

        foreach (array_keys(config('shipping.legacy', [])) as $legacyLabel) {
            $values[] = (string) $legacyLabel;
        }

        return array_values(array_unique(array_filter($values, fn ($v) => $v !== '')));
    }
}
