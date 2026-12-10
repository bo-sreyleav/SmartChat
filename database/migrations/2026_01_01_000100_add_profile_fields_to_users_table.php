<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 40)->nullable()->unique()->after('name');
            $table->string('avatar_path')->nullable()->after('email');
            $table->string('bio', 160)->nullable()->after('avatar_path');
            $table->json('preferences')->nullable()->after('bio');
            $table->timestamp('last_seen_at')->nullable()->index()->after('preferences');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'avatar_path', 'bio', 'preferences', 'last_seen_at']);
        });
    }
};
