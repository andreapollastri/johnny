<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Encrypted files opened for download: the decrypted copy waits an hour, then goes.
        // The password is never stored.
        Schema::create('decrypted_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('bucket');
            $table->string('key', 1024);
            $table->string('format', 16);
            $table->string('status', 16);
            $table->text('message')->nullable();
            $table->string('path', 1024)->nullable();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decrypted_files');
    }
};
