<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_period_reconciliations', function (Blueprint $table) {
            $table->unsignedBigInteger('inventory_period_id')->nullable()->change();
            $table->string('reconciliation_scope', 20)->default('MONTHLY')->after('inventory_period_id');
            $table->date('start_date')->nullable()->after('reconciliation_scope');
            $table->date('cutoff_date')->nullable()->after('start_date');
            $table->foreignId('category_id')->nullable()->after('cutoff_date')->constrained('categories')->nullOnDelete();

            $table->index(['reconciliation_scope', 'cutoff_date', 'category_id'], 'inv_reconcil_daily_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_period_reconciliations', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropIndex('inv_reconcil_daily_scope_idx');
            $table->dropColumn(['reconciliation_scope', 'start_date', 'cutoff_date', 'category_id']);
            $table->unsignedBigInteger('inventory_period_id')->nullable(false)->change();
        });
    }
};
