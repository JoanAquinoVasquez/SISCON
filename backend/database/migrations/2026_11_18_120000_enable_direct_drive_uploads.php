<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_uploads', function (Blueprint $table) {
            $table->text('drive_session_uri')->nullable()->after('drive_url');
            $table->string('local_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('file_uploads')->whereNull('local_path')->update(['local_path' => '']);

        Schema::table('file_uploads', function (Blueprint $table) {
            $table->dropColumn('drive_session_uri');
            $table->string('local_path')->nullable(false)->change();
        });
    }
};
