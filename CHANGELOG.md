# Changelog

The complete changelog for the Costs to Expect REST API, our changelog follows the format defined at https://keepachangelog.com/en/1.0.0/

## [1.17.0] - [2026-12-13]
### Added
- An Activity section on the signed-in score sheet, under "Everyone". It shows the latest 30 scores saved in the game,
  from the signed-in sheet and from every public link, newest first, worded for people ("Ben scored three fours (12)",
  "Ada scratched their large straight") with who, and when. A Yahtzee, or an extra one, stands out and a score that
  arrives while the sheet is open is marked as new.
- It reads the game's log in the API, which the app already wrote an entry to for every score, so there is nothing new
  to store and nothing to migrate (`GET /game/{game_id}/activity`, `App\Support\ActivityFeed`).
- The sheet reads it about every 30 seconds, `ACTIVITY_SECONDS` sets that (15 to 300). It stops while the tab is hidden
  and picks up again when it is shown, reads once for a finished game and waits longer after a failed read.
- Tests for all of it, the browser tests read the log back from the mock API (`activity.js`).
### Changed
- Public score sheets are unchanged: they never have the section, its address or the names of the host's players, and
  the setting that hides the scoreboard from the players does not hide the activity from the person running the game.
- CSS v1.3.0, JS 1.3.0.

## [1.16.0] - [2026-11-18]
### Added
- Added an option when starting a game to hide the scoreboard on the public scoresheets. 
### Changed
- Games that were started before this release are not changed, the column defaults to showing the scoreboard.

## [1.15.0] - [2026-10-25]
### Changed
- The app runs on PHP 8.5, it was 8.2. The Dockerfile uses `php:8.5-apache`, `require.php` is `^8.5` and
  `config.platform.php` is pinned to 8.5.12, the first release `roave/security-advisories` does not report as
  vulnerable. The lock file has a new hash and no package changed. Set the server's PHP to 8.5.12 or later before
  deploying, `composer install` refuses to run on anything older, and run `php artisan queue:restart` afterwards.
- GitHub Actions runs the tests on PHP 8.5 only, it ran 8.2, 8.3, 8.4 and 8.5.
- The README says how to move to a newer PHP.

## [1.14.0] - [2026-10-04]
### Added
- Stats. A new page with the records (highest score, most wins, most consecutive wins, lowest score, most consecutive
  losses, most Yahtzees in a game, most consecutive games with a Yahtzee), who holds each one and when, and a card for
  each player: games, wins and win rate, average, highest and lowest score, Yahtzees and their longest winning, losing
  and Yahtzee streaks. A Stats tab in the navigation, five tabs on a phone.
- The stats are kept in the app's own database (`game_stat`), a row for each player in each game that everyone played
  all 13 turns of, recorded when the game is completed. A tie for the top score is a win for everyone who tied, a game
  with one player is not a win or a loss, see the README.
- The games finished before the stats existed are collected by a job, one for each player, ever, started the first time
  a signed-in player visits the home page or the stats page (`App\Jobs\BackfillStats`, its progress is the row in
  `stats_backfill`). It needs the queue worker and the player's token, so it is started by the player, not for everyone at
  once. If the player signs out it carries on the next time they visit. The stats page says while it is counting, if
  it gave up, and how many games could not be counted and why. `STATS_BACKFILL_PAUSE_MS` and
  `STATS_BACKFILL_BACKOFF_SECONDS` set the pace of its requests to the API.
- Tests for all of it. The browser tests visit the stats page, with stats seeded for the player the mock API signs in.
### Changed
- Deleting a game, an account or a Yahtzee account deletes its stats.
- `retry_after` for the database queue is 960 seconds, it was 90. The collecting job is allowed 15 minutes and the queue
  must wait longer than that before it gives a job to a second worker. Run `php artisan queue:restart` when deploying.
- The players page links to the stats, it said they were coming soon.
- CSS v1.1.0.
- The README says what the app's own database holds, and has a section about the stats and the job.
### Removed
- "Stats (coming soon)" from the landing page.

## [1.13.0] - [2026-10-03]
### Added
- A new landing page. A score sheet to try right in the hero (the real rows, the real bonus tracker and tips, nothing is
  sent anywhere), then "How a game night goes", four steps with one phone that changes as they scroll past (a picture
  under each step on a small screen), and a closing call to register. `public/js/landing.js`.
