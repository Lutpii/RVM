<?php

use App\Support\MigrationGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('reward_categories')) {
            Schema::create('reward_categories', fn (Blueprint $t) => $t->id());
        }
        foreach (['name', 'name_en', 'name_id', 'slug'] as $column) {
            if (!Schema::hasColumn('reward_categories', $column)) {
                Schema::table('reward_categories', function (Blueprint $t) use ($column) {
                    $field = $t->string($column, $column === 'slug' ? 150 : 50);
                    if (in_array($column, ['name_en', 'name_id'])) $field->nullable();
                });
            }
        }
        foreach (['created_at', 'updated_at'] as $column) {
            if (!Schema::hasColumn('reward_categories', $column)) {
                Schema::table('reward_categories', fn (Blueprint $t) => $t->timestamp($column)->nullable());
            }
        }
        if (!MigrationGuards::hasIndex('reward_categories', 'reward_categories_slug_unique')) {
            Schema::table('reward_categories', fn (Blueprint $t) => $t->unique('slug', 'reward_categories_slug_unique'));
        }
        if (!Schema::hasColumn('reward_items', 'reward_category_id')) {
            Schema::table('reward_items', fn (Blueprint $t) => $t->unsignedBigInteger('reward_category_id')->nullable());
        }
        if (!MigrationGuards::hasIndex('reward_items', 'ri_reward_category_idx')) {
            Schema::table('reward_items', fn (Blueprint $t) => $t->index('reward_category_id', 'ri_reward_category_idx'));
        }
        if (!MigrationGuards::hasForeignKey('reward_items', 'ri_reward_category_fk')) {
            Schema::table('reward_items', fn (Blueprint $t) => $t->foreign('reward_category_id', 'ri_reward_category_fk')
                ->references('id')->on('reward_categories')->restrictOnDelete());
        }
    }

    public function down(): void
    {
        if (MigrationGuards::hasForeignKey('reward_items', 'ri_reward_category_fk')) {
            Schema::table('reward_items', fn (Blueprint $t) => $t->dropForeign('ri_reward_category_fk'));
        }
        if (MigrationGuards::hasIndex('reward_items', 'ri_reward_category_idx')) {
            Schema::table('reward_items', fn (Blueprint $t) => $t->dropIndex('ri_reward_category_idx'));
        }
        if (Schema::hasColumn('reward_items', 'reward_category_id')) {
            Schema::table('reward_items', fn (Blueprint $t) => $t->dropColumn('reward_category_id'));
        }
        Schema::dropIfExists('reward_categories');
    }
};
