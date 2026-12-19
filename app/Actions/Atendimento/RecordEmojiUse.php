<?php

namespace App\Actions\Atendimento;

use App\Models\User;
use InvalidArgumentException;

class RecordEmojiUse
{
    public const int LIMIT = 16;

    /** The longest emoji in use (a kiss with two skin tones) takes 35 bytes. */
    public const int MAX_BYTES = 64;

    private const string EMOJI_MARK = '/[\p{Extended_Pictographic}\x{1F1E6}-\x{1F1FF}\x{20E3}]/u';

    /**
     * Put the emoji a person picked in the Chat panel at the front of their recent ones. A personal
     * preference: no lock, no event, nothing sent to the others.
     *
     * @return list<string> the person's recent emojis, newest first
     *
     * @throws InvalidArgumentException when the text is not an emoji
     */
    public function handle(User $user, string $emoji): array
    {
        if (! $this->isEmoji($emoji)) {
            throw new InvalidArgumentException('Emoji inválido.');
        }

        $recent = array_filter($user->refresh()->recent_emojis ?? [], fn (string $used): bool => $used !== $emoji);
        $recent = array_slice([$emoji, ...array_values($recent)], 0, self::LIMIT);

        $user->forceFill(['recent_emojis' => $recent])->save();

        return $recent;
    }

    private function isEmoji(string $text): bool
    {
        return $text !== ''
            && strlen($text) <= self::MAX_BYTES
            && preg_match('/[\p{L}\s]/u', $text) === 0
            && preg_match(self::EMOJI_MARK, $text) === 1;
    }
}
