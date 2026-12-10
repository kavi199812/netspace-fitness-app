<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('unit_system', 16)->default('metric')->after('last_login_at');
            $table->timestamp('onboarded_at')->nullable()->after('unit_system');
            $table->timestamp('last_checkin_at')->nullable()->after('onboarded_at');
        });

        // Existing customers who already filled their profile don't need to repeat onboarding.
        $profiledUserIds = DB::table('assistant_profiles')->pluck('user_id');

        if ($profiledUserIds->isNotEmpty()) {
            DB::table('users')
                ->whereIn('id', $profiledUserIds)
                ->update([
                    'onboarded_at' => now(),
                    'last_checkin_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['unit_system', 'onboarded_at', 'last_checkin_at']);
        });
    }
};
