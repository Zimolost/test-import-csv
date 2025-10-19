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
        Schema::create('import_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->nullable()->index();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('company_name')->nullable();
            $table->string('normalized_phone')->nullable()->index();
            $table->string('normalized_email')->nullable()->index();
            $table->unsignedBigInteger('crm_id')->nullable()->index();
            $table->enum('status', ['pending', 'processing', 'done', 'merged', 'needs_review'])->default('pending');
            $table->unsignedBigInteger('merged_into')->nullable()->index();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_contacts');
    }
};
