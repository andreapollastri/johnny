<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The bell of servers already on 2.3.0 gets the new transfer events, on by default. */
    public function up(): void
    {
        foreach (DB::table('notification_channels')->where('type', 'panel')->get() as $bell) {
            $events = json_decode((string) $bell->events, true) ?: [];
            $events = array_values(array_unique([...$events, 'transfer.started', 'transfer.completed', 'transfer.cancelled']));
            DB::table('notification_channels')->where('id', $bell->id)->update(['events' => json_encode($events)]);
        }
    }

    public function down(): void
    {
        //
    }
};
