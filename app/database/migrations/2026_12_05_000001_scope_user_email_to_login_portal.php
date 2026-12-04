<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login_scope', 5)->virtualAs("CASE WHEN role = 'admin' THEN 'admin' ELSE 'user' END");
            $table->unique(['email', 'login_scope']);
            $table->dropUnique(['email']);
        });
    }

    public function down(): void
    {
        // Restore the old constraint first: fail without deleting either account if emails now overlap.
        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
            $table->dropUnique(['email', 'login_scope']);
            $table->dropColumn('login_scope');
        });
    }
};
