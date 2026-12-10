<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_requests', function (Blueprint $table) {
            $table->id();
            // One request row per customer; a rejected customer re-submits by updating it.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Nullable + unique: one Etsy order can unlock only one account.
            // Cleared on rejection so a mistyped/stolen ID doesn't block the real owner.
            $table->string('etsy_order_id', 32)->nullable()->unique();
            $table->string('rejected_order_id', 32)->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending | approved | rejected
            $table->text('admin_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_requests');
    }
};
