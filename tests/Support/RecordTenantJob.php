<?php

namespace Tests\Support;

use App\Models\Contact;
use App\Support\LocalTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A job of the suite only: it writes one contact named after the marker in whatever database it runs on and
 * records what it saw there (company, database, display timezone, files root, cache), so a test can tell in
 * which company the worker ran it and whether anything of the job before it was left behind.
 *
 * The worker of the tests runs in the test process, so what was seen is read from `$seen`.
 */
class RecordTenantJob implements ShouldQueue
{
    use Queueable;

    public const string CACHE_KEY = 'queue-isolation-probe';

    /**
     * One entry per job run, in the order the worker ran them.
     *
     * @var list<array{marker: string, tenant: string|null, database: string, timezone: string, files_root: string, cached: string|null}>
     */
    public static array $seen = [];

    public function __construct(public string $marker) {}

    public function handle(): void
    {
        Contact::factory()->create(['name' => $this->marker]);

        $tenant = tenant()?->getTenantKey();
        $cached = Cache::get(self::CACHE_KEY);

        self::$seen[] = [
            'marker' => $this->marker,
            'tenant' => is_string($tenant) ? $tenant : null,
            'database' => (string) DB::scalar('select current_database()'),
            'timezone' => LocalTime::timezone(),
            'files_root' => (string) config('filesystems.disks.s3.root'),
            'cached' => is_string($cached) ? $cached : null,
        ];

        Cache::put(self::CACHE_KEY, $this->marker, 60);
    }
}
