<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'action', 'auditable_type', 'auditable_id',
        'old_values', 'new_values', 'ip_address',
    ];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    /**
     * Printable values; for an update only the fields that differ.
     *
     * @return array{old: array<string, string>, new: array<string, string>}
     */
    public function changes(): array
    {
        $print = fn (?array $values): array => array_map(
            fn (mixed $value): string => match (true) {
                is_string($value) => $value,
                is_bool($value) => $value ? '1' : '0',
                $value === null => '',
                default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            },
            $values ?? [],
        );
        $old = $print($this->old_values);
        $new = $print($this->new_values);

        return $this->action === 'updated'
            ? ['old' => array_diff_assoc($old, $new), 'new' => array_diff_assoc($new, $old)]
            : ['old' => $old, 'new' => $new];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