- The new design, built into every page. A Launchpad home page ("Who's scoring?", a tile for every player, the next game
  two taps away), a new score sheet (tap how many you rolled, a number pad, the totals always in view, a bonus tracker,
  an Everyone panel that updates by itself), and a teal look with the Figtree typeface for every other page. Costs to
  Expect purple is kept for the footer and the account pages. It is built from shared Blade components, the colours,
  icons and per game words are in one place so the Scrabble and Carcassonne scorers can reuse them, see `design/README.md`.
- A score is shown on the screen straight away and saved in the background, one at a time and in the order they were
  tapped. A pill says Saving, Saved or Not saved, a failed save keeps its score on the screen with a Retry, nothing
  is lost and leaving the page with an unsaved score asks first.
- The server checks every score: the combination has to exist, the score has to be one the combination can produce,
  Yahtzee bonuses need a Yahtzee and a turn left to play, and a combination that is already scored is not overwritten
  (a retry of the same score is accepted).
- Undo, change and clear a score. They are switched off, set `SCORE_CORRECTIONS=true` once the API is confirmed to
  replace the score sheet it is sent, see the README.
- Play again with the players of the last game, started in one tap from the home page, and the players of the last game
  are chosen for the next one. Several open games are switched between on the home page.
- Forgot password, a signed-out player can ask for a link to create a new password. The request to the API carries the
  `COSTS_TO_EXPECT_INTERNAL_API_KEY` header, as the API requires for register and forgot password.
- Signing out revokes the bearer token in the API, as well as forgetting the cookies.
- Tests, they use an in-memory SQLite database and fake every request to the API, `composer test`. Browser tests, the
  real app against a mock of the API driven by Playwright, `tests/e2e/run.sh`.
- GitHub Actions runs the tests on PHP 8.2, 8.3, 8.4 and 8.5 for every push and pull request.
- Tailwind CSS v4 through the standalone CLI (`bin/css`), with a teal theme and the Figtree typeface, self-hosted in
  `public/fonts`.
### Changed
- Updated to Laravel 12 and PHPUnit 11, the app still runs on PHP 8.2.
- Share links store the owner's bearer token encrypted with the application key, the migration encrypts the existing
  links and changes the column from `json` to `text`. Changing `APP_KEY` makes the links of games in progress unreadable,
  they only live until the game is completed.
- The queued account deletion jobs are encrypted, they carry the player's bearer token, and they revoke the token in
  the API once the deletion has been requested, it stayed valid until it expired.
- Removing a player from a game is a POST, it deleted a score sheet from a link.
- Everyone's scores (`/game/{id}/player-scores`, `/public/game/{token}/player-scores`) are JSON, the score sheet draws them.
- The score responses carry the sheet as it is now, so the browser can catch up.
- The compiled CSS lives in `public/css/{version}/app.css` and the scripts in `public/js`, `config/app/version.php`
  has a version for each so a deployed app never serves stale files.
- The Docker image no longer includes `.env` and `.git`, and rebuilds quicker when only code changes.
- The version and release date moved to `config/app/version.php`, alongside the CSS version.
- Updated the README, `composer install`, the queue worker and the environment variables were missing.
### Removed
- Bootstrap, the SCSS source, `public/package.json`, `public/yarn.lock` and axios, the app needs no Node or yarn.
- Laravel Sanctum, the skeleton `User` model and factory, `routes/api.php`, `routes/channels.php`, the broadcast
  provider and the `users`, `password_resets` and `personal_access_tokens` tables (only when empty, the migration
  leaves a table that has rows for a person to look at).
- The off canvas menu, the toast component and the toast messages, scores are confirmed in a snackbar, and the bonus
  message endpoints, the bonus tracker above the upper section replaced them.
- The design mockups, the pages are the design now (`design/README.md` keeps the reasoning).
### Fixed
- The stay signed-in checkbox was never submitted, so it did nothing.
- A weak password on the create password page was a server error, the API's errors are now shown.
- Create password sent the email and token the wrong way round when returning to the form with errors.
- The typed password was flashed into the session, and written into the form, when sign-in or create password failed.
- A 401 from the API when signing in was a server error.
- The winner of a completed game was wrong for some scores, the players were not sorted properly.
- Players typed in a textarea on Windows, or with blank lines, were created with stray line endings or as empty names.
- Completing or deleting a game that doesn't exist was a 500 rather than a 404.
- The public score sheet crashed when the score sheet couldn't be read from the API.
- A failed account deletion still removed the sessions and told the player their account had been deleted.
- The games page was a server error when the API failed, and a failure creating the Yahtzee resource right after its
  resource type crashed instead of reporting the API's status.
