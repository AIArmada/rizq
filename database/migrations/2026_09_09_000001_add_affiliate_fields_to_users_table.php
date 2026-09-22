<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('affiliate_id')->nullable()->after('id')->index();
            $table->boolean('is_admin')->default(false)->after('password');
            $table->timestampTz('onboarding_completed_at')->nullable()->after('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['affiliate_id']);
            $table->dropColumn(['affiliate_id', 'is_admin', 'onboarding_completed_at']);
        });
    }
};
