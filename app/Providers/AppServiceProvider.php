<?php

namespace App\Providers;

use App\Database\UnicodeSQLiteConnector;
use App\Domain\Video\CompositeVideoProvider;
use App\Domain\Video\ExternalLinkProvider;
use App\Domain\Video\MockVideoProvider;
use App\Domain\Video\TrailerFallbackProvider;
use App\Domain\Video\VideoProviderInterface;
use App\Models\AuditLog;
use App\Models\Collection;
use App\Models\Genre;
use App\Models\Title;
use App\Models\User;
use App\Models\WatchProgress;
use App\Services\HomePage;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('db.connector.sqlite', UnicodeSQLiteConnector::class);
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

        // Signed without the host, so the link works whichever address of the site is opened.
        VerifyEmail::createUrlUsing(fn (User $user) => url(URL::temporarySignedRoute('verification.verify', now()->addDay(), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ], absolute: false)));

        RateLimiter::for('verification', fn (Request $request) => [
            Limit::perMinute(1)->by('minute:'.$request->user()->id),
            Limit::perHour(5)->by('hour:'.$request->user()->id),
        ]);
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('tmdb', fn () => Limit::perMinute(60));
        RateLimiter::for('source-check', fn () => Limit::perMinute(60));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        foreach ([Title::class, Genre::class, Collection::class] as $model) {
            $model::saved(HomePage::forget(...));
            $model::deleted(HomePage::forget(...));
        }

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
                $old = array_diff_key($model->getRawOriginal(), $hidden);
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
}
