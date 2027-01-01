<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard banners (festivals, new features). Kept only on the Nexora
 * monitor site (edu.nexorait.lk) and made there by Nexora; every institute
 * reads them from it (App\Support\DashboardBanners). Empty on institutes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('message', 500)->nullable();
            $table->string('language', 2)->default('en'); // si / en
            $table->string('theme', 20)->default('plain');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('roles');                 // ["ADMIN","BRANCH_ADMIN","USER","TEACHER"]
            $table->json('sites')->nullable();     // institute hosts; null = every institute
            $table->string('link_url', 255)->nullable();
            $table->string('link_text', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'starts_on', 'ends_on'], 'dashboard_banners_active_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_banners');
    }
};
