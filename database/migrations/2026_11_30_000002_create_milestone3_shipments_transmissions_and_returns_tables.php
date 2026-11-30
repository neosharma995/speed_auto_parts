<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_shipments')) {
            Schema::create('order_shipments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->string('package_number', 60);
                $table->string('fulfillment_model', 30)->default('warehouse');
                $table->foreignId('supplier_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('consolidation_status', 40)->default('standalone');
                $table->string('carrier_name', 120)->nullable();
                $table->string('tracking_number', 120)->nullable();
                $table->string('tracking_url', 255)->nullable();
                $table->string('status', 30)->default('pending');
                $table->text('notes')->nullable();
                $table->timestamp('shipped_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_items', 'order_shipment_id')) {
                $table->foreignId('order_shipment_id')->nullable()->after('supplier_fulfillment_status')->constrained('order_shipments')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('supplier_order_transmissions')) {
            Schema::create('supplier_order_transmissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_shipment_id')->nullable()->constrained('order_shipments')->nullOnDelete();
                $table->foreignId('supplier_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('connector_id')->nullable()->constrained('supplier_connectors')->nullOnDelete();
                $table->string('transmission_mode', 20)->default('manual');
                $table->string('status', 30)->default('manual_pending');
                $table->string('external_order_reference', 120)->nullable();
                $table->json('request_payload')->nullable();
                $table->json('response_payload')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('transmitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('return_requests')) {
            Schema::create('return_requests', function (Blueprint $table) {
                $table->id();
                $table->string('rma_number', 60)->unique();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('customer_name');
                $table->string('customer_email');
                $table->string('country_code', 5)->default('AE');
                $table->string('reason', 50)->default('defective');
                $table->text('customer_notes')->nullable();
                $table->unsignedInteger('quantity')->default(1);
                $table->string('resolution_type', 30)->default('full_refund');
                $table->string('status', 30)->default('requested');
                $table->text('return_address')->nullable();
                $table->text('return_instructions')->nullable();
                $table->string('return_tracking_number', 120)->nullable();
                $table->string('inspection_status', 40)->default('pending');
                $table->text('inspection_notes')->nullable();
                $table->decimal('refund_amount', 12, 2)->default(0.00);
                $table->string('credit_note_code', 60)->nullable();
                $table->foreignId('exchange_order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->foreignId('supplier_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('supplier_claim_status', 30)->default('none');
                $table->text('supplier_claim_notes')->nullable();
                $table->timestamp('authorized_at')->nullable();
                $table->timestamp('inspected_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('regional_pricing_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('regional_pricing_rules', 'return_window_days')) {
                $table->unsignedInteger('return_window_days')->default(14)->after('notes');
            }
            if (! Schema::hasColumn('regional_pricing_rules', 'restocking_fee_percent')) {
                $table->decimal('restocking_fee_percent', 5, 2)->default(0.00)->after('return_window_days');
            }
            if (! Schema::hasColumn('regional_pricing_rules', 'return_shipping_paid_by')) {
                $table->string('return_shipping_paid_by', 40)->default('defective_only_merchant')->after('restocking_fee_percent');
            }
            if (! Schema::hasColumn('regional_pricing_rules', 'allow_exchanges')) {
                $table->boolean('allow_exchanges')->default(true)->after('return_shipping_paid_by');
            }
            if (! Schema::hasColumn('regional_pricing_rules', 'allow_credit_notes')) {
                $table->boolean('allow_credit_notes')->default(true)->after('allow_exchanges');
            }
            if (! Schema::hasColumn('regional_pricing_rules', 'return_address')) {
                $table->text('return_address')->nullable()->after('allow_credit_notes');
            }
            if (! Schema::hasColumn('regional_pricing_rules', 'return_instructions')) {
                $table->text('return_instructions')->nullable()->after('return_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('regional_pricing_rules', function (Blueprint $table) {
            foreach ([
                'return_instructions',
                'return_address',
                'allow_credit_notes',
                'allow_exchanges',
                'return_shipping_paid_by',
                'restocking_fee_percent',
                'return_window_days',
            ] as $col) {
                if (Schema::hasColumn('regional_pricing_rules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('return_requests');
        Schema::dropIfExists('supplier_order_transmissions');

        Schema::table('order_items', function (Blueprint $table) {
            if (Schema::hasColumn('order_items', 'order_shipment_id')) {
                $table->dropConstrainedForeignId('order_shipment_id');
            }
        });

        Schema::dropIfExists('order_shipments');
    }
};
