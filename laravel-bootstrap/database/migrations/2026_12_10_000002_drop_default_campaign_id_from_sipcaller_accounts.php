<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoría U2: la columna siempre valía null; nada la usaba.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sipcaller_accounts', 'default_campaign_id')) {
            Schema::table('sipcaller_accounts', function (Blueprint $table): void {
                $table->dropColumn('default_campaign_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sipcaller_accounts', 'default_campaign_id')) {
            Schema::table('sipcaller_accounts', function (Blueprint $table): void {
                $table->string('default_campaign_id')->nullable();
            });
        }
    }
};
