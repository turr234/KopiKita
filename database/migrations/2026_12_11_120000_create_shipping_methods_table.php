<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('badge', 20)->nullable();
            $table->string('icon', 50)->nullable();
            $table->string('eta', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->decimal('cost', 12, 2)->default(0);
            $table->boolean('free_on_promo')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });

        // Isi data awal dari config/shipping.php supaya checkout langsung jalan
        $now = now();
        $rows = [];
        $sort = 0;

        foreach (config('shipping.options', []) as $code => $option) {
            $rows[] = [
                'code' => $code,
                'name' => $option['label'] ?? $code,
                'badge' => $option['badge'] ?? null,
                'icon' => $option['icon'] ?? null,
                'eta' => $option['eta'] ?? null,
                'note' => $option['note'] ?? null,
                'cost' => $option['cost'] ?? 0,
                'free_on_promo' => (bool) ($option['free_on_promo'] ?? false),
                'is_active' => true,
                'sort_order' => ++$sort,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (!empty($rows)) {
            DB::table('shipping_methods')->insert($rows);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipping_methods');
    }
};
