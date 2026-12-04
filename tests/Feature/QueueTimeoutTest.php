<?php

namespace Tests\Feature;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;
use ReflectionClass;
use Tests\TestCase;

class QueueTimeoutTest extends TestCase
{
    public function test_redis_retry_after_exceeds_every_queued_notification_timeout(): void
    {
        $retryAfter = config('queue.connections.redis.retry_after');
        $checked = 0;

        foreach (glob(app_path('Notifications/*.php')) as $path) {
            $class = 'App\\Notifications\\'.Str::before(basename($path), '.php');
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || ! $reflection->implementsInterface(ShouldQueue::class)) {
                continue;
            }

            $timeout = $reflection->getDefaultProperties()['timeout'] ?? null;

            if ($timeout === null) {
                continue;
            }

            $checked++;
            $this->assertLessThan($retryAfter, $timeout, "{$class} timeout must be shorter than Redis retry_after.");
        }

        $this->assertGreaterThan(0, $checked);
    }
}
