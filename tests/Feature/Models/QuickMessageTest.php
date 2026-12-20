<?php

use App\Models\QuickMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('s3'));

it('keeps only active quick messages in the active scope', function () {
    $active = QuickMessage::factory()->create();
    QuickMessage::factory()->inactive()->create();

    expect(QuickMessage::active()->pluck('id')->all())->toBe([$active->id]);
});

it('casts is_active and keeps the creator when set', function () {
    $user = User::factory()->create();
    $message = QuickMessage::factory()->create(['created_by_user_id' => $user->id]);

    expect($message->is_active)->toBeTrue()->and($message->creator?->is($user))->toBeTrue();
});

it('keeps the quick message when its creator is deleted', function () {
    $user = User::factory()->create();
    $message = QuickMessage::factory()->create(['created_by_user_id' => $user->id]);
    $user->delete();

    expect($message->fresh()?->created_by_user_id)->toBeNull();
});

it('stores images as an ordered list and knows when it has them', function () {
    $with = QuickMessage::factory()->withImages(2)->create();
    $without = QuickMessage::factory()->create();
    $empty = QuickMessage::factory()->create(['images' => []]);

    expect($with->images)->toHaveCount(2)
        ->and($with->images[0])->toStartWith('quick-messages/')->toEndWith('.jpg')
        ->and($with->hasImages())->toBeTrue()
        ->and($without->images)->toBeNull()
        ->and($without->hasImages())->toBeFalse()
        ->and($empty->hasImages())->toBeFalse();
});

it('accepts a null body', function () {
    $message = QuickMessage::factory()->create(['body' => null]);

    expect($message->fresh()?->body)->toBeNull();
});

it('deletes from the disk the images taken out on update', function () {
    $message = QuickMessage::factory()->withImages(3)->create();
    [$a, $b, $c] = $message->images;

    $message->update(['images' => [$a, $c]]);

    Storage::disk('s3')->assertMissing($b);
    Storage::disk('s3')->assertExists($a);
    Storage::disk('s3')->assertExists($c);
});

it('keeps every file when the images are only reordered', function () {
    $message = QuickMessage::factory()->withImages(3)->create();
    [$a, $b, $c] = $message->images;

    $message->update(['images' => [$c, $a, $b]]);

    foreach ([$a, $b, $c] as $path) {
        Storage::disk('s3')->assertExists($path);
    }
    expect($message->fresh()?->images)->toBe([$c, $a, $b]);
});

it('deletes every image when the quick message is deleted', function () {
    $message = QuickMessage::factory()->withImages(2)->create();
    $paths = $message->images;

    $message->delete();

    foreach ($paths as $path) {
        Storage::disk('s3')->assertMissing($path);
    }
});

it('keeps saving when the disk fails to delete', function () {
    $message = QuickMessage::factory()->withImages(2)->create();
    [$a, $b] = $message->images;

    $disk = Mockery::mock();
    $disk->shouldReceive('delete')->andThrow(new RuntimeException('boom'));
    // The disk is swapped, not the whole Storage facade: ending the company asks the facade to forget its disks.
    Storage::set('s3', $disk);
    Log::spy();

    $message->update(['images' => [$a]]);
    $message->delete();

    Log::shouldHaveReceived('warning')->atLeast()->once();
    expect(QuickMessage::query()->whereKey($message->id)->exists())->toBeFalse();
});

it('never deletes a path outside the quick messages directory', function () {
    Storage::disk('s3')->put('whatsapp/1/x.jpg', 'lead photo');
    $message = QuickMessage::factory()->withImages()->create();
    $own = $message->images[0] ?? '';

    $message->update(['images' => [$own, 'whatsapp/1/x.jpg', 'quick-messages/../whatsapp/1/x.jpg']]);
    $message->update(['images' => [$own]]);

    Storage::disk('s3')->assertExists('whatsapp/1/x.jpg');

    $message->update(['images' => [$own, 'whatsapp/1/x.jpg']]);
    $message->delete();

    Storage::disk('s3')->assertExists('whatsapp/1/x.jpg');
    Storage::disk('s3')->assertMissing($own);
});

it('deletes the images taken out only after the transaction commits', function () {
    $message = QuickMessage::factory()->withImages(3)->create();
    [$a, $b, $c] = $message->images;

    DB::transaction(function () use ($message, $a, $b, $c): void {
        $message->update(['images' => [$a, $c]]);

        Storage::disk('s3')->assertExists($b);
    });

    Storage::disk('s3')->assertMissing($b);
    Storage::disk('s3')->assertExists($a);
    Storage::disk('s3')->assertExists($c);
});

it('keeps every file when the transaction rolls back', function () {
    $message = QuickMessage::factory()->withImages(2)->create();
    [$a, $b] = $message->images;

    try {
        DB::transaction(function () use ($message, $a): void {
            $message->update(['images' => [$a]]);
            $message->delete();

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
        // The save is undone, so the files stay where the record still points.
    }

    Storage::disk('s3')->assertExists($a);
    Storage::disk('s3')->assertExists($b);
    expect(QuickMessage::query()->find($message->id)?->images)->toBe([$a, $b]);
});
