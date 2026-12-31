<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How far the run under way is, for the page of the mirror; empty when none is.
        Schema::table('bucket_mirrors', function (Blueprint $table) {
            $table->json('progress')->nullable()->after('stats');
        });
    }

    public function down(): void
    {
        Schema::table('bucket_mirrors', function (Blueprint $table) {
            $table->dropColumn('progress');
        });
    }
};
