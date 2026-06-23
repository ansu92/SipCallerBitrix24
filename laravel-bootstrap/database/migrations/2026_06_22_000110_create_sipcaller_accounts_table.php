<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sipcaller_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portal_id')->constrained()->cascadeOnDelete();
            $table->string('account_id');
            $table->text('api_key_token');
            $table->string('default_campaign_id')->nullable();
            $table->string('webhook_secret')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['portal_id', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sipcaller_accounts');
    }
};
