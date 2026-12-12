<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every few minutes: the objects and bytes of each bucket, and Garage's count of delete and
        // write calls. A sharp drop, or a burst of calls, is an alert. Kept two days.
        Schema::create('activity_samples', function (Blueprint $table) {
            $table->id();
            $table->string('scope');
            $table->unsignedBigInteger('objects')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedBigInteger('deletes')->nullable();
            $table->unsignedBigInteger('writes')->nullable();
            $table->timestamp('taken_at');
            $table->index(['scope', 'taken_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_samples');
    }
};
