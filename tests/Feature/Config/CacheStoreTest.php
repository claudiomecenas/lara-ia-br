<?php

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Finder\Finder;
use Tests\Support\TestCache;

test('the cache store in use is redis, and redis is the default when CACHE_STORE is not set', function () {
    $saved = [$_ENV['CACHE_STORE'] ?? null, $_SERVER['CACHE_STORE'] ?? null, getenv('CACHE_STORE')];
    unset($_ENV['CACHE_STORE'], $_SERVER['CACHE_STORE']);
    putenv('CACHE_STORE');

    try {
        $default = (require config_path('cache.php'))['default'];
    } finally {
        if ($saved[0] !== null) {
            $_ENV['CACHE_STORE'] = $saved[0];
        }
        if ($saved[1] !== null) {
            $_SERVER['CACHE_STORE'] = $saved[1];
        }
        if ($saved[2] !== false) {
            putenv('CACHE_STORE='.$saved[2]);
        }
    }

    expect($default)->toBe('redis')
        ->and(config('cache.default'))->toBe('redis')
        ->and(Cache::store()->getStore())->toBeInstanceOf(RedisStore::class);
});

test('the cache and its locks live in the redis database reserved for the tests', function () {
    $store = Cache::store()->getStore();
    assert($store instanceof RedisStore);

    expect(config('cache.stores.redis.connection'))->toBe('cache')
        ->and(config('cache.stores.redis.lock_connection'))->toBe('cache')
        ->and((int) config('database.redis.cache.database'))->toBe(TestCache::REDIS_DATABASE)
        ->and((int) config('database.redis.default.database'))->not->toBe(TestCache::REDIS_DATABASE)
        ->and($store->connection()->client()->getDbNum())->toBe(TestCache::REDIS_DATABASE)
        ->and($store->lockConnection()->client()->getDbNum())->toBe(TestCache::REDIS_DATABASE)
        ->and(config('cache.prefix'))->toContain('test');
});

test('the test cache empties the redis database of the tests', function () {
    Cache::put('left-by-a-test', 'value', 60);

    TestCache::flush();

    expect(Cache::has('left-by-a-test'))->toBeFalse();
});

test('the test cache refuses to flush when the cache is not in the test database', function () {
    Cache::put('kept', 'value', 60);
    config(['database.redis.cache.database' => '1']);

    expect(fn () => TestCache::flush())->toThrow(RuntimeException::class);

    config(['database.redis.cache.database' => (string) TestCache::REDIS_DATABASE]);
    expect(Cache::get('kept'))->toBe('value');
});

test('the test cache refuses to flush when the cache store is not redis', function () {
    Cache::put('kept', 'value', 60);
    config(['cache.default' => 'array']);

    expect(fn () => TestCache::flush())->toThrow(RuntimeException::class);

    config(['cache.default' => 'redis']);
    expect(Cache::get('kept'))->toBe('value');
});

test('the test cache refuses to flush outside the testing environment', function () {
    Cache::put('kept', 'value', 60);
    app()->detectEnvironment(fn (): string => 'local');

    try {
        expect(fn () => TestCache::flush())->toThrow(RuntimeException::class);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }

    expect(Cache::get('kept'))->toBe('value');
});

test('no test wipes the whole redis server', function () {
    $term = 'flush'.'all';
    $found = [];

    foreach (Finder::create()->files()->in(base_path('tests')) as $file) {
        if (stripos($file->getContents(), $term) !== false) {
            $found[] = $file->getRelativePathname();
        }
    }

    expect($found)->toBe([]);
});
