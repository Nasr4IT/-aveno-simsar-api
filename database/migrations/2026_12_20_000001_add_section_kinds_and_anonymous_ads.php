<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Donation sections (client request 2026-12): a category has a kind —
//   sale             — normal listings (every existing category);
//   donation_request — people ask for help; no price; the poster may hide
//                      who they are (ads.hide_identity);
//   free_giveaway    — people give things away free; no price.
// ads.kind copies its category's kind on save, so lists and the API never
// need the category tree to know how to show an ad.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('kind', 20)->default('sale')->after('slug');
        });

        Schema::table('ads', function (Blueprint $table) {
            $table->string('kind', 20)->default('sale')->after('category_id');
            $table->boolean('hide_identity')->default(false)->after('hide_phone');
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn(['kind', 'hide_identity']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
