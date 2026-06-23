<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portals', function (Blueprint $table): void {
            $table->id();
            $table->string('member_id')->unique();
            $table->string('portal_domain')->unique();
            $table->unsignedBigInteger('bitrix_user_id')->nullable();
            $table->string('language_code', 10)->default('en');
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->string('client_endpoint')->nullable();
            $table->string('server_endpoint')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamp('uninstalled_at')->nullable();
            $table->string('app_status', 50)->default('T');
            $table->json('installation_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portals');
    }
};
