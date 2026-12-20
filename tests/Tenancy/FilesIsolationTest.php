<?php

use App\Enums\UserRole;
use App\Http\Middleware\EnsureTenant;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InitialContent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Tests\Support\TenantDisks;

/**
 * The folder every file of the product lives under, as config/filesystems.php derives it from the product name.
 */
function productRoot(): string
{
    return Str::slug((string) config('app.name')) ?: 'app';
}

/**
 * The root the media disk must have inside the given company: the product root, then the suffix and the id.
 */
function companyRoot(Tenant $tenant): string
{
    return productRoot().'/'.config('tenancy.filesystem.suffix_base').$tenant->getTenantKey();
}

/**
 * Creates a Super Admin in each of the two companies before any page is opened, and returns the ids.
 *
 * @return array<string, int>
 */
function filePeople(Tenant ...$tenants): array
{
    $ids = [];

    foreach ($tenants as $tenant) {
        $ids[(string) $tenant->getTenantKey()] = inTenant($tenant, function (): int {
            app(InitialContent::class)->installPermissionsAndRoles();

            $user = User::factory()->create();
            $user->assignRole(UserRole::SuperAdmin->value);

            return $user->id;
        });
    }

    return $ids;
}

/**
 * Starts the company and signs its Super Admin in, with a session of its own, as the browser of that company.
 *
 * @param  array<string, int>  $people
 */
function browseFilesAt(Tenant $tenant, array $people): void
{
    auth()->forgetGuards();
    session()->flush();
    tenancy()->initialize($tenant);

    test()->actingAs(User::query()->findOrFail($people[(string) $tenant->getTenantKey()]));
}

/**
 * The same file reached from the root of one company by climbing out of it and by naming the root of the other.
 *
 * @return array<string, string>
 */
function forgedPathsTo(Tenant $from, Tenant $to, string $path): array
{
    $climb = str_repeat('../', count(explode('/', companyRoot($from))));
    $folder = explode('/', $path)[0];

    return [
        'climbing to the sibling company' => '../'.$to->getTenantKey().'/'.$path,
        'climbing to the product root' => $climb.companyRoot($to).'/'.$path,
        'climbing from inside the allowed folder' => $folder.'/../../'.$to->getTenantKey().'/'.$path,
        'climbing with backslashes' => $folder.'\\..\\..\\'.$to->getTenantKey().'\\'.str_replace('/', '\\', $path),
        'with the root of the other company' => companyRoot($to).'/'.$path,
        'with the root of the other company from the top' => '/'.companyRoot($to).'/'.$path,
    ];
}

/*
|--------------------------------------------------------------------------
| A root per company, below the product root (RF-28)
|--------------------------------------------------------------------------
*/

test('the files follow the company on the s3 and local disks, and nothing else of the application moves', function () {
    expect(config('tenancy.bootstrappers'))->toContain(FilesystemTenancyBootstrapper::class)
        ->and(config('tenancy.filesystem.disks'))->toBe(['s3', 'local'])
        ->and(config('tenancy.filesystem.root_override'))->toBe([])
        ->and(config('tenancy.filesystem.suffix_storage_path'))->toBeFalse()
        ->and(config('tenancy.filesystem.asset_helper_tenancy'))->toBeFalse()
        ->and((string) config('tenancy.filesystem.suffix_base'))->not->toBe('');
});

test('the root of the s3 disk is one per company, below the product root, and the product root outside of them', function () {
    $outside = config('filesystems.disks.s3.root');

    $inA = inTenant($this->a, fn () => config('filesystems.disks.s3.root'));
    $inB = inTenant($this->b, fn () => config('filesystems.disks.s3.root'));

    expect($outside)->toBe(productRoot())
        ->and($inA)->toBe(companyRoot($this->a))
        ->and($inB)->toBe(companyRoot($this->b))
        ->and($inA)->not->toBe($inB)
        ->and($inA)->toStartWith(productRoot().'/')
        ->and($inB)->toStartWith(productRoot().'/')
        ->and(config('filesystems.disks.s3.root'))->toBe(productRoot());
});

test('the root goes back to the product one after going from one company straight to the other', function () {
    tenancy()->initialize($this->a);
    tenancy()->initialize($this->b);

    expect(config('filesystems.disks.s3.root'))->toBe(companyRoot($this->b));

    tenancy()->end();

    expect(config('filesystems.disks.s3.root'))->toBe(productRoot())
        ->and(config('filesystems.disks.local.root'))->toBe(storage_path('app/private'));
});

