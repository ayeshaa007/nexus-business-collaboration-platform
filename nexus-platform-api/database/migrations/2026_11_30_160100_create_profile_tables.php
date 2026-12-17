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
        Schema::create('entrepreneur_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('startup_name')->nullable();
            $table->text('pitch_summary')->nullable();
            $table->string('funding_needed', 100)->nullable();
            $table->string('industry', 100)->nullable();
            $table->string('location', 255)->nullable();
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->unsignedSmallInteger('team_size')->nullable();
            $table->timestamps();
        });

        Schema::create('investor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('investment_interests')->nullable();
            $table->json('investment_stage')->nullable();
            $table->json('portfolio_companies')->nullable();
            $table->unsignedInteger('total_investments')->default(0);
            $table->string('minimum_investment', 100)->nullable();
            $table->string('maximum_investment', 100)->nullable();
            $table->string('location', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investor_profiles');
        Schema::dropIfExists('entrepreneur_profiles');
    }
};
