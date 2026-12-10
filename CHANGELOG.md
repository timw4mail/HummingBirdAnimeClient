# Changelog

## Version 6
* Updated PHP requirement to 8.4
* Hardened Kitsu and AniList API error handling (HTTP status, JSON, and GraphQL error checks, sanitized debug logs, and fixed HTTP client timeout units)
* Added partial-success handling for dual Kitsu/AniList list mutations so AniList outages log a warning without blocking Kitsu updates
* Improved authentication and security: halt execution on failed auth checks, clear cached Kitsu tokens on logout, validate same-origin session redirects, escape HTML output in error/collection views, and default Tracy debugger to production mode
* Fixed controller, routing, and CLI issues (including `lists:sync` comparison/update bugs, native PHP thumbnail clearing, unified CLI/Web DI bootstrap, and proper non-zero CLI exit codes on error)
* Hardened database transactions, atomic settings writes, and core `Ion` utilities (`Json`, `HtmlView`, `Container`, `ArrayType`)
* De-duplicated GraphQL request builders, Anime/Manga controllers, status mappings, and view helpers
* Improved front-end `XMLHttpRequest` error handling, XSS escaping, search/filter edge cases, and session-check behavior, and de-duplicated anime/manga list scripts
* Replaced `aura/router` and `app/appConf/routes.php` with a custom attribute-based router (`Aviat\Ion\Router\Router`) driven by `#[Controller]`, `#[DefaultController]`, and `#[Route]` controller attributes
* Fixed PHP 8.6 deprecations in `Stringy` (migrated `mb_ereg_*`, `mb_split`, and `mb_regex_encoding` to UTF-8 PCRE) and `AbstractMediaController` (`anilistWarning` array key warning), and configured PHPUnit to ignore indirect vendor deprecations
* Updated `aura/html` and `aura/session` dependencies to `^7.0.0`, updating `FormGenerator` and `phpstan.neon` for compatibility
* Resolved all PHPStan level 7 errors across `src/` and fixed PHPUnit test logger and output-buffer handling (`NullHandler` in `AnimeClientTestCase` and `try`/`finally` buffering in `ImagesControllerTest`)
* Simplified front-end build tooling in `frontEndSrc/` by replacing `@swc/core`, `@swc/cli`, `postcss`, `cssnano`, `watch`, and `concurrently` with `esbuild` and a unified `build.mjs` script

## Version 5.3
* Update PHP requirement to 8.2

## Version 5.2
* Updated PHP requirement to 8.1
* Updated to support PHP 8.2
* Improve Anilist <-> Kitsu mappings to be more reliable

## Version 5.1
* Added session check, so when coming back to a page, if the session is expired, the page will refresh.
* Updated logging config so that much fewer, much smaller files are generated.
* Updated Kitsu integration to use GraphQL API, reducing a lot of internal complexity.

## Version 5
* Updated PHP requirement to 7.4
* Added anime watching history view
* Added manga reading history view
* Updated anime collection to have more media types

## Version 4.2
* Updated dependencies
* Updated PHP requirement to 7.3
* Added option to automatically set dark mode based on the OS  setting

## Version 4.1
* Added optional dark theme
* Removed MAL integration, added Anilist Integration
* Now uses WebP cache images when the browser supports it
* Replaces JS minifier with pre-minified scripts (Removes the need for one caching folder, too)
* Updated console command to sync Kitsu and Anilist data (Kitsu can sync MAL, and MAL's API broke, so MAL sync was removed)
* Added page to update settings without having to edit config files
* Defaulted to secure (HTTPS) urls
* Updated Character pages to show voice actors
* Added People pages, showing which works they contributed to, and in what role

## Version 4
* Updated to use Kitsu API after discontinuation of Hummingbird
* Added streaming links to list entries from the Kitsu API
* Added simple integration with MyAnimeList, so an update can cross-post to both Kitsu and MyAnimeList (anime and manga)
* Added console command to sync Kitsu and MyAnimeList data
* Added character pages

## Version 3
* Converted user configuration to toml files
* Added a caching layer for api calls, which resets upon updates from the
app.
* Added a bulk thumbnail generator script
* Removed json file "cache" from the app folder

