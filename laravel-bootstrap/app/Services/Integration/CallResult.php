<?php

declare(strict_types=1);

namespace App\Services\Integration;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Resultado de una llamada leído del webhook "CallEnded" de SipCaller (data.callDetails).
 *
 * SipCaller no documenta los valores posibles, así que se guardan tal cual llegan
 * (p. ej. ringResult "Answered") y los bloques libres (resultados de interacción,
 * transcripción) se convierten a texto legible sea cual sea su forma.
 */
final readonly class CallResult
{
    private const MAX_TEXT = 5000;

    public function __construct(
        public ?string $ringResult,
        public ?string $endType,
        public ?string $answerType,
        public bool $answered,
        public ?Carbon $startedAt,
        public ?Carbon $answeredAt,
        public ?Carbon $endedAt,
        public ?int $durationSeconds,
        public ?int $attempt,
        public ?string $calledNumber,
        public ?string $sipResponse,
        public ?bool $voicemailLeft,
        public ?string $campaignName,
        public ?string $interactionResults,
        public ?string $transcription,
    ) {}

    /** Null si el webhook no trae data.callDetails (formato antiguo u otro tipo de evento). */
    public static function fromPayload(array $payload): ?self
    {
        $details = Arr::get($payload, 'data.callDetails');
        if (! is_array($details)) {
            return null;
        }

        $answeredAt = self::date($details['answeredAt'] ?? null);
        $endedAt = self::date($details['endedAt'] ?? null);
        $sip = $details['sipResponse'] ?? null;
        $sipText = is_array($sip)
            ? trim(self::scalar($sip['code'] ?? null).' '.self::scalar($sip['descrip'] ?? $sip['description'] ?? null))
            : self::scalar($sip);

        return new self(
            ringResult: self::scalar($details['ringResult'] ?? $details['outcome'] ?? null),
            endType: self::scalar($details['endType'] ?? null),
            answerType: self::scalar($details['answerType'] ?? null),
            answered: $answeredAt !== null,
            startedAt: self::date($details['startedAt'] ?? null),
            answeredAt: $answeredAt,
            endedAt: $endedAt,
            durationSeconds: $answeredAt !== null && $endedAt !== null && $endedAt->gte($answeredAt)
                ? (int) $answeredAt->diffInSeconds($endedAt)
                : null,
            attempt: is_numeric($details['attempt'] ?? null) ? (int) $details['attempt'] : null,
            calledNumber: self::scalar($details['calledNumber'] ?? $details['number'] ?? null),
            sipResponse: $sipText !== '' ? $sipText : null,
            voicemailLeft: is_bool($details['voicemailLeft'] ?? null) ? $details['voicemailLeft'] : null,
            campaignName: self::scalar(Arr::get($payload, 'data.campaign.name')),
            interactionResults: self::text($details['interactionResults'] ?? null),
            transcription: self::text($details['transcription'] ?? null),
        );
    }

    /** Hora de la llamada para el CRM: fin, si no inicio. */
    public function callDate(): ?Carbon
    {
        return $this->endedAt ?? $this->startedAt;
    }

    private static function scalar(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Texto legible a partir de un valor de forma desconocida:
     * lista de frases (speaker/text), pares clave-valor o, en último caso, JSON.
     */
    private static function text(mixed $value): ?string
    {
        if ($value === null || $value === [] || $value === '') {
            return null;
        }

        if (is_scalar($value)) {
            $text = (string) self::scalar($value);
        } elseif (is_array($value) && array_is_list($value)) {
            $text = implode("\n", array_filter(array_map(static function (mixed $item): string {
                if (! is_array($item)) {
                    return (string) self::scalar($item);
                }
                $line = self::scalar($item['text'] ?? $item['content'] ?? $item['message'] ?? $item['value'] ?? null);
                if ($line === null) {
                    return (string) json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $who = self::scalar($item['speaker'] ?? $item['role'] ?? $item['name'] ?? $item['question'] ?? null);

                return $who !== null ? $who.': '.$line : $line;
            }, $value)));
        } elseif (is_array($value)) {
            $lines = [];
            foreach ($value as $key => $item) {
                $lines[] = $key.': '.(self::scalar($item) ?? json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            $text = implode("\n", $lines);
        } else {
            return null;
        }

        $text = trim($text);

        return $text !== '' ? Str::limit($text, self::MAX_TEXT) : null;
    }
}
