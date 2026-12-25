<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

class Title extends Model
{
    protected $fillable = [
        'tmdb_id', 'type', 'slug', 'name', 'original_name', 'description',
        'release_year', 'release_date', 'rating', 'popularity', 'runtime_minutes',
        'poster_url', 'backdrop_url', 'country_code', 'age_rating', 'status', 'source_updated_at',
        'imported_at', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'release_date' => 'date',
            'source_updated_at' => 'datetime',
            'imported_at' => 'datetime',
            'rating' => 'decimal:1',
            'is_published' => 'boolean',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Validation rules for the catalog filters, shared by the API and the server-rendered page.
     */
    public static function catalogRules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'type' => ['sometimes', Rule::in(['movie', 'series'])],
            'genre' => ['sometimes', 'integer', 'exists:genres,id'],
            'year' => ['sometimes', 'integer', 'min:1888', 'max:2100'],
            'rating' => ['sometimes', 'numeric', 'between:0,10'],
            'sort' => ['sometimes', Rule::in(['popular', 'rating', 'release_date'])],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  validated with catalogRules()
     */
    public function scopeCatalog(Builder $query, array $filters): Builder
    {
        $sort = ['popular' => 'popularity', 'rating' => 'rating', 'release_date' => 'release_date'];

        return $query
            ->when($filters['type'] ?? null, fn ($q, $value) => $q->where('type', $value))
            ->when($filters['genre'] ?? null, fn ($q, $value) => $q->whereHas('genres', fn ($genres) => $genres->whereKey($value)))
            ->when($filters['year'] ?? null, fn ($q, $value) => $q->where('release_year', $value))
            ->when(isset($filters['rating']), fn ($q) => $q->where('rating', '>=', $filters['rating']))
            ->orderByDesc($sort[$filters['sort'] ?? 'popular'])
            // Equal values need a fixed order, otherwise titles repeat or vanish between pages.
            ->orderByDesc('id');
    }

    /**
     * Fields shown in lists.
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'slug' => $this->slug,
            'name' => $this->name,
            'original_name' => $this->original_name,
            'release_year' => $this->release_year,
            'rating' => (float) $this->rating,
            'poster_url' => $this->poster_url,
            'backdrop_url' => $this->backdrop_url,
            'country_code' => $this->country_code,
            'age_rating' => $this->age_rating,
            'rating_source' => 'TMDB',
            'genres' => $this->genres->map->only(['id', 'name', 'slug']),
        ];
    }

    /**
     * Address of the title on the site.
     */
    public function path(): string
    {
        return ($this->type === 'series' ? '/series/' : '/movies/').$this->slug.'-'.$this->id;
    }

    public function credits(): HasMany
    {
        return $this->hasMany(TitleCredit::class)->orderBy('position');
    }

    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class);
    }

    public function seasons(): HasMany
    {
        return $this->hasMany(Season::class)->orderBy('number');
    }

    public function videoSources(): HasMany
    {
        return $this->hasMany(VideoSource::class);
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class, 'collection_items')
            ->withPivot('position')->withTimestamps();
    }
}
