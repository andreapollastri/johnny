<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The usage of each bucket over time: size and objects, and the calls on the S3 API (from
        // Caddy's access log), every 5 minutes for 3 days and every hour for 30.
        Schema::create('bucket_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('bucket');
            $table->string('resolution', 4);
            $table->timestamp('at');
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedBigInteger('objects')->nullable();
            $table->unsignedBigInteger('reads')->default(0);
            $table->unsignedBigInteger('writes')->default(0);
            $table->unsignedBigInteger('deletes')->default(0);
            $table->unsignedBigInteger('lists')->default(0);
            $table->unsignedBigInteger('errors')->default(0);
            $table->unsignedBigInteger('bytes_in')->default(0);
            $table->unsignedBigInteger('bytes_out')->default(0);
            $table->unique(['bucket', 'resolution', 'at']);
            $table->index(['resolution', 'at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bucket_metrics');
    }
};
