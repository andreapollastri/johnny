<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A public bucket without an index or error document of its own shows ready-made pages: here
        // is their look. The error document always has a name now, so one uploaded later is used.
        Schema::table('public_buckets', function (Blueprint $table) {
            $table->string('page_theme', 8)->default('auto')->after('error_document');
        });
        DB::table('public_buckets')->whereNull('error_document')->update(['error_document' => '404.html']);
    }

    public function down(): void
    {
        Schema::table('public_buckets', function (Blueprint $table) {
            $table->dropColumn('page_theme');
        });
    }
};
