<?php

namespace App\Models;

use App\Jobs\ImportTmdbTitle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmdbImport extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = ['tmdb_id', 'type', 'title_id', 'status', 'publish', 'error', 'finished_at'];

    protected function casts(): array
    {
        return ['publish' => 'boolean', 'finished_at' => 'datetime'];
    }

    /**
     * An old unfinished row means its job was lost, so it may be queued again.
     */
    public function isInProgress(): bool
    {
        return $this->exists
            && in_array($this->status, [self::QUEUED, self::RUNNING], true)
            && $this->updated_at->gt(now()->subHours(ImportTmdbTitle::RETRY_HOURS));
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(Title::class);
    }
}
