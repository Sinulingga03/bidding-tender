<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('vendor')->after('password'); // admin|moderator|vendor
            $table->foreignId('vendor_id')->nullable()->after('role');
            $table->boolean('is_active')->default(true)->after('vendor_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'vendor_id', 'is_active']);
        });
    }
};
