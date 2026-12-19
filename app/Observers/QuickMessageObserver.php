<?php

namespace App\Observers;

use App\Models\Message;
use App\Models\QuickMessage;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Cleans the disk: images taken out of a quick message, or all of them when it is deleted,
 * are removed; only paths inside the quick messages directory, never another file of the bucket.
 * A disk failure never breaks the save; it only leaves a warning in the log.
 * Runs after the commit: a save that rolls back leaves every file where the record still points.
 */
class QuickMessageObserver implements ShouldHandleEventsAfterCommit
{
    public function updated(QuickMessage $message): void
    {
        // After the commit the original is already synced: the values before the save are in previous.
        $before = $this->paths($message->getPrevious()['images'] ?? null);

        $this->deleteFiles(array_values(array_diff($before, $this->paths($message->images))));
    }

    public function deleted(QuickMessage $message): void
    {
        $this->deleteFiles($this->paths($message->images));
    }

    /**
     * @return list<string>
     */
    private function paths(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value)
            ? array_values(array_filter($value, fn (mixed $path): bool => is_string($path) && QuickMessage::isImagePath($path)))
            : [];
    }

    /**
     * @param  list<string>  $paths
     */
    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                Storage::disk(Message::MEDIA_DISK)->delete($path);
            } catch (Throwable $e) {
                Log::warning('Could not delete a quick message image from the disk.', [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
