<?php

namespace App\Support;

use App\Events\ConversationChanged;
use App\Events\StagesChanged;
use App\Models\Conversation;
use Illuminate\Support\Facades\DB;

/**
 * Single door for real-time events. Changes are collected and sent once per transaction,
 * only after it commits, and a Reverb failure is reported without breaking the operation.
 */
class Realtime
{
    /** @var array<int, true> */
    private array $conversationIds = [];

    private bool $stagesChanged = false;

    /** @var list<object> */
    private array $events = [];

    public static function conversationChanged(Conversation|int $conversation): void
    {
        $instance = self::instance();
        $instance->conversationIds[$conversation instanceof Conversation ? $conversation->id : $conversation] = true;
        $instance->scheduleFlush();
    }

    public static function stagesChanged(): void
    {
        $instance = self::instance();
        $instance->stagesChanged = true;
        $instance->scheduleFlush();
    }

    public static function send(object $event): void
    {
        $instance = self::instance();
        $instance->events[] = $event;
        $instance->scheduleFlush();
    }

    /**
     * Drops what is pending without sending it. A transaction that is undone leaves its changes here; when
     * the process goes on to another company, they must not leave on the channel of that one.
     */
    public static function reset(): void
    {
        $instance = self::instance();
        $instance->conversationIds = [];
        $instance->stagesChanged = false;
        $instance->events = [];
    }

    private static function instance(): self
    {
        return app(self::class);
    }

    /**
     * Each call registers a flush; the first flush after the commit sends everything pending
     * and the others find nothing left, so one transaction yields one event per conversation.
     */
    private function scheduleFlush(): void
    {
        DB::afterCommit(fn () => $this->flush());
    }

    private function flush(): void
    {
        $conversationIds = array_keys($this->conversationIds);
        $stagesChanged = $this->stagesChanged;
        $events = $this->events;

        $this->conversationIds = [];
        $this->stagesChanged = false;
        $this->events = [];

        if ($conversationIds !== []) {
            $conversations = Conversation::query()->whereKey($conversationIds)->get()->keyBy('id');

            foreach ($conversationIds as $id) {
                $conversation = $conversations->get($id);
                $this->dispatch($conversation === null ? ConversationChanged::removed($id) : ConversationChanged::for($conversation));
            }
        }

        if ($stagesChanged) {
            $this->dispatch(new StagesChanged);
        }

        foreach ($events as $event) {
            $this->dispatch($event);
        }
    }

    private function dispatch(object $event): void
    {
        rescue(fn () => event($event), report: true);
    }
}
