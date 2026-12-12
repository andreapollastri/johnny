<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles: an admin does everything; a user works in the buckets assigned to them. Every account
 * that exists before this is an admin, as it was. Access keys remember who made them, so that a
 * user sees and manages their own keys only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('user')->after('email')->index();
        });

        DB::table('users')->update(['role' => 'admin']);

        Schema::create('bucket_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('bucket', 255);
            $table->timestamps();

            $table->unique(['user_id', 'bucket']);
            $table->index('bucket');
        });

        Schema::create('key_owners', function (Blueprint $table) {
            $table->string('key_id', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 128);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('key_owners');
        Schema::dropIfExists('bucket_user');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }
};
