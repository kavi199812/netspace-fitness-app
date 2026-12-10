<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per food eaten. `eaten_on` is the customer's own calendar date
        // (sent by their phone), so a late-night meal lands on the right day.
        Schema::create('food_log_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('eaten_on');
            $table->string('meal_type', 16); // breakfast | lunch | dinner | snack
            $table->string('name', 80);
            $table->decimal('portion_grams', 6, 1)->nullable();
            $table->unsignedInteger('calories');
            $table->decimal('protein_g', 6, 1)->default(0);
            $table->decimal('carbs_g', 6, 1)->default(0);
            $table->decimal('fat_g', 6, 1)->default(0);
            $table->string('source', 16)->default('manual'); // manual | scan
            $table->foreignId('food_scan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'eaten_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_log_entries');
    }
};
