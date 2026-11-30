<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_equivalents')) {
            Schema::create('product_equivalents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('equivalent_product_id')->constrained('products')->cascadeOnDelete();
                $table->string('equivalence_type', 40)->default('oem_equivalent');
                $table->string('reference_code', 100)->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->unique(['product_id', 'equivalent_product_id'], 'product_equivalents_unique');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'auto_pricing_enabled')) {
                $table->boolean('auto_pricing_enabled')->default(false)->after('supplier_price');
            }
            if (! Schema::hasColumn('products', 'target_margin_percent')) {
                $table->decimal('target_margin_percent', 6, 2)->nullable()->after('auto_pricing_enabled');
            }
            if (! Schema::hasColumn('products', 'estimated_shipping_buffer')) {
                $table->decimal('estimated_shipping_buffer', 10, 2)->default(0.00)->after('target_margin_percent');
            }
            if (! Schema::hasColumn('products', 'fulfillment_model')) {
                $table->string('fulfillment_model', 30)->default('hybrid')->after('stock_status');
            }
        });

        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_items', 'fulfillment_model')) {
                $table->string('fulfillment_model', 30)->default('warehouse')->after('product_image');
            }
            if (! Schema::hasColumn('order_items', 'fulfilled_by_supplier_id')) {
                $table->foreignId('fulfilled_by_supplier_id')->nullable()->after('fulfillment_model')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('order_items', 'supplier_offer_id')) {
                $table->foreignId('supplier_offer_id')->nullable()->after('fulfilled_by_supplier_id')->constrained('supplier_offers')->nullOnDelete();
            }
            if (! Schema::hasColumn('order_items', 'supplier_fulfillment_status')) {
                $table->string('supplier_fulfillment_status', 30)->default('not_applicable')->after('supplier_offer_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            if (Schema::hasColumn('order_items', 'supplier_offer_id')) {
                $table->dropConstrainedForeignId('supplier_offer_id');
            }
            if (Schema::hasColumn('order_items', 'fulfilled_by_supplier_id')) {
                $table->dropConstrainedForeignId('fulfilled_by_supplier_id');
            }
            if (Schema::hasColumn('order_items', 'supplier_fulfillment_status')) {
                $table->dropColumn('supplier_fulfillment_status');
            }
            if (Schema::hasColumn('order_items', 'fulfillment_model')) {
                $table->dropColumn('fulfillment_model');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            foreach (['fulfillment_model', 'estimated_shipping_buffer', 'target_margin_percent', 'auto_pricing_enabled'] as $col) {
                if (Schema::hasColumn('products', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('product_equivalents');
    }
};
