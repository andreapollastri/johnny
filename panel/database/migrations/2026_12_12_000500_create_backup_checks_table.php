<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Checks that the backups other servers write to Johnny are there, recent, big enough and readable.
        Schema::create('backup_checks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('bucket');
            $table->string('path', 1024);
            $table->unsignedTinyInteger('day_offset')->default(0);
            $table->unsignedBigInteger('min_bytes')->nullable();
            $table->unsignedInteger('min_files')->nullable();
            $table->unsignedInteger('max_age_hours')->nullable();
            $table->boolean('test_archive')->default(false);
            $table->string('every', 16)->default('daily');
            $table->string('at', 5)->default('08:00');
            $table->unsignedTinyInteger('day')->default(1);
            $table->boolean('enabled')->default(true);
            $table->string('status', 16)->default('pending');
            $table->text('message')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('last_due_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('failing_since')->nullable();
            $table->timestamps();
            $table->index('bucket');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_checks');
    }
};
