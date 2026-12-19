<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The order of the columns of the team view of the board, one for everybody. A column is a person
 * (the key is the user id), the unassigned conversations or the AI's. The people keep their place
 * in `users.board_position`, the other two in `team_board_columns`, all in one sequence.
 */
final class TeamBoardOrder
{
    public const string UNASSIGNED = 'unassigned';

    public const string AI = 'ai';

    /** The columns that are not a person, in the order they take while nobody placed them. */
    public const array FIXED = [self::UNASSIGNED, self::AI];

    /**
     * The key of every column that may exist, in order: the placed ones by their position; before
     * them the unassigned and the AI's never placed, after them the people never placed, by name.
     *
     * @return list<string>
     */
    public static function keys(bool $lock = false): array
    {
        $fixed = DB::table('team_board_columns')->when($lock, fn ($query) => $query->lockForUpdate())->pluck('position', 'key');
        $columns = [];

        foreach (self::FIXED as $index => $key) {
            $position = $fixed->get($key);
            $columns[] = ['key' => $key, 'rank' => $position === null ? [0, $index, ''] : [1, (int) $position, '']];
        }

        $people = User::query()->when($lock, fn ($query) => $query->lockForUpdate())->get(['id', 'name', 'board_position']);

        foreach ($people as $person) {
            $columns[] = [
                'key' => (string) $person->id,
                'rank' => $person->board_position === null ? [2, 0, mb_strtolower($person->name)] : [1, $person->board_position, ''],
            ];
        }

        usort($columns, fn (array $a, array $b): int => [$a['rank'], $a['key']] <=> [$b['rank'], $b['key']]);

        return array_column($columns, 'key');
    }

    /**
     * Store the whole order, each column with its index.
     *
     * @param  list<string>  $keys
     */
    public static function store(array $keys): void
    {
        foreach ($keys as $position => $key) {
            if (in_array($key, self::FIXED, true)) {
                DB::table('team_board_columns')->updateOrInsert(['key' => $key], ['position' => $position]);

                continue;
            }

            User::query()->whereKey((int) $key)->update(['board_position' => $position]);
        }
    }
}
