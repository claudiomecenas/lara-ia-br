<?php

namespace Tests\Support;

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Redis;
use RuntimeException;

/**
 * Empties the cache between tests. With the cache in Redis the state would leak from one test to the
 * next (rate limiter, alerts sent once per window, permission cache), so every test starts by
 * flushing it. The flush only ever reaches the Redis database reserved for the suite: anything else
 * throws before a single key is removed.
 */
final class TestCache
{
    /**
     * The Redis database that holds the cache and its locks during the suite (`REDIS_CACHE_DB` in
     * `phpunit.xml`). Development and production never use it.
     */
    public const int REDIS_DATABASE = 15;

    /**
     * @throws RuntimeException when the environment or the cache connection is not the one of the suite
     */
    public static function flush(): void
    {
        self::guardedStore()->flush();
    }

    private static function guardedStore(): RedisStore
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('The test cache is only flushed with APP_ENV=testing.');
        }

        $default = config('cache.default');

        if (config("cache.stores.{$default}.driver") !== 'redis') {
            throw new RuntimeException('The test cache is only flushed when the cache store is Redis.');
        }

        $connection = config("cache.stores.{$default}.connection");
        $database = config("database.redis.{$connection}.database");

        if (! is_numeric($database) || (int) $database !== self::REDIS_DATABASE) {
            throw new RuntimeException('The test cache is only flushed in the Redis database reserved for the tests.');
        }

        $store = Cache::store()->getStore();

        if (! $store instanceof RedisStore) {
            throw new RuntimeException('The test cache is only flushed when the cache store is Redis.');
        }

        $client = $store->connection()->client();

        if ($client instanceof Redis && $client->getDbNum() !== self::REDIS_DATABASE) {
            throw new RuntimeException('The cache connection is not on the Redis database reserved for the tests.');
        }

        return $store;
    }
}
