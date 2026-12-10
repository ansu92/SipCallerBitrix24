<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoría S8: los tokens y secretos pasan a guardarse cifrados con APP_KEY (cast "encrypted").
 *
 * - Amplía a TEXT las columnas VARCHAR(255): un valor cifrado ocupa más de 255 caracteres.
 * - Cifra los valores que ya existen en claro. Es idempotente: lo que ya se puede descifrar
 *   con la APP_KEY actual no se vuelve a cifrar.
 *
 * IMPORTANTE: si se pierde o cambia APP_KEY, estos valores ya no se pueden leer y hay que
 * reinstalar la app en cada portal y volver a guardar la cuenta de SipCaller.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'portals' => ['access_token', 'refresh_token', 'application_token'],
        'sipcaller_accounts' => ['api_key_token', 'webhook_secret'],
    ];

    public function up(): void
    {
        Schema::table('portals', function (Blueprint $table): void {
            $table->text('application_token')->nullable()->change();
        });

        Schema::table('sipcaller_accounts', function (Blueprint $table): void {
            $table->text('webhook_secret')->nullable()->change();
        });

        $this->transform(static function (string $value): string {
            try {
                Crypt::decryptString($value);

                return $value;
            } catch (DecryptException) {
                return Crypt::encryptString($value);
            }
        });
    }

    public function down(): void
    {
        $this->transform(static function (string $value): string {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return $value;
            }
        });
    }

    private function transform(callable $fn): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            DB::table($table)->orderBy('id')->each(function (object $row) use ($table, $columns, $fn): void {
                $changes = [];

                foreach ($columns as $column) {
                    $value = $row->{$column} ?? null;

                    if (is_string($value) && $value !== '') {
                        $new = $fn($value);

                        if ($new !== $value) {
                            $changes[$column] = $new;
                        }
                    }
                }

                if ($changes !== []) {
                    DB::table($table)->where('id', $row->id)->update($changes);
                }
            });
        }
    }
};
