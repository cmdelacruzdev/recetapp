<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipe_ingredient', function (Blueprint $table) {
            if (!Schema::hasColumn('recipe_ingredient', 'quantity_value')) {
                $table->decimal('quantity_value', 10, 3)->nullable()->after('quantity');
            }
            if (!Schema::hasColumn('recipe_ingredient', 'quantity_unit')) {
                $table->string('quantity_unit', 4)->nullable()->after('quantity_value');
            }
            if (!Schema::hasColumn('recipe_ingredient', 'quantity_to_taste')) {
                $table->boolean('quantity_to_taste')->default(false)->after('quantity_unit');
            }
        });
    }

    public function down(): void
    {
        Schema::table('recipe_ingredient', function (Blueprint $table) {
            if (Schema::hasColumn('recipe_ingredient', 'quantity_to_taste')) {
                $table->dropColumn('quantity_to_taste');
            }
            if (Schema::hasColumn('recipe_ingredient', 'quantity_unit')) {
                $table->dropColumn('quantity_unit');
            }
            if (Schema::hasColumn('recipe_ingredient', 'quantity_value')) {
                $table->dropColumn('quantity_value');
            }
        });
    }
};
