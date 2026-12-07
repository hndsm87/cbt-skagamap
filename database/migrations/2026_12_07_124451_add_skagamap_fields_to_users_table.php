<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('skagamap_user_id')->nullable()->unique()->after('id');
            $table->string('nip', 50)->nullable()->index()->after('name');
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->json('roles')->nullable()->after('password');
            $table->boolean('is_active')->default(true)->index()->after('roles');
            $table->timestamp('last_sso_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'skagamap_user_id',
                'nip',
                'roles',
                'is_active',
                'last_sso_at',
            ]);
        });
    }
};