test('the disk the application asks for is built again with the root of each company', function () {
    config([
        'filesystems.disks.s3.key' => 'chave-inventada',
        'filesystems.disks.s3.secret' => 'segredo-inventado',
        'filesystems.disks.s3.region' => 'us-east-1',
        'filesystems.disks.s3.bucket' => 'exemplo',
    ]);

    $path = 'whatsapp/7/arquivo.ogg';
    $read = fn (): string => Storage::disk(Message::MEDIA_DISK)->path($path);

    expect($read())->toBe(productRoot().'/'.$path)
        ->and(inTenant($this->a, $read))->toBe(companyRoot($this->a).'/'.$path)
        ->and(inTenant($this->b, $read))->toBe(companyRoot($this->b).'/'.$path)
        ->and($read())->toBe(productRoot().'/'.$path);
});

test('the local disk gets the same suffix below its own root and storage_path stays the one of the application', function () {
    $storage = storage_path();
    $asset = asset('favicon.svg');
    $suffix = config('tenancy.filesystem.suffix_base');

    [$localInA, $storageInA, $assetInA] = inTenant($this->a, fn () => [config('filesystems.disks.local.root'), storage_path(), asset('favicon.svg')]);
    $localInB = inTenant($this->b, fn () => config('filesystems.disks.local.root'));

    expect($localInA)->toBe($storage.'/app/private/'.$suffix.'a')
        ->and($localInB)->toBe($storage.'/app/private/'.$suffix.'b')
        ->and($storageInA)->toBe($storage)
        ->and(parse_url($assetInA, PHP_URL_PATH))->toBe(parse_url($asset, PHP_URL_PATH))
        ->and(config('filesystems.disks.local.root'))->toBe($storage.'/app/private')
        ->and(storage_path())->toBe($storage);
});

test('a file written in one company is not on the disk of the other nor outside of them', function () {
    TenantDisks::fake(Message::MEDIA_DISK);

    $path = 'whatsapp/1/voz.ogg';

    inTenant($this->a, fn () => Storage::disk(Message::MEDIA_DISK)->put($path, 'voz da empresa A'));

    expect(inTenant($this->a, fn () => Storage::disk(Message::MEDIA_DISK)->get($path)))->toBe('voz da empresa A')
        ->and(inTenant($this->b, fn () => Storage::disk(Message::MEDIA_DISK)->exists($path)))->toBeFalse()
        ->and(inTenant($this->b, fn () => Storage::disk(Message::MEDIA_DISK)->allFiles()))->toBe([])
        ->and(Storage::disk(Message::MEDIA_DISK)->exists($path))->toBeFalse()
        ->and(TenantDisks::everything(Message::MEDIA_DISK))->toBe([companyRoot($this->a).'/'.$path]);
});

/*
|--------------------------------------------------------------------------
| Temporary uploads (RF-30)
|--------------------------------------------------------------------------
*/

/**
 * In the suite Livewire keeps temporary uploads on a disk of its own name. Here that disk is given the
 * configuration of the disk used outside of the suite and follows the company like it, on fake folders.
 */
function fakeTemporaryUploadDisk(): string
{
    $real = (string) (config('livewire.temporary_file_upload.disk') ?: config('filesystems.default'));
    $disk = FileUploadConfiguration::disk();

    expect(config('tenancy.filesystem.disks'))->toContain($real);

    config([
        "filesystems.disks.{$disk}" => config("filesystems.disks.{$real}"),
        'tenancy.filesystem.disks' => [...config('tenancy.filesystem.disks'), $disk],
    ]);

    TenantDisks::fake($disk);

    return $disk;
}

/**
 * Sends a file to the upload route of Livewire on the host of the company, with the signed address Livewire gives.
 */
function uploadTemporaryFileAt(Tenant $tenant, string $name): string
{
    $address = inTenant($tenant, fn (): string => (new GenerateSignedUploadUrl)->forLocal());

    $response = test()->post(tenantUrl($tenant, (string) parse_url($address, PHP_URL_PATH)).'?'.parse_url($address, PHP_URL_QUERY), [
        'files' => [UploadedFile::fake()->createWithContent($name, 'conteúdo de '.$name)],
    ])->assertOk();

    return ltrim((string) Str::after((string) $response->json('paths.0'), ':'), '/');
}

