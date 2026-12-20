<?php

use App\Models\Message;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('outside of a company every object on the media disk lives under the folder named after the product', function () {
    tenancy()->end();

    $root = Str::slug((string) config('app.name'));
    $disk = Storage::build([...config('filesystems.disks.'.Message::MEDIA_DISK), 'region' => 'us-east-1', 'bucket' => 'exemplo']);

    expect($root)->not->toBe('')
        ->and(config('filesystems.disks.s3.root'))->toBe($root)
        ->and($disk->path('whatsapp/7/arquivo.ogg'))->toBe($root.'/whatsapp/7/arquivo.ogg');
});

test('inside a company the root of the media disk starts with the folder named after the product', function () {
    $root = Str::slug((string) config('app.name'));
    $company = (string) tenant()?->getTenantKey();
    $disk = Storage::build([...config('filesystems.disks.'.Message::MEDIA_DISK), 'region' => 'us-east-1', 'bucket' => 'exemplo']);

    expect($company)->not->toBe('')
        ->and(config('filesystems.disks.s3.root'))->toBe($root.'/'.config('tenancy.filesystem.suffix_base').$company)
        ->and(config('filesystems.disks.s3.root'))->toStartWith($root.'/')
        ->and($disk->path('whatsapp/7/arquivo.ogg'))->toBe($root.'/'.config('tenancy.filesystem.suffix_base').$company.'/whatsapp/7/arquivo.ogg');
});

test('the root of the s3 disk is the slug of app.name', function () {
    config(['app.name' => 'Produto de Teste']);

    $disks = (require config_path('filesystems.php'))['disks'];
    $disk = Storage::build([...$disks['s3'], 'region' => 'us-east-1', 'bucket' => 'exemplo']);

    expect($disks['s3']['root'])->toBe('produto-de-teste')
        ->and($disk->path('quick-messages/foto.jpg'))->toBe('produto-de-teste/quick-messages/foto.jpg');
});

test('the product is called Lara.IA when APP_NAME is not set', function () {
    $saved = [$_ENV['APP_NAME'] ?? null, $_SERVER['APP_NAME'] ?? null, getenv('APP_NAME')];
    unset($_ENV['APP_NAME'], $_SERVER['APP_NAME']);
    putenv('APP_NAME');

    try {
        $name = (require config_path('app.php'))['name'];

        config(['app.name' => $name]);
        $root = (require config_path('filesystems.php'))['disks']['s3']['root'];
    } finally {
        if ($saved[0] !== null) {
            $_ENV['APP_NAME'] = $saved[0];
        }
        if ($saved[1] !== null) {
            $_SERVER['APP_NAME'] = $saved[1];
        }
        if ($saved[2] !== false) {
            putenv('APP_NAME='.$saved[2]);
        }
    }

    expect($name)->toBe('Lara.IA')
        ->and($root)->toBe('laraia')
        ->and((string) file_get_contents(base_path('.env.example')))->toContain('APP_NAME="Lara.IA"');
});
