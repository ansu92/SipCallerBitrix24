<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sipcaller_account_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('bitrix_entity_type_id');
            $table->unsignedBigInteger('bitrix_entity_id');
            $table->string('bitrix_document_id')->nullable();
            $table->string('campaign_id');
            $table->string('phone_number');
            $table->string('contact_name')->nullable();
            $table->string('status', 50)->default('pending');
            $table->json('payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'phone_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_dispatches');
    }
};
