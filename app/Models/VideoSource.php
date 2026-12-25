<?php

namespace App\Models;

use App\Domain\Video\LocalVideos;
use App\Domain\Video\SourceStatus;
use App\Domain\Video\VideoMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class VideoSource extends Model
{
    protected $fillable = [
        'title_id', 'episode_id', 'provider_id', 'mode', 'url', 'legal_basis',
        'countries', 'audio_languages', 'subtitle_languages', 'last_checked_at',
        'priority', 'is_active', 'legal_confirmed_by', 'legal_confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'mode' => VideoMode::class,
            'countries' => 'array',
            'audio_languages' => 'array',
            'subtitle_languages' => 'array',
            'last_checked_at' => 'datetime',
            'is_active' => 'boolean',
            'check_status' => SourceStatus::class,
            'legal_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (VideoSource $source): void {
            $mode = $source->mode instanceof VideoMode ? $source->mode : VideoMode::from($source->mode);
            if ($mode === VideoMode::File) {
                // A file may disappear later; that must not block editing the other fields.
                if ((! $source->exists || $source->isDirty(['url', 'mode'])) && app(LocalVideos::class)->path((string) $source->url) === null) {
                    throw ValidationException::withMessages(['url' => 'Такого видеофайла нет в папке.']);
                }
            } elseif (! filter_var($source->url, FILTER_VALIDATE_URL)
                || ! in_array(parse_url($source->url, PHP_URL_SCHEME), ['https'], true)) {
                throw ValidationException::withMessages(['url' => 'Источник должен использовать корректный HTTPS URL.']);
            }

            $actor = auth()->user();
            if ($mode->adminOnly() && $actor && $actor->role !== 'admin') {
                throw ValidationException::withMessages(['mode' => 'FILE, DIRECT и EMBED может сохранять только администратор.']);
            }

            if ($mode->requiresPermission()
                && blank($source->legal_basis)) {
                throw ValidationException::withMessages(['legal_basis' => 'Для DIRECT и EMBED требуется правовое основание.']);
            }

            if ($mode === VideoMode::Embed
                && ! in_array(parse_url($source->url, PHP_URL_HOST), config('video.embed_hosts'), true)) {
                throw ValidationException::withMessages(['url' => 'Домен EMBED отсутствует в VIDEO_EMBED_HOSTS.']);
            }

            if ($source->exists && $source->isDirty('url')) {
                $source->forceFill(['check_status' => null, 'check_message' => null, 'last_checked_at' => null]);
            }
        });
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(Title::class);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }

    public function legalConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'legal_confirmed_by');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
