<?php

namespace App\Integrations\Jikan;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Jikan\Http\HttpClientWrapper;
use Symfony\Component\BrowserKit\Request;
use Symfony\Component\BrowserKit\Response;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final class JikanGateway extends HttpClientWrapper
{
    public static function forget(string $uri): void
    {
        self::cache()->forget(self::key($uri));
    }

    /** @param Request $request */
    protected function doRequest(object $request): Response
    {
        $key = self::key($request->getUri());
        $cached = self::cache()->get($key);
        if (is_string($cached)) {
            return new Response($cached);
        }

        return self::locks()->lock($key . ':lock', 60)->block(15, function () use ($request, $key): Response {
            $cached = self::cache()->get($key);
            if (is_string($cached)) {
                return new Response($cached);
            }

            $response = $this->download($request);
            if ($response->getStatusCode() === 200 && $response->getContent() !== '') {
                self::cache()->put($key, $response->getContent(), (int) config('services.anime_import.cache_seconds'));
            }

            return $response;
        });
    }

    private static function cache(): Repository
    {
        return Cache::store(config('services.anime_import.cache_store'));
    }

    private function download(Request $request): Response
    {
        $this->waitForSlot();
        try {
            $response = parent::doRequest($request);
            if (!in_array($response->getStatusCode(), [502, 503, 504], true)) {
                return $response;
            }
        } catch (TransportExceptionInterface) {
            // Retry one transient network failure before deferring to the job backoff.
        }

        sleep(1);
        $this->waitForSlot();

        return parent::doRequest($request);
    }

    private static function key(string $uri): string
    {
        return 'jikan:html:' . hash('sha256', $uri);
    }

    private static function locks(): LockProvider
    {
        $store = self::cache()->getStore();
        if (!$store instanceof LockProvider) {
            throw new \LogicException('The anime import cache store must support atomic locks.');
        }

        return $store;
    }

    private function waitForSlot(): void
    {
        $delay = (int) config('services.anime_import.api_delay');
        if ($delay <= 0) {
            return;
        }

        self::locks()->lock('jikan:rate-lock', $delay + 2)->block(10, static function () use ($delay): void {
            $wait = (float) self::cache()->get('jikan:next-request', 0) - microtime(true);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }

            self::cache()->put('jikan:next-request', microtime(true) + $delay, $delay + 1);
        });
    }
}
