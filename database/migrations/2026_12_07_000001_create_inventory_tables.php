<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 20)->unique();
            $table->string('type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('racks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('code')->collation('utf8mb4_bin')->unique();
            $table->string('name')->nullable();
            $table->boolean('is_default_receiving')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('location_user', function (Blueprint $table) {
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'location_id']);
        });

        Schema::create('skus', function (Blueprint $table) {
            $table->id();
            $table->string('style_number');
            $table->string('colour');
            $table->string('size');
            $table->string('unit_barcode')->collation('utf8mb4_bin')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['style_number', 'colour', 'size']);
        });

        Schema::create('barcode_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $table->string('barcode')->collation('utf8mb4_bin')->unique();
            $table->string('source', 20)->default('factory');
            $table->timestamps();
        });

        Schema::create('pack_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('pack_size');
            $table->string('barcode')->collation('utf8mb4_bin')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['sku_id', 'pack_size']);
        });

        Schema::create('assortments', function (Blueprint $table) {
            $table->id();
            $table->string('barcode')->collation('utf8mb4_bin')->unique();
            $table->string('canonical_key', 512)->unique();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('assortment_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assortment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unique(['assortment_id', 'sku_id']);
        });

        Schema::create('barcode_registry', function (Blueprint $table) {
            $table->string('barcode', 191)->collation('utf8mb4_bin')->primary();
            $table->string('kind', 20);
            $table->string('owner_type');
            $table->unsignedBigInteger('owner_id');
            $table->timestamps();
            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('series', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['series', 'year']);
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('location_id')->constrained();
            $table->string('factory_reference');
            $table->foreignId('current_rack_id')->nullable()->constrained('racks');
            $table->string('idempotency_key')->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->string('scan_group', 64)->index();
            $table->foreignId('rack_id')->constrained();
            $table->foreignId('sku_id')->constrained();
            $table->string('scan_barcode');
            $table->string('pack_type', 20);
            $table->unsignedInteger('pack_size')->nullable();
            $table->unsignedInteger('pack_count');
            $table->unsignedInteger('pieces');
            $table->foreignId('assortment_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('source_location_id')->constrained('locations');
            $table->foreignId('destination_location_id')->constrained('locations');
            $table->foreignId('current_rack_id')->nullable()->constrained('racks');
            $table->string('idempotency_key')->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('dispatched_by')->nullable()->constrained('users');
            $table->timestamp('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->string('scan_group', 64)->index();
            $table->foreignId('rack_id')->constrained();
            $table->foreignId('sku_id')->constrained();
            $table->string('scan_barcode');
            $table->string('pack_type', 20);
            $table->unsignedInteger('pack_size')->nullable();
            $table->unsignedInteger('pack_count');
            $table->unsignedInteger('pieces');
            $table->foreignId('assortment_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('transfer_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('current_rack_id')->nullable()->constrained('racks');
            $table->string('status', 20)->default('draft')->index();
            $table->string('idempotency_key')->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transfer_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_receipt_id')->constrained()->cascadeOnDelete();
            $table->string('scan_group', 64)->index();
            $table->foreignId('rack_id')->constrained();
            $table->foreignId('sku_id')->constrained();
            $table->string('scan_barcode');
            $table->string('pack_type', 20);
            $table->unsignedInteger('pack_size')->nullable();
            $table->unsignedInteger('pack_count');
            $table->unsignedInteger('pieces');
            $table->foreignId('assortment_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('transfer_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained();
            $table->string('resolution_type', 30);
            $table->unsignedInteger('pieces');
            $table->foreignId('return_rack_id')->nullable()->constrained('racks');
            $table->string('reason');
            $table->string('idempotency_key')->unique();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('rack_moves', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('from_rack_id')->constrained('racks');
            $table->foreignId('to_rack_id')->constrained('racks');
            $table->string('status', 20)->default('draft')->index();
            $table->string('idempotency_key')->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('rack_move_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rack_move_id')->constrained()->cascadeOnDelete();
            $table->string('scan_group', 64)->index();
            $table->foreignId('sku_id')->constrained();
            $table->string('scan_barcode');
            $table->string('pack_type', 20);
            $table->unsignedInteger('pack_size')->nullable();
            $table->unsignedInteger('pack_count');
            $table->unsignedInteger('pieces');
            $table->foreignId('assortment_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('rack_id')->constrained();
            $table->string('type', 20);
            $table->string('status', 20)->default('draft')->index();
            $table->string('reason');
            $table->foreignId('reverses_adjustment_id')->nullable()->constrained('adjustments');
            $table->string('idempotency_key')->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained();
            $table->unsignedInteger('expected_quantity');
            $table->unsignedInteger('counted_quantity')->nullable();
            $table->integer('quantity_delta')->default(0);
            $table->string('scan_barcode')->nullable();
            $table->string('pack_type', 20)->nullable();
            $table->unsignedInteger('pack_size')->nullable();
            $table->unsignedInteger('pack_count')->nullable();
            $table->unsignedInteger('pieces')->default(0);
            $table->unsignedInteger('balance_before')->nullable();
            $table->unsignedInteger('balance_after')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rack_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();
            $table->unique(['rack_id', 'sku_id']);
        });

        Schema::create('transit_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();
            $table->unique(['transfer_id', 'sku_id']);
        });

        Schema::create('stock_ledgers', function (Blueprint $table) {
            $table->id();
            $table->string('entry_key')->unique();
            $table->string('posting_key')->index();
            $table->string('document_type', 40);
            $table->unsignedBigInteger('document_id');
            $table->foreignId('sku_id')->constrained();
            $table->foreignId('location_id')->nullable()->constrained();
            $table->foreignId('rack_id')->nullable()->constrained();
            $table->foreignId('transfer_id')->nullable()->constrained();
            $table->string('bucket', 20);
            $table->integer('quantity_delta');
            $table->unsignedInteger('balance_before');
            $table->unsignedInteger('balance_after');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('note')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->index(['document_type', 'document_id']);
            $table->index(['sku_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_ledgers');
        Schema::dropIfExists('transit_balances');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('adjustment_lines');
        Schema::dropIfExists('adjustments');
        Schema::dropIfExists('rack_move_lines');
        Schema::dropIfExists('rack_moves');
        Schema::dropIfExists('transfer_resolutions');
        Schema::dropIfExists('transfer_receipt_lines');
        Schema::dropIfExists('transfer_receipts');
        Schema::dropIfExists('transfer_lines');
        Schema::dropIfExists('transfers');
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('barcode_registry');
        Schema::dropIfExists('assortment_components');
        Schema::dropIfExists('assortments');
        Schema::dropIfExists('pack_definitions');
        Schema::dropIfExists('barcode_aliases');
        Schema::dropIfExists('skus');
        Schema::dropIfExists('location_user');
        Schema::dropIfExists('racks');
        Schema::dropIfExists('locations');
    }
};
