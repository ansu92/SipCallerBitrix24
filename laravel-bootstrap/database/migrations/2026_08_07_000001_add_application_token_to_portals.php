<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portals', function (Blueprint $table): void {
            if (! Schema::hasColumn('portals', 'application_token')) {
                $table->string('application_token')->nullable()->after('server_endpoint');
            }
        });
    }

    public function down(): void
    {
        Schema::table('portals', function (Blueprint $table): void {
            if (Schema::hasColumn('portals', 'application_token')) {
                $table->dropColumn('application_token');
            }
        });
    }
};
