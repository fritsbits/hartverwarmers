<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('fiches', function (Blueprint $table) {
            $table->timestamp('themes_matched_at')->nullable();
            $table->string('theme_match_catalogue_hash', 64)->nullable()->index();
        });

        Schema::table('fiche_theme', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fiche_theme', function (Blueprint $table) {
            $table->dropColumn('is_automatic');
        });

        Schema::table('fiches', function (Blueprint $table) {
            $table->dropIndex(['theme_match_catalogue_hash']);
            $table->dropColumn(['themes_matched_at', 'theme_match_catalogue_hash']);
        });
    }
};
