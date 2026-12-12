<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Buckets anyone can read over HTTPS, at /_public/<bucket>/ of the S3 domain or on a
        // domain of their own, through a cache with rules and a purge. Set by admins.
        Schema::create('public_buckets', function (Blueprint $table) {
            $table->id();
            $table->string('bucket')->unique();
            $table->string('domain')->nullable()->unique();
            $table->string('index_document')->default('index.html');
            $table->string('error_document')->nullable();
            $table->unsignedInteger('cache_ttl')->default(3600);
            $table->unsignedInteger('browser_ttl')->default(300);
            $table->unsignedInteger('max_size_mb')->default(1024);
            $table->json('rules')->nullable();
            $table->string('status', 16)->default('pending');
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_buckets');
    }
};
