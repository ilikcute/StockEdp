<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            if (! Schema::hasIndex('stock_movements', 'idx_mov_loc_occ_prod')) {
                $table->index(['location_id', 'occurred_at', 'product_id'], 'idx_mov_loc_occ_prod');
            }

            if (! Schema::hasIndex('stock_movements', 'idx_mov_loc_type_created')) {
                $table->index(['location_id', 'movement_type', 'created_at'], 'idx_mov_loc_type_created');
            }

            if (! Schema::hasIndex('stock_movements', 'idx_mov_loc_type_occ_prod')) {
                $table->index(['location_id', 'movement_type', 'occurred_at', 'product_id'], 'idx_mov_loc_type_occ_prod');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            foreach (['idx_mov_loc_occ_prod', 'idx_mov_loc_type_created', 'idx_mov_loc_type_occ_prod'] as $indexName) {
                if (Schema::hasIndex('stock_movements', $indexName)) {
                    $table->dropIndex($indexName);
                }
            }
        });
    }
};
