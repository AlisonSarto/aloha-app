<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotconversaWebhookSetting extends Model
{
    protected $fillable = ['key', 'url'];

    public static function url(string $key): ?string
    {
        return static::query()->where('key', $key)->value('url')
            ?: config('services.botconversa.webhooks.' . $key);
    }
}
