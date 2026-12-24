<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Quem pediu para não receber divulgação, pelo e-mail normalizado (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT9). Vale para todo disparo de
 * divulgação; os e-mails da inscrição continuam saindo.
 */
class MarketingOptOut extends Model
{
    protected $fillable = ['email', 'opted_out_at'];

    protected $casts = [
        'opted_out_at' => 'datetime',
    ];

    /**
     * Grava uma vez só: repetir não muda a data.
     */
    public static function record(string $email): void
    {
        $now = now();

        static::query()->insertOrIgnore([
            'email' => Participant::normalizeEmail($email),
            'opted_out_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function contains(string $email): bool
    {
        return static::query()->where('email', Participant::normalizeEmail($email))->exists();
    }

    /**
     * Todos os e-mails, para a seleção de um disparo.
     *
     * @return array<string, true>
     */
    public static function emailSet(): array
    {
        return static::query()->pluck('email')->mapWithKeys(fn (string $email) => [$email => true])->all();
    }
}