test('the upload and preview routes of Livewire only answer inside the company of the host', function (string $routeName) {
    $route = Route::getRoutes()->getByName($routeName);

    expect($route)->not->toBeNull()
        ->and(app('router')->gatherRouteMiddleware($route))->toContain(EnsureTenant::class);
})->with(['livewire.upload-file', 'livewire.preview-file']);

test('a temporary upload on the central domain is refused', function () {
    fakeTemporaryUploadDisk();

    $address = (new GenerateSignedUploadUrl)->forLocal();

    $this->post(centralUrl((string) parse_url($address, PHP_URL_PATH)).'?'.parse_url($address, PHP_URL_QUERY), [
        'files' => [UploadedFile::fake()->createWithContent('nota.txt', 'conteúdo')],
    ])->assertNotFound();

    expect(TenantDisks::everything(FileUploadConfiguration::disk()))->toBe([]);
});

test('a temporary upload made on the host of one company is not in the temporary files of the other', function () {
    $disk = fakeTemporaryUploadDisk();

    $ofA = uploadTemporaryFileAt($this->a, 'nota-da-a.txt');

    $list = fn (): array => array_values(FileUploadConfiguration::storage()->allFiles());
    $file = FileUploadConfiguration::path($ofA, false);

    expect($ofA)->not->toBe('')
        ->and(inTenant($this->a, $list))->toContain($file)
        ->and(inTenant($this->a, fn () => FileUploadConfiguration::storage()->get($file)))->toBe('conteúdo de nota-da-a.txt')
        ->and(inTenant($this->b, $list))->toBe([])
        ->and(inTenant($this->b, fn () => FileUploadConfiguration::storage()->exists($file)))->toBeFalse();

    $ofB = uploadTemporaryFileAt($this->b, 'nota-da-b.txt');

    expect(inTenant($this->b, $list))->toContain(FileUploadConfiguration::path($ofB, false))->not->toContain($file)
        ->and(inTenant($this->a, $list))->toContain($file)->not->toContain(FileUploadConfiguration::path($ofB, false));

    foreach (TenantDisks::everything($disk) as $stored) {
        expect($stored)->toMatch('~/'.preg_quote((string) config('tenancy.filesystem.suffix_base'), '~').'[ab]/~');
    }
});

test('the route of the framework that serves the local disk exists on no host', function () {
    expect(config('filesystems.disks.local.serve'))->toBeFalse();

    $this->get(tenantUrl($this->a, '/storage/pasta/arquivo.txt'))->assertNotFound();
    $this->get(tenantUrl($this->b, '/storage/arquivo.txt'))->assertNotFound();
    $this->get(centralUrl('/storage/pasta/arquivo.txt'))->assertNotFound();
});

