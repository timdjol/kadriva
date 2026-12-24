<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $frameHosts = collect(config('video.embed_hosts'))
            ->map(fn (string $host) => 'https://'.$host)
            ->prepend(config('video.trailer_host'))
            ->implode(' ');

        $vite = $this->viteOrigins();
        // Filament (Alpine/Livewire) evaluates expressions at runtime; the public site must not allow this.
        $eval = $request->is('admin', 'admin/*') ? " 'unsafe-eval'" : '';

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if (config('cinema.private')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        // hls.js feeds the video through a blob: address and unpacks segments in a blob: worker.
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' 'unsafe-inline'{$eval}{$vite}; style-src 'self' 'unsafe-inline'{$vite}; "
            ."img-src 'self' data: https://image.tmdb.org; media-src 'self' https: blob:; worker-src 'self' blob:; "
            ."connect-src 'self' https:{$vite}; frame-src 'self' {$frameHosts}; object-src 'none'; base-uri 'self'; frame-ancestors 'self'",
        );

        return $response;
    }

    private function viteOrigins(): string
    {
        if (! app()->environment('local')) {
            return '';
        }

        $origins = [
            'http://127.0.0.1:5173',
            'http://localhost:5173',
            'ws://127.0.0.1:5173',
            'ws://localhost:5173',
        ];

        $hot = public_path('hot');
        if (is_file($hot)) {
            $url = rtrim((string) file_get_contents($hot));
            if ($url !== '') {
                $origins[] = $url;
                $origins[] = preg_replace('/^http:/', 'ws:', $url) ?: $url;
                $origins[] = preg_replace('/^https:/', 'wss:', $url) ?: $url;
            }
        }

        return ' '.implode(' ', array_unique($origins));
    }
}
