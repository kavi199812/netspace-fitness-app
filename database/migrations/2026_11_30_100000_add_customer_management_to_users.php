<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // false = suspended by the shop owner: cannot sign in or use the app.
            $table->boolean('is_active')->default(true)->after('is_admin');
            // Private note for the shop owner ("paid by bank transfer", "asked for refund"...). Never shown to the customer.
            $table->text('admin_note')->nullable()->after('scan_credits');
            $table->timestamp('last_login_at')->nullable()->after('admin_note');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'admin_note', 'last_login_at']);
        });
    }
};