- Scores could be anything: `score-upper` and `score-lower` stored whatever they were sent, from a signed-in player
  or from anyone holding a public link.
- A score failing to save only went to the browser console, it looked saved and was lost.

## [1.11.0] - [2023-10-12]
### Changed
- Added `registered_via` so the API can see where an account began.

## [1.10.0] - [2023-08-26]
### Added
- Added full account deletion.
- Added a getting started section for new sign-ups, allows the user to create players and begin a game in one go.
### Changed
- Updated Yahtzee account deletion, uses the API to delete the account rather than brute force.
- Switched to action and view controllers.
- Automatically sign-in the user after password creation.
- Switched to the support@costs-to-expect.com email and removed Twitter from footer.
- Updated content throughout the app.
- Updated to Laravel 10
- Updated to Boostrap 5.3
- Updated to PHP8.2
- Updated the README, added additional instructions.

## [1.09.0] - [2023-07-03]
### Changed
- Updated the example ENV file
- Added Budget Pro to the footer
- Updated dependencies
### Fixed
- Corrected a link

## [1.08.0] - [2023-01-30]
### Changed
- Updated authentication to match recent changes to the Costs to Expect API.

## [1.07.1] - [2022-08-30]
### Fixed
- Corrected a type.
- Corrected combination outputs in log, missing space.
- When a player has finished their row should change in the player scores table.

## [1.07.0] - [2022-08-29]
### Changed
- Added a "How to score" section to the top of each score sheet.
- Added text explaining all the options above open games.
- Renamed the "Share" link.
- Improved the experience for new users, added text to guide the user.
### Fixed
- Corrected a validation error when credentials are invalid.
- Corrected menu links.

## [1.06.1] - [2022-08-27]
### Changed
- Updated the footer.
- Added a note about statistics coming soon.
### Fixed
- Corrected the max for ones.

## [1.06.0] - [2022-08-26]
### Added
- Added a `Registered` email, thanks the player for registering etc.
- Added an account page, shows account details and displays all the details for the two delete account options.
- Added "Delete my account", deletes all Yahtzee data and signs out the user.
- Added a `Bye` email which gets sent after the account has been deleted.
- Added error notifications when the App fails to negotiate with the API.
### Changed
- The `CreatePassword` email is delayed and only sent when the password has not been created during the sign-in process.
- The logo in the navbar goes to either home or / dependent on authentication status.

## [1.05.1] - [2022-08-25]
### Changed
- Minor change to the width of the authentication forms.
- Corrected a method name in the base controller.
### Fixed
- Validation errors on create password removed token from URI stopping the creation of the password.
- Offcanvas unable to be invoked on closed games.
- Removed default values in `App\Api\Service class`, should be using the values from the .env file.
- Corrected a bonus message if you score 63 with fewer than 5 dice.

## [1.05.0] - [2022-08-13]
### Added
- Added logging, scoring actions are logged in the API, the data will be used later for multiple features.
### Changed
- Correct the title in the HTML.
- Removed the `canonical` header.
- Added our Twitter handle to the footer.
### Fixed
- Scratching Yahtzee disables the Yahtzee bonus inputs.
- The minimum score for Three of a kind, Four of a kind and Chance is 5, not 6.

## [1.04.0] - [2022-08-10]
### Added
- Added a registration email, sent after the first step of account creation, allows continuation of account creation (create password).
### Changed
- Added a footer component.
- Added a link to create player for new registrations.
### Fixed
- Fetch the bonus message after a change to the upper section, not every n seconds.

## [1.03.0] - [2022-08-07]
### Added
- Added a new menu. switched to offcanvas rather than a static navbar.
- Added a new footer.
### Changed
- Added 'light' and 'dark' to the colour scheme and landing page.
- Adjusted the width of the authentication forms.

## [1.02.0] - [2022-08-04]
### Changed
- Removed the scratch chance option, not a relevant option.
- Minor change to the design of the bonus message container.
- Updated the bonus message text and added messages for additional combinations and scores.
- Fetch all players from the API rather than the latest ten.

