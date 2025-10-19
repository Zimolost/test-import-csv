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
        Schema::create('import_leads', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->nullable()->index();
            $table->string('name')->nullable();
            $table->decimal('budget', 16, 2)->nullable();
            $table->string('company_name')->nullable();
            $table->string('contact_names')->nullable();
            $table->string('pipeline_name')->nullable();
            $table->string('status_name')->nullable();
            $table->json('raw')->nullable();
            $table->enum('status', ['pending', 'processing', 'done', 'needs_review'])->default('pending');
            $table->unsignedBigInteger('crm_id')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_leads');
    }
};
