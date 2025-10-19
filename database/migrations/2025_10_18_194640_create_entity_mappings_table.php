<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('entity_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type'); // company/contact/lead
            $table->unsignedBigInteger('staging_id');
            $table->unsignedBigInteger('survivor_staging_id')->nullable();
            $table->unsignedBigInteger('crm_id')->nullable();
            $table->string('action')->default('create');
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['entity_type', 'staging_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('entity_mappings');
    }
};
