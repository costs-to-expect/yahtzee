<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * What the activity section of the signed-in score sheet says about a game: the latest scores, who saved them and
 * what they were, worded for people ("scored three fours (12)").
 *
 * The words come from the game's log. Every score saved through the signed-in sheet or a public link writes an entry
 * (App\Actions\Game\ChangeScore) with a sentence and the parameters behind it, and the API sends the whole log, newest
 * first. The parameters are used to word it, an entry that can't be read that way (a change, a clear, an entry that is
 * missing something, one from an older version of the app) is still shown, with its stored sentence.
 */
final class ActivityFeed
{
    /** The most entries the sheet is sent, the log of a long game is much longer than anyone scrolls back through */
    public const LIMIT = 30;

    /** @var array<int, string> The number of dice, a score in the upper section is a count of one number */
    private const COUNTS = [1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five'];

    /** @var array<string, string> The upper combinations when there is one die */
    private const SINGULAR = ['ones' => 'one', 'twos' => 'two', 'threes' => 'three', 'fours' => 'four', 'fives' => 'five', 'sixes' => 'six'];

    /**
     * @param list<mixed> $log the game's log, newest first, as the API returns it
     * @return list<array{id: string, player: ?string, kind: string, text: string, created: ?string}> `kind` is one of
     *      score, scratch, yahtzee (a Yahtzee), bonus (an extra Yahtzee), change, clear, other. `text` carries on from
     *      the player's name, `created` is UTC in ISO 8601 or null when the API's time could not be read
     */
    public static function entries(array $log, int $limit = self::LIMIT): array
    {
        $entries = [];

        foreach ($log as $entry) {
            if (count($entries) >= $limit) {
                break;
            }

            if (is_array($entry) === false || is_string($entry['id'] ?? null) === false || ($entry['id'] ?? '') === '') {
                continue;
            }

            $message = is_string($entry['message'] ?? null) ? trim($entry['message']) : '';
            if ($message === '') {
                continue;
            }

            $parameters = is_array($entry['parameters'] ?? null) ? $entry['parameters'] : [];
            [$kind, $text] = self::describe($message, $parameters);

            $player = $parameters['player'] ?? null;

            $entries[] = [
                'id' => $entry['id'],
                'player' => is_string($player) && $player !== '' ? $player : null,
                'kind' => $kind,
                'text' => $text,
                'created' => self::time($entry['created'] ?? null),
            ];
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array{0: string, 1: string} the kind and the words
     */
    private static function describe(string $message, array $parameters): array
    {
        if (($parameters['action'] ?? null) === 'clear') {
            return ['clear', self::stored($message)];
        }

        // A change is logged with the score it replaced
        if (array_key_exists('previous', $parameters)) {
            return ['change', self::stored($message)];
        }

        $section = $parameters['section'] ?? null;
        $combination = $parameters[$section === ScoreRules::UPPER_SECTION ? 'dice' : 'combo'] ?? null;
        $points = ScoreRules::integer($parameters['score'] ?? null);

        // Anything the rules would not let onto a sheet is not worded, the stored sentence is shown as it was written
        if (
            is_string($section) === false
            || is_string($combination) === false
            || $points === null
            || ScoreRules::isCombination($section, $combination) === false
            || in_array($points, ScoreRules::allowed($section, $combination), true) === false
        ) {
            return ['other', self::stored($message)];
        }

        if ($points === 0) {
            return ['scratch', 'scratched their ' . self::name($combination)];
        }

        if ($section === ScoreRules::UPPER_SECTION) {
            $count = intdiv($points, ScoreRules::UPPER[$combination]);
            $word = $count === 1 ? self::SINGULAR[$combination] : $combination;

            return ['score', 'scored ' . (self::COUNTS[$count] ?? (string) $count) . ' ' . $word . ' (' . $points . ')'];
        }

        if (in_array($combination, ScoreRules::BONUSES, true)) {
            return ['bonus', 'scored an extra Yahtzee (+' . $points . ')'];
        }

        if ($combination === 'yahtzee') {
            return ['yahtzee', 'scored a Yahtzee! (' . $points . ')'];
        }

        if (array_key_exists($combination, ScoreRules::FIXED)) {
            return ['score', 'scored a ' . self::name($combination) . ' (' . $points . ')'];
        }

        // Three of a kind, four of a kind and Chance score the dice
        return ['score', 'scored ' . $points . ' in ' . self::name($combination)];
    }

    /**
     * The log's own sentence, it starts with a verb ("Scored 12 in their Fours") so it follows a name
     */
    private static function stored(string $message): string
    {
        return lcfirst($message);
    }

    private static function name(string $combination): string
    {
        return $combination === 'yahtzee' ? 'Yahtzee' : strtolower(ScoreRules::label($combination));
    }

    /**
     * The API's time has no zone, it works in UTC
     */
    private static function time(mixed $created): ?string
    {
        if (is_string($created) === false || $created === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($created, 'UTC')->utc()->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable) {
            return null;
        }
    }
}