test('the preview of a temporary upload of one company is not served on the host of the other', function () {
    fakeTemporaryUploadDisk();

    $ofA = uploadTemporaryFileAt($this->a, 'nota-da-a.txt');

    $address = inTenant($this->a, fn (): string => URL::temporarySignedRoute('livewire.preview-file', now()->addMinutes(30), ['filename' => $ofA], absolute: false));

    $inA = $this->get(tenantUrl($this->a, $address))->assertOk();

    expect($inA->streamedContent())->toBe('conteúdo de nota-da-a.txt');

    $inB = $this->get(tenantUrl($this->b, $address));

    expect($inB->isSuccessful())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| A forged id or path does not reach the file of another company (RF-29, RF-09)
|--------------------------------------------------------------------------
*/

/**
 * Puts in the given company a PDF with its message and an image with its quick message, and returns the ids
 * and the paths, relative to the root of that company.
 *
 * @return array{message: int, quick: int, pdf: string, image: string}
 */
function storeFilesOf(Tenant $tenant): array
{
    return inTenant($tenant, function () use ($tenant): array {
        $pdf = 'whatsapp/1/contrato.pdf';
        $image = QuickMessage::IMAGE_DIRECTORY.'/foto-da-'.$tenant->getTenantKey().'.jpg';

        Storage::disk(Message::MEDIA_DISK)->put($pdf, '%PDF-1.4 da empresa '.$tenant->getTenantKey());
        Storage::disk(Message::MEDIA_DISK)->put($image, 'imagem da empresa '.$tenant->getTenantKey());

        return [
            'message' => Message::factory()->document()->stored($pdf, 'application/pdf')->create()->id,
            'quick' => QuickMessage::factory()->create(['images' => [$image]])->id,
            'pdf' => $pdf,
            'image' => $image,
        ];
    });
}

/**
 * Whether the files of the company are still on its disk, untouched.
 *
 * @param  array{message: int, quick: int, pdf: string, image: string}  $files
 */
function filesAreIntact(Tenant $tenant, array $files): bool
{
    return inTenant($tenant, fn (): bool => Storage::disk(Message::MEDIA_DISK)->get($files['pdf']) === '%PDF-1.4 da empresa '.$tenant->getTenantKey()
        && Storage::disk(Message::MEDIA_DISK)->get($files['image']) === 'imagem da empresa '.$tenant->getTenantKey());
}

test('the three file routes answer 404 in the other company for the id of a file', function () {
    TenantDisks::fake(Message::MEDIA_DISK);
    $people = filePeople($this->a, $this->b);
    $ofA = storeFilesOf($this->a);

    browseFilesAt($this->a, $people);

    $this->get(tenantUrl($this->a, "/media/{$ofA['message']}"))->assertRedirect();
    expect($this->get(tenantUrl($this->a, "/media/{$ofA['message']}/preview"))->assertOk()->streamedContent())->toBe('%PDF-1.4 da empresa a')
        ->and($this->get(tenantUrl($this->a, "/quick-messages/{$ofA['quick']}/images/0"))->assertOk()->streamedContent())->toBe('imagem da empresa a');

    browseFilesAt($this->b, $people);

    $this->get(tenantUrl($this->b, "/media/{$ofA['message']}"))->assertNotFound();
    $this->get(tenantUrl($this->b, "/media/{$ofA['message']}/preview"))->assertNotFound();
    $this->get(tenantUrl($this->b, "/quick-messages/{$ofA['quick']}/images/0"))->assertNotFound();
});

test('the same id and the same path in the other company never serve the file of the first', function () {
    TenantDisks::fake(Message::MEDIA_DISK);
    $people = filePeople($this->a, $this->b);
    $ofA = storeFilesOf($this->a);

    // The other company has records under the same ids, pointing to the same paths, and no file of its own.
    $ofB = inTenant($this->b, fn (): array => [
        'message' => Message::factory()->document()->stored($ofA['pdf'], 'application/pdf')->create()->id,
        'quick' => QuickMessage::factory()->create(['images' => [$ofA['image']]])->id,
    ]);

    expect($ofB['message'])->toBe($ofA['message'])
        ->and($ofB['quick'])->toBe($ofA['quick']);

    browseFilesAt($this->b, $people);

    $this->get(tenantUrl($this->b, "/media/{$ofB['message']}/preview"))->assertNotFound();
    $this->get(tenantUrl($this->b, "/quick-messages/{$ofB['quick']}/images/0"))->assertNotFound();

    // media.show hands out an address: it is the one of this company, never the one of the file of the other.
    $address = (string) $this->get(tenantUrl($this->b, "/media/{$ofB['message']}"))->assertRedirect()->headers->get('Location');

    expect($address)->toEndWith('/assinado/'.companyRoot($this->b).'/'.$ofA['pdf'])
        ->not->toContain(companyRoot($this->a).'/');
});

test('a forged path in the other company answers 404 on the three file routes', function (string $kind) {
    TenantDisks::fake(Message::MEDIA_DISK);
    $people = filePeople($this->a, $this->b);
    $ofA = storeFilesOf($this->a);

    $forgedPdf = forgedPathsTo($this->b, $this->a, $ofA['pdf'])[$kind];
    $forgedImage = forgedPathsTo($this->b, $this->a, $ofA['image'])[$kind];

    $ofB = inTenant($this->b, fn (): array => [
        'message' => Message::factory()->document()->stored($forgedPdf, 'application/pdf')->create()->id,
        'quick' => QuickMessage::factory()->create(['images' => [$forgedImage]])->id,
    ]);

    browseFilesAt($this->b, $people);

    $this->get(tenantUrl($this->b, "/media/{$ofB['message']}"))->assertNotFound();
    $this->get(tenantUrl($this->b, "/media/{$ofB['message']}/preview"))->assertNotFound();
    $this->get(tenantUrl($this->b, "/quick-messages/{$ofB['quick']}/images/0"))->assertNotFound();

    expect(filesAreIntact($this->a, $ofA))->toBeTrue();
})->with([
    'climbing to the sibling company',
    'climbing to the product root',
    'climbing from inside the allowed folder',
    'climbing with backslashes',
    'with the root of the other company',
    'with the root of the other company from the top',
]);

test('the listing of one company does not contain the file of the other', function () {
    TenantDisks::fake(Message::MEDIA_DISK);
    $ofA = storeFilesOf($this->a);

    $inB = inTenant($this->b, fn (): array => [
        Storage::disk(Message::MEDIA_DISK)->allFiles(),
        Storage::disk(Message::MEDIA_DISK)->allDirectories(),
        Storage::disk(Message::MEDIA_DISK)->files('whatsapp/1'),
        Storage::disk(Message::MEDIA_DISK)->files(QuickMessage::IMAGE_DIRECTORY),
    ]);

    expect($inB)->toBe([[], [], [], []])
        ->and(inTenant($this->a, fn (): array => Storage::disk(Message::MEDIA_DISK)->allFiles()))->toEqualCanonicalizing([$ofA['pdf'], $ofA['image']]);
});

test('listing through a forged folder in the other company does not show the file of the first', function (string $kind) {
    TenantDisks::fake(Message::MEDIA_DISK);
    $ofA = storeFilesOf($this->a);

    $folder = forgedPathsTo($this->b, $this->a, 'whatsapp/1')[$kind];

    $listed = inTenant($this->b, function () use ($folder): array {
        try {
            return [...Storage::disk(Message::MEDIA_DISK)->files($folder), ...Storage::disk(Message::MEDIA_DISK)->allFiles($folder)];
        } catch (Throwable) {
            return [];
        }
    });

    expect($listed)->toBe([])
        ->and(filesAreIntact($this->a, $ofA))->toBeTrue();
})->with([
    'climbing to the sibling company',
    'climbing to the product root',
    'climbing from inside the allowed folder',
    'with the root of the other company',
    'with the root of the other company from the top',
]);

test('reading or deleting by a forged path in the other company leaves the file of the first where it is', function (string $kind) {
    TenantDisks::fake(Message::MEDIA_DISK);
    $ofA = storeFilesOf($this->a);

    foreach ([$ofA['pdf'], $ofA['image']] as $path) {
        $forged = forgedPathsTo($this->b, $this->a, $path)[$kind];

        $read = inTenant($this->b, function () use ($forged): ?string {
            try {
                $disk = Storage::disk(Message::MEDIA_DISK);
                $content = $disk->exists($forged) ? $disk->get($forged) : null;

                $disk->delete($forged);
                $disk->deleteDirectory(dirname($forged));

                return $content;
            } catch (Throwable) {
                return null;
            }
        });

        expect($read)->toBeNull();
    }

    expect(filesAreIntact($this->a, $ofA))->toBeTrue()
        ->and(TenantDisks::everything(Message::MEDIA_DISK))->toEqualCanonicalizing([
            companyRoot($this->a).'/'.$ofA['pdf'],
            companyRoot($this->a).'/'.$ofA['image'],
        ]);
})->with([
    'climbing to the sibling company',
    'climbing to the product root',
    'climbing from inside the allowed folder',
    'climbing with backslashes',
    'with the root of the other company',
    'with the root of the other company from the top',
]);

test('a quick message of the other company with forged images deletes nothing of the first when it changes or goes', function () {
    TenantDisks::fake(Message::MEDIA_DISK);
    $ofA = storeFilesOf($this->a);

    $forged = array_values(forgedPathsTo($this->b, $this->a, $ofA['image']));

    inTenant($this->b, function () use ($forged, $ofA): void {
        // The same relative path as the image of the other company: inside this one it is a file of this one.
        $first = QuickMessage::factory()->create(['images' => [...$forged, $ofA['image']]]);
        $first->update(['images' => []]);

        $second = QuickMessage::factory()->create(['images' => [...$forged, $ofA['image']]]);
        $second->delete();
    });

    expect(filesAreIntact($this->a, $ofA))->toBeTrue()
        ->and(TenantDisks::everything(Message::MEDIA_DISK))->toEqualCanonicalizing([
            companyRoot($this->a).'/'.$ofA['pdf'],
            companyRoot($this->a).'/'.$ofA['image'],
        ]);
});

test('no domain and no root folder is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toContain(productRoot().'/')
        ->not->toContain((string) config('tenancy.filesystem.suffix_base'));
});