## [1.01.0] - [2022-08-03]
### Added
- Added a landing page to highlight some of the features.

## [1.00.0] - [2022-08-03]
### Added
- Added account registration.

## [0.18.0] - [2022-08-01]
### Changed
- Reworked all the Javascript, no need for public versions of the files. Added a functions file and updated all the Javascript to work out the relevant URI and POST params.

## [0.17.0] - [2022-08-01]
### Added
- Added a modal that displays your final score.
### Changed
- Adjusted the timer for the player scores, down to ten seconds from thirty.

## [0.16.0] - [2022-08-01]
### Added
- Added ability to remove a player from an open game, deletes the score sheet, share token and assignment.
- Upon scoring or scratching the background color for dice is updated to highlight what has been scored.

## [0.15.0] - [2022-08-01]
### Added
- Open games can be deleted.
### Changed
- Adjusted the layout of open games ready for even more buttons.
- Updated the Bootstrap theme, added 'danger'.
- Adjusted a couple of messages relating to the upper bonus.

## [0.14.0] - [2022-07-31]
### Added
- Added a message about your bonus!

## [0.13.0] - [2022-07-31]
### Added
- Added pagination to the games list, we can now see all games and how many we have played.
- Added additional toast messages options.
### Changed
- Minor change to the layout of open games ready for more buttons.

## [0.12.0] - [2022-07-30]
### Added
- Added a "Complete & Play Again" button, sets up a new game with the same players.
### Changed
- Increased the size of all scoring checkboxes.
- Increased the spacing between Yahtzee bonus checkboxes.
- Tweaked the layout of the Yahtzee bonus section
### Fixed
- Allow a player to score zero, reworked the scoring logic to allow for this.

## [0.11.0] - [2022-07-28]
### Changed
- Added the player name to the public share score sheets.
- Updated all scoring functions to allow toasts.
- Refactoring of the score sheet javascript to support new functions and new features.
- Cleaned up the base controller, removed a couple of pointless methods.

## [0.10.0] - [2022-07-28]
### Added
- Added player turns to the player scores table.

### Changed
- Removed some code scoring duplication in the `Game` and `Share` controllers.

### Fixed
- Disable the Yahtzee bonus inputs after player has made all their turns, page load and via Ajax.

## [0.9.0] - [2022-07-26]
### Added
- Added a game detail page, for now, no extra data or statistics.

### Changed
- More details added to the player scores table at the bottom of the score sheet.
- Start game redirects to the game detail page, no need to wait for API cache to be invalidated.

### Fixed
- The `complete` and `add players` buttons should only display when a game is incomplete.

## [0.8.0] - [2022-07-24]
### Added
- Confetti, who doesn't like confetti?

### Changed
- Slightly decreased the time before a save happens.

## [0.7.0] - [2022-07-23]
### Added
- Added a table to the bottom of each score sheet, shows all the player scores, delayed by thirty seconds.

### Changed
- Changed the URIs for all the share pages.

### Fixed
- You can only score a Yahtzee bonus when a Yahtzee has been scored.

## [0.6.0] - 2022-07-22
### Added
- Added toast messages for scoreboard actions, toasts are selected from a random list for each action.

### Changed
- Added the @copyright headers for any files not part of a default Laravel project.
- Don't load any Javascript (scoring) or the toasts view component when looking at the score sheet for a completed game.

### Fixed
- Delete the share tokens when a game completes.

## [0.5.0] - 2022-7-22
### Added
- Added a complete game action, sets the winner, player scores and updates the game status.

### Changed
- Show the player scores next to open games.
- Updated the layout of completed games to match open games.

## [0.4.0] - 2022-07-21
### Added
- Added a public score sheet for players, accessible without an account via a unique token.

### Changed
- Creating a game and adding additional players to a game creates a unique share token for each player.
- Redirect to the home page after game creation and adding additional players, not the games list.
- Show the link for the public score sheet next to each player name, it can then be easily shared by the game starter.
- Adjusted the spacing and sizes of inputs in the upper section to increase accessibility.
- Increased the spacing between open games.

## [0.3.0] - Initial playable release

Initial release of the Yahtzee game scorer which is powered by the Costs to Expect API. If you have an 
account on the Costs to Expect API, you can set your players and track your games.

Many features are planned, this is very much a work in progress, but it is usable.