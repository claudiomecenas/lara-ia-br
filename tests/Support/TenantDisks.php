<?php

namespace Tests\Support;

use DateTimeInterface;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;

/**
 * Fake disks that follow the company, for tests that go from one company to another.
 *
 * `Storage::fake()` puts one folder in place of the disk and ignores its root; besides, the package forgets the
 * disk every time a company starts or ends, so the fake would be gone at the first change of company and the
 * next call would reach the real driver. Here the fake is a local folder of the testing storage, and each time
 * a company starts or ends the disk is put back with the root the configuration has at that moment: what one
 * company writes sits where the real disk would put it, relative to the others. Nothing leaves the machine.
 *
 * A temporary URL is `/assinado/` followed by the root and the path, so a test can tell whose file it points to.
 */
class TenantDisks
{
    public static function fake(string ...$disks): void
    {
        foreach ($disks as $disk) {
            (new Filesystem)->cleanDirectory(self::folder($disk));
        }

        $install = function () use ($disks): void {
            foreach ($disks as $disk) {
                self::install($disk);
            }
        };

        // Registered after the listeners of the package: the root of the configuration is already the new one.
        Event::listen(TenancyInitialized::class, $install);
        Event::listen(TenancyEnded::class, $install);

        $install();
    }

    /**
     * The root the configuration gives the disk right now, as a relative path (the local disk has an absolute one).
     */
    public static function root(string $disk): string
    {
        $root = (string) config("filesystems.disks.{$disk}.root");

        if (str_starts_with($root, storage_path())) {
            $root = substr($root, strlen(storage_path()));
        }

        return trim($root, '/');
    }

    /**
     * Every file under the fake folder of the disk, whatever the company, relative to that folder.
     *
     * @return list<string>
     */
    public static function everything(string $disk): array
    {
        return array_values(Storage::build(['driver' => 'local', 'root' => self::folder($disk)])->allFiles());
    }

    private static function install(string $disk): void
    {
        $root = self::root($disk);

        $fake = Storage::build([
            'driver' => 'local',
            'root' => self::folder($disk).'/'.$root,
            'throw' => (bool) config("filesystems.disks.{$disk}.throw", false),
        ]);

        $fake->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $expiration, array $options): string => '/assinado/'.$root.'/'.$path,
        );

        Storage::set($disk, $fake);
    }

    private static function folder(string $disk): string
    {
        return storage_path('framework/testing/disks/por-empresa/'.$disk);
    }
}
