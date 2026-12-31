<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Long work on the objects of a bucket, run by the queue worker: emptying a bucket, deleting
        // folders, preparing a ZIP, extracting one. The row is the state every page shows.
        Schema::create('operations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);
            $table->string('bucket');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('payload')->nullable();
            $table->string('status', 16)->index();
            $table->text('message')->nullable();
            $table->unsignedBigInteger('items_done')->default(0);
            $table->unsignedBigInteger('items_total')->nullable();
            $table->unsignedBigInteger('bytes_done')->default(0);
            $table->unsignedBigInteger('bytes_total')->nullable();
            $table->text('result')->nullable();
            // Which worker process holds it: a second delivery of the same job finds it taken.
            $table->string('lease', 40)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('cancel_requested_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            // A ZIP waits to be downloaded until then.
            $table->timestamp('expires_at')->nullable();
            // Closed by who started it, in the panel at the bottom of every page.
            $table->timestamp('dismissed_at')->nullable();
            // An emptied bucket: its mirror has run since, so what it lost is accounted for.
            $table->timestamp('mirrored_at')->nullable();
            $table->timestamps();
            $table->index(['bucket', 'type']);
        });

        // The bell of servers already installed gets the new events, on by default.
        foreach (DB::table('notification_channels')->where('type', 'panel')->get() as $bell) {
            $events = json_decode((string) $bell->events, true) ?: [];
            $events = array_values(array_unique([...$events, 'bucket.emptying', 'bucket.emptied', 'operation.completed', 'operation.failed']));
            DB::table('notification_channels')->where('id', $bell->id)->update(['events' => json_encode($events)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operations');
    }
};
