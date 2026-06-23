<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sipcaller_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 50);
            $table->string('external_event_id')->nullable();
            $table->string('signature')->nullable();
            $table->string('status', 50)->default('received');
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['source', 'external_event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_receipts');
    }
};
