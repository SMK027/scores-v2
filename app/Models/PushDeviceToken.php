<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class PushDeviceToken extends Model
{
    protected $table = 'push_device_tokens';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function upsertForUser(int $userId, string $expoPushToken, string $platform = 'unknown'): void
    {
        $now = now();
        $this->q()->upsert(
            [['user_id' => $userId, 'expo_push_token' => $expoPushToken, 'platform' => $platform, 'created_at' => $now, 'updated_at' => $now]],
            ['expo_push_token'],
            ['user_id', 'platform', 'updated_at'],
        );
    }

    public function deleteForUser(int $userId, string $expoPushToken): bool
    {
        return $this->q()->where(['user_id' => $userId, 'expo_push_token' => $expoPushToken])->delete() > 0;
    }

    public function findTokensByUser(int $userId): array
    {
        return array_values(array_filter(array_map(
            'strval',
            static::column($this->q()->where('user_id', $userId)->orderByDesc('updated_at'), 'expo_push_token')
        )));
    }

    public function isValidExpoPushToken(string $expoPushToken): bool
    {
        return (bool) preg_match('/^(ExponentPushToken|ExpoPushToken)\[[A-Za-z0-9\-]+\]$/', $expoPushToken);
    }
}