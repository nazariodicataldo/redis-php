<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

test('the test suite points at the app_test database', function () {
    $database_name = DB::connection()->getDatabaseName();
    expect($database_name)->toBe('app_test');
});

test('the test suite stores its cache on redis database 2', function () {
    $database_number = Cache::store()->getStore()->connection()->client()->getDbNum();
    expect($database_number)->toBe(2);
});

it('a temporary record lands only on the app_test database', function () {
    $test_name = 'Test Name';
    $test_email = 'test@example.com';

    User::factory()->create([
        'name' => $test_name,
        'email' => $test_email,
    ]);

    $user = User::where('email', $test_email)->first();
    expect($user)->not->toBeNull();
    expect($user->name)->toBe($test_name);

    expect(DB::connection('pgsql_dev')->table('users')->where('email', $test_email)->exists())->toBeFalse();
});

describe('the test suite', function () {
    $cache_key = 'key';
    $cache_value = 'value';
    $cache_ttl = 60;

    afterEach(function () use ($cache_key) {
        Cache::forget($cache_key);
    });

    it('a temporary cache entry lands only on the test redis database, with the test_ prefix', function () use ($cache_key, $cache_value, $cache_ttl) {
        Cache::put($cache_key, $cache_value, $cache_ttl);

        $value = Cache::get($cache_key);
        $prefix = config('database.redis.options.prefix');
        $cache_prefix = env('CACHE_PREFIX');
        $full_value = $prefix.$cache_prefix.$cache_key;
        $redis_result = Redis::connection('cache')->keys($cache_prefix.$cache_key)[0];

        expect($value)->toBe($cache_value);
        expect($redis_result)->toBe($full_value);
        expect(Redis::connection('cache_dev')->keys($cache_prefix.$cache_key))->toBeEmpty();
        expect(Redis::connection('default')->keys($cache_prefix.$cache_key))->toBeEmpty();
    });
});
