<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_categories', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->string('code', 64)->unique();
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->integer('display_order')->default(0);
            $t->timestampsTz();
        });
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->string('code', 80)->unique();
            $t->foreignId('category_id')->constrained('inventory_categories')->restrictOnDelete();
            $t->string('name', 160);
            $t->text('description')->nullable();
            $t->integer('length_mm')->nullable();
            $t->integer('width_mm')->nullable();
            $t->integer('height_mm')->nullable();
            $t->bigInteger('weight_grams')->nullable();
            $t->boolean('fragile')->default(false);
            $t->boolean('stackable')->default(false);
            $t->jsonb('permitted_orientations')->default(DB::raw("'[]'::jsonb"));
            $t->jsonb('handling_requirements')->default(DB::raw("'[]'::jsonb"));
            $t->unsignedSmallInteger('crew_required')->default(1);
            $t->boolean('disassembly_possible')->default(false);
            $t->boolean('restricted_goods')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->index(['category_id', 'is_active']);
        });
        Schema::create('inventory_variants', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $t->string('code', 80)->unique();
            $t->string('name', 120);
            $t->integer('length_mm')->nullable();
            $t->integer('width_mm')->nullable();
            $t->integer('height_mm')->nullable();
            $t->bigInteger('weight_grams')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->unique(['inventory_item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_variants');
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('inventory_categories');
    }
};
