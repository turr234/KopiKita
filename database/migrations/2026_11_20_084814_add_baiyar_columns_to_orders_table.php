<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'baiyar_payment_id')) {
                    $table->string('baiyar_payment_id', 100)->nullable()->index()->after('payment_url');
                }
                if (!Schema::hasColumn('orders', 'baiyar_instruction')) {
                    $table->json('baiyar_instruction')->nullable()->after('baiyar_payment_id');
                }
                if (!Schema::hasColumn('orders', 'baiyar_qr_content')) {
                    $table->text('baiyar_qr_content')->nullable()->after('baiyar_instruction');
                }
                if (!Schema::hasColumn('orders', 'baiyar_va_number')) {
                    $table->string('baiyar_va_number', 50)->nullable()->after('baiyar_qr_content');
                }
                if (!Schema::hasColumn('orders', 'baiyar_status')) {
                    $table->string('baiyar_status', 50)->nullable()->after('baiyar_va_number');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $columns = ['baiyar_payment_id', 'baiyar_instruction', 'baiyar_qr_content', 'baiyar_va_number', 'baiyar_status'];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('orders', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
