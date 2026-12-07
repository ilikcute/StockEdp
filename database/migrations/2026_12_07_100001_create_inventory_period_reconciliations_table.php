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
        Schema::create('inventory_period_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_period_id')->constrained('inventory_periods')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at');
            $table->string('source_filename', 255);
            $table->string('pdf_branch_label', 150)->nullable();
            $table->string('pdf_period_label', 150)->nullable();
            $table->boolean('pdf_period_matches')->default(true);
            $table->string('status', 30)->default('DISCREPANCY');
            $table->boolean('is_stale')->default(false);
            $table->json('summary_json');
            $table->longText('parsed_pdf_payload');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['inventory_period_id', 'uploaded_at'], 'inv_period_reconcil_period_uploaded_idx');
            $table->index('status', 'inv_period_reconcil_status_idx');
        });

        Schema::create('inventory_period_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_id')
                ->constrained('inventory_period_reconciliations')
                ->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('sku', 100)->nullable();
            $table->string('plu', 100)->nullable();
            $table->string('item_name', 255);
            $table->boolean('product_exists_in_master')->default(false);
            $table->string('match_status', 30);

            $table->decimal('pdf_opening_qty', 15, 4)->default(0);
            $table->decimal('pdf_in_ho_qty', 15, 4)->default(0);
            $table->decimal('pdf_in_supplier_qty', 15, 4)->default(0);
            $table->decimal('pdf_in_mutation_qty', 15, 4)->default(0);
            $table->decimal('pdf_in_qty', 15, 4)->default(0);
            $table->decimal('pdf_out_user_qty', 15, 4)->default(0);
            $table->decimal('pdf_out_mutation_qty', 15, 4)->default(0);
            $table->decimal('pdf_out_return_qty', 15, 4)->default(0);
            $table->decimal('pdf_out_qty', 15, 4)->default(0);
            $table->decimal('pdf_adjustment_qty', 15, 4)->default(0);
            $table->decimal('pdf_closing_qty', 15, 4)->default(0);

            $table->decimal('pdf_opening_rp', 16, 2)->default(0);
            $table->decimal('pdf_in_rp', 16, 2)->default(0);
            $table->decimal('pdf_out_rp', 16, 2)->default(0);
            $table->decimal('pdf_adjustment_rp', 16, 2)->default(0);
            $table->decimal('pdf_closing_rp', 16, 2)->default(0);
            $table->decimal('pdf_unit_price', 14, 2)->default(0);

            $table->decimal('sys_opening_qty', 15, 4)->default(0);
            $table->decimal('sys_in_qty', 15, 4)->default(0);
            $table->decimal('sys_out_qty', 15, 4)->default(0);
            $table->decimal('sys_adjustment_qty', 15, 4)->default(0);
            $table->decimal('sys_closing_qty', 15, 4)->default(0);
            $table->decimal('sys_unit_price', 14, 2)->default(0);
            $table->decimal('sys_opening_rp', 16, 2)->default(0);
            $table->decimal('sys_in_rp', 16, 2)->default(0);
            $table->decimal('sys_out_rp', 16, 2)->default(0);
            $table->decimal('sys_adjustment_rp', 16, 2)->default(0);
            $table->decimal('sys_closing_rp', 16, 2)->default(0);

            $table->decimal('diff_opening_qty', 15, 4)->default(0);
            $table->decimal('diff_in_qty', 15, 4)->default(0);
            $table->decimal('diff_out_qty', 15, 4)->default(0);
            $table->decimal('diff_adjustment_qty', 15, 4)->default(0);
            $table->decimal('diff_closing_qty', 15, 4)->default(0);
            $table->decimal('diff_closing_rp', 16, 2)->default(0);

            $table->timestamp('price_synced_at')->nullable();
            $table->foreignId('price_synced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reconciliation_id', 'match_status'], 'inv_reconcil_items_status_idx');
            $table->index(['reconciliation_id', 'plu'], 'inv_reconcil_items_plu_idx');
            $table->index(['reconciliation_id', 'sku'], 'inv_reconcil_items_sku_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_period_reconciliation_items');
        Schema::dropIfExists('inventory_period_reconciliations');
    }
};
