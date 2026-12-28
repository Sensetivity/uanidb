<?php

namespace App\Domain\AnimeImport\Jobs\Middleware;

use Closure;
use Illuminate\Support\Facades\Redis;

class JikanRateLimitMiddleware
{
    /**
     * Process the queued job.
     *
     * @param  \Closure(object): void  $next
     */
    public function handle(object $job, Closure $next): void
    {
        Redis::throttle('jikan-api')
            ->block(0)->allow(3)->every(1)
            ->then(function () use ($job, $next): void {
                $next($job);
            }, function () use ($job): void {
                $job->release(2); // @phpstan-ignore method.notFound
            });
    }
}
