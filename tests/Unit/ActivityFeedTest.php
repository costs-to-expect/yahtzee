<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ActivityFeed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ActivityFeedTest extends TestCase
{
    /**
     * A log entry as the API sends it
     *
     * @param array<string, mixed>|null $parameters
     * @return array<string, mixed>
     */
    private function entry(string $id, string $message, ?array $parameters, mixed $created = '2026-12-13 14:05:09'): array
    {
        return ['id' => $id, 'message' => $message, 'parameters' => $parameters, 'created' => $created, 'updated' => $created];
    }

    /**
     * @return array<string, array{string, array<string, mixed>|null, string, string}> message, parameters, kind, words
     */
    public static function worded(): array
    {
        return [
            'three of a number' => ['Scored 12 in their Fours', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'fours', 'score' => 12], 'score', 'scored three fours (12)'],
            'one of a number' => ['Scored 6 in their Sixes', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'sixes', 'score' => 6], 'score', 'scored one six (6)'],
            'five of a number' => ['Scored 15 in their Threes', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'threes', 'score' => 15], 'score', 'scored five threes (15)'],
            'a score the browser sent as a string' => ['Scored 8 in their Twos', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'twos', 'score' => '8'], 'score', 'scored four twos (8)'],
            'a scratched number' => ['Scored 0 in their Twos', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'twos', 'score' => 0], 'scratch', 'scratched their twos'],
            'a Yahtzee' => ['Scored their Yahtzee, scoring 50', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'yahtzee', 'score' => 50], 'yahtzee', 'scored a Yahtzee! (50)'],
            'a scratched Yahtzee' => ['Scored their Yahtzee, scoring 0', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'yahtzee', 'score' => 0], 'scratch', 'scratched their Yahtzee'],
            'a full house' => ['Scored their Full house, scoring 25', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'full_house', 'score' => 25], 'score', 'scored a full house (25)'],
            'a small straight' => ['Scored their Small straight, scoring 30', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'small_straight', 'score' => 30], 'score', 'scored a small straight (30)'],
            'a large straight' => ['Scored their Large straight, scoring 40', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'large_straight', 'score' => 40], 'score', 'scored a large straight (40)'],
            'a scratched straight' => ['Scored their Large straight, scoring 0', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'large_straight', 'score' => 0], 'scratch', 'scratched their large straight'],
            'three of a kind' => ['Scored 24 in Three of a kind', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'three_of_a_kind', 'score' => 24], 'score', 'scored 24 in three of a kind'],
            'a scratched four of a kind' => ['Scored their Four of a kind, scoring 0', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'four_of_a_kind', 'score' => 0], 'scratch', 'scratched their four of a kind'],
            'chance' => ['Scored 22 in Chance', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'chance', 'score' => 22], 'score', 'scored 22 in chance'],
            'a Yahtzee bonus' => ['Scored their Yahtzee bonus one, scoring 100', ['player' => 'p-1', 'section' => 'lower', 'combo' => 'yahtzee_bonus_one', 'score' => 100], 'bonus', 'scored an extra Yahtzee (+100)'],
            'a changed score' => ['Changed their Fours from 8 to 12', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'fours', 'score' => 12, 'previous' => 8], 'change', 'changed their Fours from 8 to 12'],
            'a cleared score' => ['Cleared their Fours', ['player' => 'p-1', 'section' => 'upper', 'action' => 'clear', 'previous' => 12], 'clear', 'cleared their Fours'],
            'no parameters at all' => ['Scored 12 in their Fours', null, 'other', 'scored 12 in their Fours'],
            'a score the rules would not allow' => ['Scored 13 in their Fours', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'fours', 'score' => 13], 'other', 'scored 13 in their Fours'],
            'a combination that does not exist' => ['Scored 14 in their Sevens', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'sevens', 'score' => 14], 'other', 'scored 14 in their Sevens'],
            'a section that does not exist' => ['Scored 12 in their Fours', ['player' => 'p-1', 'section' => 'middle', 'dice' => 'fours', 'score' => 12], 'other', 'scored 12 in their Fours'],
            'a score that is not a number' => ['Scored lots in their Fours', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'fours', 'score' => 'lots'], 'other', 'scored lots in their Fours'],
        ];
    }

    /**
     * @param array<string, mixed>|null $parameters
     */
    #[DataProvider('worded')]
    public function test_an_entry_is_worded_for_people(string $message, ?array $parameters, string $kind, string $words): void
    {
        $entries = ActivityFeed::entries([$this->entry('log-1', $message, $parameters)]);

        self::assertCount(1, $entries);
        self::assertSame($kind, $entries[0]['kind']);
        self::assertSame($words, $entries[0]['text']);
    }

    public function test_an_entry_carries_its_id_the_player_and_the_time_in_utc(): void
    {
        $entries = ActivityFeed::entries([
            $this->entry('log-7', 'Scored 12 in their Fours', ['player' => 'p-2', 'section' => 'upper', 'dice' => 'fours', 'score' => 12], '2026-12-13 14:05:09'),
        ]);

        self::assertSame(
            [['id' => 'log-7', 'player' => 'p-2', 'kind' => 'score', 'text' => 'scored three fours (12)', 'created' => '2026-12-13T14:05:09Z']],
            $entries
        );
    }

    public function test_an_entry_without_a_player_is_still_shown(): void
    {
        $entries = ActivityFeed::entries([$this->entry('log-1', 'Scored 12 in their Fours', ['section' => 'upper', 'dice' => 'fours', 'score' => 12])]);

        self::assertNull($entries[0]['player']);
        self::assertSame('scored three fours (12)', $entries[0]['text']);
    }

    public function test_a_time_that_cannot_be_read_is_null(): void
    {
        $parameters = ['player' => 'p-1', 'section' => 'upper', 'dice' => 'ones', 'score' => 1];

        foreach (['not a time', '', null, 12345, ['2026-12-13']] as $created) {
            self::assertNull(ActivityFeed::entries([$this->entry('log-1', 'Scored 1 in their Ones', $parameters, $created)])[0]['created']);
        }
    }

    public function test_entries_keep_the_order_of_the_log(): void
    {
        $entries = ActivityFeed::entries([
            $this->entry('log-3', 'Cleared their Ones', ['action' => 'clear']),
            $this->entry('log-2', 'Scored 2 in their Twos', null),
            $this->entry('log-1', 'Scored 1 in their Ones', null),
        ]);

        self::assertSame(['log-3', 'log-2', 'log-1'], array_column($entries, 'id'));
    }

    public function test_only_the_latest_entries_are_kept(): void
    {
        $log = [];
        for ($id = 40; $id >= 1; $id--) {
            $log[] = $this->entry('log-'.$id, 'Scored 1 in their Ones', null);
        }

        $entries = ActivityFeed::entries($log);

        self::assertCount(ActivityFeed::LIMIT, $entries);
        self::assertSame('log-40', $entries[0]['id']);
        self::assertSame('log-11', $entries[ActivityFeed::LIMIT - 1]['id']);
        self::assertCount(3, ActivityFeed::entries($log, 3));
    }

    public function test_entries_that_are_not_entries_are_left_out(): void
    {
        $entries = ActivityFeed::entries([
            'a string',
            null,
            ['message' => 'No id', 'parameters' => null],
            ['id' => 12, 'message' => 'An id that is a number'],
            ['id' => 'log-1'],
            ['id' => 'log-2', 'message' => '   '],
            ['id' => 'log-3', 'message' => ['not', 'text']],
            $this->entry('log-4', 'Scored 3 in their Ones', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'ones', 'score' => 3]),
        ]);

        self::assertSame(['log-4'], array_column($entries, 'id'));
    }

    public function test_parameters_the_api_could_not_decode_do_not_break_an_entry(): void
    {
        // The API sends this in place of parameters it could not decode
        $entries = ActivityFeed::entries([$this->entry('log-1', 'Scored 12 in their Fours', ['error' => 'Unable to decode data'])]);

        self::assertSame('other', $entries[0]['kind']);
        self::assertSame('scored 12 in their Fours', $entries[0]['text']);
        self::assertNull($entries[0]['player']);
    }

    public function test_an_empty_log_is_an_empty_feed(): void
    {
        self::assertSame([], ActivityFeed::entries([]));
    }
}
