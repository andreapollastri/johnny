<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A bucket copied by Johnny into <bucket>-mirror: current/ plus history/<time>/.
        Schema::create('bucket_mirrors', function (Blueprint $table) {
            $table->id();
            $table->string('bucket')->unique();
            $table->string('mirror_bucket')->unique();
            $table->json('rules');
            $table->string('status', 16)->default('idle');
            $table->timestamp('last_due_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->text('message')->nullable();
            $table->json('stats')->nullable();
            $table->timestamp('frozen_at')->nullable();
            $table->text('frozen_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bucket_mirrors');
    }
};
