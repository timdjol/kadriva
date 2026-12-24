<?php

namespace App\Domain\Video;

use App\Models\VideoSource;
use Closure;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Checks that a source URL answers. Sends one plain request and never works around a refusal.
 *
 * URLs come from editors, so every hop must be HTTPS on a public address: otherwise the check
 * could be used to probe the internal network.
 */
class SourceChecker
{
    private const MAX_REDIRECTS = 5;

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  host to IPv4 addresses
     */
    public function __construct(private readonly ?Closure $resolver = null) {}

    public function check(VideoSource $source): SourceStatus
    {
        [$status, $message] = match (true) {
            $source->mode !== VideoMode::File => $this->probe($this->probeUrl($source->url)),
            app(LocalVideos::class)->path($source->url) !== null => [SourceStatus::Ok, 'Файл на месте'],
            default => [SourceStatus::Broken, 'Файла нет в папке'],
        };

        // Quietly: a check is not an edit, so it must not be validated or audited as one.
        $source->forceFill([
            'check_status' => $status,
            'check_message' => $message,
            'last_checked_at' => now(),
        ])->saveQuietly();

        return $status;
    }

    /**
     * YouTube answers 200 even for removed videos; its public oEmbed endpoint tells the truth.
     */
    private function probeUrl(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'], true)
            ? 'https://www.youtube.com/oembed?'.http_build_query(['format' => 'json', 'url' => $url])
            : $url;
    }

    /**
     * @return array{SourceStatus, string}
     */
    private function probe(string $url): array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $parts = parse_url($url);
            $host = $parts['host'] ?? '';
            if (($parts['scheme'] ?? '') !== 'https' || $host === '' || ($parts['port'] ?? 443) !== 443) {
                return [SourceStatus::Broken, 'Адрес не является обычной HTTPS-ссылкой'];
            }

            $addresses = $this->resolver ? ($this->resolver)($host) : (gethostbynamel($host) ?: []);
            if ($addresses === []) {
                return [SourceStatus::Error, 'Домен не найден'];
            }
            foreach ($addresses as $address) {
                if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return [SourceStatus::Broken, 'Домен указывает на внутренний адрес'];
                }
            }

            try {
                $response = $this->request('HEAD', $url, $host, $addresses[0]);
                if (in_array($response->status(), [405, 501], true)) {
                    $response = $this->request('GET', $url, $host, $addresses[0]);
                }
            } catch (ConnectionException) {
                return [SourceStatus::Error, 'Сервер не ответил'];
            }

            if (! $response->redirect() || blank($response->header('Location'))) {
                return [SourceStatus::fromHttp($response->status()), 'HTTP '.$response->status()];
            }
            $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));
        }

        return [SourceStatus::Broken, 'Слишком много перенаправлений'];
    }

    private function request(string $method, string $url, string $host, string $address): Response
    {
        return Http::timeout(10)
            ->withHeaders(['Range' => 'bytes=0-0'])
            ->withOptions([
                'allow_redirects' => false,
                // Connect to the address that was just verified, whatever DNS answers next.
                'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$address}"]],
            ])
            ->send($method, $url);
    }
}
