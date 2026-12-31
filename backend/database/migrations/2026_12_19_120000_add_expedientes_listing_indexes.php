<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expedientes', function (Blueprint $table) {
            $table->index('created_at', 'expedientes_created_at_listing_idx');
            $table->index(['estado', 'deleted_at'], 'expedientes_estado_deleted_listing_idx');
        });
    }

    public function down(): void
    {
        Schema::table('expedientes', function (Blueprint $table) {
            $table->dropIndex('expedientes_created_at_listing_idx');
            $table->dropIndex('expedientes_estado_deleted_listing_idx');
        });
    }
};
