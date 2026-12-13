<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ShareToken;
use App\Support\ActivityFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\FakesTheApi;
use Tests\TestCase;

/**
 * The signed-in score sheet shows the activity of the game under the scores: the latest scores saved in it, from the
 * signed-in sheet and from every public link, read from the game's log. A public score sheet never has it.
 */
class ActivityTest extends TestCase
{
    use FakesTheApi;
    use RefreshDatabase;

    private const LOG = 'api.test/v3/resource-types/rt-1/resources/r-1/items/g-1/log';

    /**
     * A log entry as the API sends it
     *
     * @return array<string, mixed>
     */
    private function logEntry(string $id, string $message, array $parameters, string $created = '2026-12-13 14:05:09'): array
    {
        return ['id' => $id, 'message' => $message, 'parameters' => $parameters, 'created' => $created, 'updated' => $created];
    }

    /**
     * @return list<array<string, mixed>> the log of a game, newest first
     */
    private function log(): array
    {
        return [
            $this->logEntry('log-3', 'Scored their Yahtzee, scoring 50', ['player' => 'p-2', 'section' => 'lower', 'combo' => 'yahtzee', 'score' => 50], '2026-12-13 14:07:00'),
            $this->logEntry('log-2', 'Scored 12 in their Fours', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'fours', 'score' => 12], '2026-12-13 14:06:00'),
            $this->logEntry('log-1', 'Scored 3 in their Ones', ['player' => 'p-2', 'section' => 'upper', 'dice' => 'ones', 'score' => 3], '2026-12-13 14:05:00'),
        ];
    }

    private function fakeSheet(array $overrides = []): void
    {
        $this->fakeApi($overrides + [
            $this->items('/g-1?include-players=1') => Http::response($this->game('g-1', ['p-1' => 'Ada', 'p-2' => 'Ben']), 200),
            $this->items('/g-1/data/p-1') => Http::response(['key' => 'p-1', 'value' => $this->scoreSheet(['ones' => 3], ['chance' => 20])], 200),
        ]);
    }

    /**
     * @return array<string, mixed> the settings the score sheet script reads, written into the page as JSON
     */
    private function sheetConfig(string $html): array
    {
        self::assertSame(1, preg_match('#<script type="application/json" id="sheet-config">(.*?)</script>#s', $html, $matches), 'the page carries its settings');

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    // The address

    public function test_the_activity_is_the_latest_scores_in_the_game_newest_first(): void
    {
        $this->fakeApi([self::LOG => Http::response($this->log(), 200)]);

        $this->signedIn()->get('/game/g-1/activity')
            ->assertOk()
            ->assertExactJson(['activity' => [
                ['id' => 'log-3', 'player' => 'p-2', 'kind' => 'yahtzee', 'text' => 'scored a Yahtzee! (50)', 'created' => '2026-12-13T14:07:00Z'],
                ['id' => 'log-2', 'player' => 'p-1', 'kind' => 'score', 'text' => 'scored three fours (12)', 'created' => '2026-12-13T14:06:00Z'],
                ['id' => 'log-1', 'player' => 'p-2', 'kind' => 'score', 'text' => 'scored three ones (3)', 'created' => '2026-12-13T14:05:00Z'],
            ]]);
    }

    public function test_it_costs_one_read_of_the_log_and_nothing_about_the_players(): void
    {
        $this->fakeApi([self::LOG => Http::response($this->log(), 200)]);

        $this->signedIn()->get('/game/g-1/activity')->assertOk();

        self::assertCount(1, $this->sentTo('GET', self::LOG));
        // The names are the page's, the players of the game and their score sheets are not read
        self::assertSame([], $this->sent('GET', '/categories'));
        self::assertSame([], $this->sent('GET', '/data'));
    }

    public function test_a_game_with_nothing_scored_has_no_activity(): void
    {
        $this->fakeApi([self::LOG => Http::response([], 200)]);

        $this->signedIn()->get('/game/g-1/activity')->assertOk()->assertExactJson(['activity' => []]);
    }

    public function test_a_long_log_is_cut_to_the_latest_scores(): void
    {
        $log = [];
        for ($id = 50; $id >= 1; $id--) {
            $log[] = $this->logEntry('log-'.$id, 'Scored 3 in their Ones', ['player' => 'p-1', 'section' => 'upper', 'dice' => 'ones', 'score' => 3]);
        }
        $this->fakeApi([self::LOG => Http::response($log, 200)]);

        $activity = $this->signedIn()->get('/game/g-1/activity')->assertOk()->json('activity');

        self::assertCount(ActivityFeed::LIMIT, $activity);
        self::assertSame('log-50', $activity[0]['id']);
    }

    public function test_a_game_that_cannot_be_found_is_a_404(): void
    {
        $this->fakeApi([self::LOG => Http::response(['message' => 'Not found'], 404)]);

        $this->signedIn()->get('/game/g-1/activity')->assertNotFound();
    }

    public function test_the_status_of_an_api_that_cannot_answer_is_passed_on_so_the_page_can_tell_a_signed_out_player(): void
    {
        $this->fakeApi([self::LOG => Http::response(['message' => 'Unauthenticated'], 401)]);

        $this->signedIn()->get('/game/g-1/activity')->assertUnauthorized();
    }

    public function test_an_api_that_is_down_is_an_error_not_an_empty_game(): void
    {
        $this->fakeApi([self::LOG => Http::response(['message' => 'Down'], 503)]);

        $this->signedIn()->get('/game/g-1/activity')->assertStatus(503);
    }

    public function test_the_log_is_read_with_the_players_own_token(): void
    {
        $this->fakeApi([self::LOG => Http::response($this->log(), 200)]);

        $this->signedIn()->get('/game/g-1/activity')->assertOk();

        self::assertSame('Bearer '.self::BEARER, $this->sentTo('GET', self::LOG)[0]->header('Authorization')[0]);
    }

    // The signed-in score sheet

    public function test_the_signed_in_sheet_has_the_activity_section_and_its_address(): void
    {
        $this->fakeSheet();

        $response = $this->signedIn()->get('/game/g-1/player/p-1/score-sheet')
            ->assertOk()
            ->assertSee('id="activity-heading"', false)
            ->assertSee('id="activity"', false)
            ->assertSee('Looks for new scores about every 30 seconds.');

        $config = $this->sheetConfig($response->getContent());

        self::assertSame(route('game.activity', ['game_id' => 'g-1']), $config['urls']['activity']);
        self::assertSame(30, $config['activity']['seconds']);
        // The log knows the ids of the players, the page knows their names
        self::assertSame(['p-1' => 'Ada', 'p-2' => 'Ben'], $config['activity']['names']);
    }

    public function test_how_often_it_looks_is_a_setting(): void
    {
        config(['app.config.activity_seconds' => 90]);
        $this->fakeSheet();

        $response = $this->signedIn()->get('/game/g-1/player/p-1/score-sheet')
            ->assertOk()
            ->assertSee('Looks for new scores about every 90 seconds.');

        self::assertSame(90, $this->sheetConfig($response->getContent())['activity']['seconds']);
    }

    public function test_the_activity_is_under_the_scores_in_the_same_column(): void
    {
        $this->fakeSheet();

        $html = $this->signedIn()->get('/game/g-1/player/p-1/score-sheet')->assertOk()->getContent();

        self::assertGreaterThan(strpos($html, 'id="everyone"'), strpos($html, 'id="activity"'));
        // One column holds both, so the two never end up side by side in the grid
        self::assertSame(1, substr_count($html, 'lg:flex lg:max-h-[calc(100dvh-8rem)] lg:flex-col'));
    }

    public function test_a_game_that_is_finished_still_shows_what_happened_in_it(): void
    {
        $this->fakeApi([
            $this->items('/g-1?include-players=1') => Http::response($this->game('g-1', ['p-1' => 'Ada', 'p-2' => 'Ben'], true), 200),
            $this->items('/g-1/data/p-1') => Http::response(['key' => 'p-1', 'value' => $this->finishedScoreSheet()], 200),
        ]);

        $response = $this->signedIn()->get('/game/g-1/player/p-1/score-sheet')->assertOk()->assertSee('id="activity"', false);

        $config = $this->sheetConfig($response->getContent());
        self::assertTrue($config['complete']);
        self::assertArrayHasKey('activity', $config['urls']);
    }

    // The public score sheet

    private function publicToken(bool $hide_scoreboard = false): string
    {
        foreach (['p-1' => 'Ada', 'p-2' => 'Ben'] as $player_id => $name) {
            ShareToken::issue('rt-1', 'r-1', 'g-1', $player_id, $name, 'owner-bearer', $hide_scoreboard);
        }

        return (string) ShareToken::query()->where('player_id', 'p-1')->value('token');
    }

    private function fakeSharedGame(): void
    {
        $this->fakeApi([
            $this->items('/g-1') => Http::response($this->game('g-1', ['p-1' => 'Ada', 'p-2' => 'Ben']), 200),
            $this->items('/g-1/data/p-1') => Http::response(['key' => 'p-1', 'value' => $this->scoreSheet(['ones' => 3], ['chance' => 20])], 200),
        ]);
    }

    public function test_a_public_score_sheet_has_no_activity_section_and_no_address_for_it(): void
    {
        $token = $this->publicToken();
        $this->fakeSharedGame();

        $response = $this->get('/public/score-sheet/'.$token)
            ->assertOk()
            ->assertSee('id="everyone"', false)
            ->assertDontSee('id="activity"', false)
            ->assertDontSee('id="activity-heading"', false)
            ->assertDontSee('Activity');

        self::assertStringNotContainsString('/activity', $response->getContent());

        $config = $this->sheetConfig($response->getContent());
        self::assertArrayNotHasKey('activity', $config['urls']);
        // Nor the names of the host's other players
        self::assertArrayNotHasKey('activity', $config);
        self::assertStringNotContainsString('Ben', $response->getContent());
    }

    public function test_a_public_score_sheet_with_the_scoreboard_hidden_has_none_either(): void
    {
        $token = $this->publicToken(true);
        $this->fakeSharedGame();

        $response = $this->get('/public/score-sheet/'.$token)
            ->assertOk()
            ->assertDontSee('id="activity"', false);

        self::assertStringNotContainsString('/activity', $response->getContent());
        self::assertArrayNotHasKey('activity', $this->sheetConfig($response->getContent()));
    }

    public function test_the_activity_cannot_be_read_through_a_public_link(): void
    {
        $token = $this->publicToken();
        $this->fakeApi();

        // The address takes a game and the signed-in player's session, a share token is neither
        $this->get('/public/game/'.$token.'/activity')->assertNotFound();
        $this->get('/public/score-sheet/'.$token.'/activity')->assertNotFound();
    }

    public function test_a_guest_cannot_read_it(): void
    {
        $this->get('/game/g-1/activity')->assertRedirect(route('sign-in.view'));
    }

    public function test_the_activity_of_a_hidden_scoreboard_game_is_still_the_hosts_to_see(): void
    {
        $this->publicToken(true);
        $this->fakeSheet([self::LOG => Http::response($this->log(), 200)]);

        $this->signedIn()->get('/game/g-1/player/p-1/score-sheet')->assertOk()->assertSee('id="activity"', false);
        $this->signedIn()->get('/game/g-1/activity')->assertOk()->assertJsonCount(3, 'activity');
    }
}
