<?php

namespace App\Providers;

use App\Domain\Video\CompositeVideoProvider;
use App\Domain\Video\ExternalLinkProvider;
use App\Domain\Video\MockVideoProvider;
use App\Domain\Video\TrailerFallbackProvider;
use App\Domain\Video\VideoProviderInterface;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WatchProgress;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Registered here, not in boot(): other providers may open the connection while booting.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            if ($event->connection->getDriverName() === 'sqlite') {
                $event->connection->getPdo()->sqliteCreateFunction('like', self::unicodeLike(...), 2);
            }
        });

        $this->app->bind(VideoProviderInterface::class, fn () => new CompositeVideoProvider([
            $this->app->make(MockVideoProvider::class),
            $this->app->make(ExternalLinkProvider::class),
            $this->app->make(TrailerFallbackProvider::class),
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn (User $user, string $token) => url('/reset-password/'.$token.'?email='.urlencode($user->email)));

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('tmdb', fn () => Limit::perMinute(60));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        foreach (['created', 'updated', 'deleted'] as $action) {
            Event::listen("eloquent.{$action}: *", function (string $event, array $models) use ($action): void {
                $model = $models[0] ?? null;
                $user = auth()->user();
                if (! $model instanceof Model || $model instanceof AuditLog || $model instanceof WatchProgress || ! $user) {
                    return;
                }

                // Login and logout only rotate remember_token: nothing to audit.
                $changed = array_diff(array_keys($model->getChanges()), ['remember_token', $model->getUpdatedAtColumn()]);
                if ($action === 'updated' && $changed === []) {
                    return;
                }

                // Hidden attributes (password hashes, tokens) must never reach the log, only the fact of a change.
                $hidden = array_flip($model->getHidden());
                $old = array_diff_key($model->getOriginal(), $hidden);
                $new = array_diff_key($model->getAttributes(), $hidden)
                    + array_fill_keys(array_intersect($changed, $model->getHidden()), '[изменено]');

                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => $action,
                    'auditable_type' => $model->getMorphClass(),
                    'auditable_id' => $model->getKey(),
                    'old_values' => $action === 'updated' ? $old : null,
                    'new_values' => $action === 'deleted' ? null : $new,
                    'ip_address' => request()->ip(),
                ]);
            });
        }
    }

    /**
     * SQLite's LIKE ignores case for ASCII only; match MySQL so Cyrillic search behaves the same.
     */
    private static function unicodeLike(?string $pattern, ?string $value): ?int
    {
        if ($pattern === null || $value === null) {
            return null;
        }

        $regex = preg_replace_callback('/\\\\(.)|(.)/us', fn (array $match) => match (true) {
            $match[1] !== '' => preg_quote($match[1], '/'),
            $match[2] === '%' => '.*',
            $match[2] === '_' => '.',
            default => preg_quote($match[2], '/'),
        }, $pattern);

        return preg_match('/\A'.$regex.'\z/isu', $value) === 1 ? 1 : 0;
    }
}
