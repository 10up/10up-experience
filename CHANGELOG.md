# Changelog

All notable changes to this project will be documented in this file, per [the Keep a Changelog standard](http://keepachangelog.com/).

## [Unreleased]

### Added

- Disable the WordPress 7.2 random content redirect (`/random/`) by default. New filter `tenup_experience_disable_random_content` to opt back in.

## [1.18.1] - 2026-12-09

### Security

- SSO: name the site when a login is verified, so the proxy can refuse a login code that was issued for a different site.
- SSO: only log someone in when the proxy says so in its answer. A 200 with any other body, and a redirect, no longer count. This needs a proxy that answers verify requests with JSON; with an older proxy, SSO logins are refused.

See more in [GHSA-w974-cv55-6v24](https://github.com/10up/10up-experience/security/advisories/GHSA-w974-cv55-6v24) and [GHSA-2h42-5v66-qvw7](https://github.com/10up/10up-experience/security/advisories/GHSA-2h42-5v66-qvw7).

## [1.18.0] - 2026-06-10

### Added

- WordPress 6.9+ Block Notes compatibility with disable comments feature.
- New filter `tenup_experience_disable_comments_allowed_types` to allow specific comment types when comments are disabled.
- Allow filtering of the environment labels and their meta data.
- Add hosting provider detection, multisite flag, and user profile URLs to the Support Monitor data.

### Fixed

- Block Notes now work correctly when traditional comments are disabled.
- Comment query filters now properly check comment type before short-circuiting.
- Fix SSO button display in RTL
- Refactor options pages markup to follow WordPress standards
- Removed the `https_ssl_verify` filter from the codebase.

## [1.17.1] - 2026-01-15
* Fix: Duplicate plugins menu item in admin by @ZacharyRener in https://github.com/10up/10up-experience/pull/204

## [1.17.0] - 2025-12-18
* Make sure user roles are unindexed arrays by @felipeelia in https://github.com/10up/10up-experience/pull/186
* Bump express from 4.19.2 to 4.22.1 in the npm_and_yarn group across 1 directory by @dependabot[bot] in https://github.com/10up/10up-experience/pull/188
* Fix typo in Comments by @szepeviktor in https://github.com/10up/10up-experience/pull/167
* PHP Coding Standards Refresh by @claytoncollie in https://github.com/10up/10up-experience/pull/182
* Disable Monitor when working on a local environment by @claytoncollie in https://github.com/10up/10up-experience/pull/183
* Feature/clayton local env type by @claytoncollie in https://github.com/10up/10up-experience/pull/191
* Document the REST API allowed route filter by @claytoncollie in https://github.com/10up/10up-experience/pull/192
* Bump the npm_and_yarn group across 1 directory with 8 updates by @dependabot[bot] in https://github.com/10up/10up-experience/pull/196
* Add composer installers to the required dependencies by @claytoncollie in https://github.com/10up/10up-experience/pull/194

## [1.16.5]- 2025-09-10
* Change SSO logo

## [1.16.4]- 2025-05-08
* Button style update

## [1.16.3]- 2025-05-08
* Button style update

## [1.16.2]- 2025-05-08
* Button update

## [1.16.1]- 2025-05-08
* Revert branding

## [1.16.0] - 2025-05-08
* Change to Fueled branding

## [1.15.0] - 2025-03-20
* Check haveibeenpwned API during password reset and account creation.
* Don’t render the plugin update notices on VIP as they’re duplicated.
* Allow defining support monitor constants to override settings.
* Adds environment type indicator to admin bar.
* Fix issue with VIP environment reporting in Monitor.

## [1.14.0] - 2025-02-05
* Configure Monitor to use new API.

## [1.13.1] - 2024-12-12
* Fix SSO bug with @10up.com emails

## [1.13.0] - 2024-12-09

* Turn on Fueled SSO by default
* Convert users to @fueled.com emails


## [1.12.1] - 2024-09-24

- Add filter for allowlisting specific API routes `tenup_experience_rest_api_allowlist`

## [1.12.0] - 2024-08-22

- Add UI for disabling comments

## [1.11.2] - 2024-06-15

- Remove production setting

## [1.11.1] - 2023-10-27

- Fixed disallow direct login warning

## [1.11.0] - 2023-10-27

- Support Fueled SSO
- Linting clean up
- Ensure unique username

## [1.10.3] - 2023-08-15

- Make sure redirect_to is a string

## [1.10.2] - 2023-07-11

- Remove WP Acceptance
- Upgrade build process to 10up Toolkit
- Upgrade Plugin Update Checker
- Allow SSO to be turned off in the admin

## [1.10.1] - 2022-09-13

### Fixed

- Fix bug allowing admin username user to authenticate

## [1.10.0] - 2022-09-13

### Added

- Added Activity Log
- Support for PHP 8.1

## [1.9.0] - 2022-03-21

### Added

- Bundled 10up SSO plugin into 10up Experience

## [1.8.2] - 2022-02-28

### Fixed

- Ensure mbstring exists before using password strength checker.
- If Gutenberg is disabled, also make sure widget editor doesn't use Gutenberg.

## [1.8.1] - 2021-06-28

### Fixed

- Fix Filtering WP List Table Views by 10up Author
- Unhide Stream menu
- Add filter around disabling X Frame header. Props [jamesmorrison](https://github.com/jamesmorrison).

## [1.8.0] - 2020-12-08

### Added

- Improves detection of object cache drop-ins. Props [christianc1](https://github.com/christianc1).
- Adds themes to support monitor reporting. Props [tylercherpak](https://github.com/tylercherpak).
- Adds web vitals to support monitor reporting. Props [christianc1](https://github.com/christianc1).

## [1.7.3] - 2020-07-20

### Fixed

- Fix how we retrieve WP version.
- Improve how we generate message ID for Support Monitor

### Added

- Show welcome admin notification
- Change API restriction to default to only restricting the users endpoint.
- 10up Experience header added during author redirect to improve debugging. Props [petenelson](https://github.com/petenelson).

### Fixed

- Fix how we retrieve WP version.
- Improve how we generate message ID for Support Monitor

## [1.7.2] - 2020-06-01

### Added

- Send object cache info to Support Monitor

### Fixed

- Fix `esc_html__` call.
- Query for users across network if network activated

## [1.7.1] - 2020-05-28

### Fixed

- Fix number of users being queried by Support Monitor.

## [1.7] - 2020-05-21

### Added

- Support monitor functionality. Sends non-PII data e.g. plugin versions back to 10up.
- Require strong passwords by default. This can be disabled in general settings.
- Disallow reserved usernames from being used e.g. admin.
- Set X-Frame-Options to same origin.
- Add constant `TENUP_DISABLE_BRANDING` to disable 10up admin branding.

### Fixed

- Refactored to use classes and modern build scripts.

## [1.6.2] - 2020-04-15

### Added

- Changelog and License files, updated Readme (props [@jeffpaul](https://github.com/jeffpaul) via [#49](https://github.com/10up/10up-experience/pull/49), [#62](https://github.com/10up/10up-experience/pull/62))

### Fixed

- Resolved version number mismatch between GitHub and Packagist (props [@ivankruchkoff](https://github.com/ivankruchkoff), [@jeffpaul](https://github.com/jeffpaul), [@cameronterry](https://github.com/cameronterry), [@colegeissinger](https://github.com/colegeissinger) via [#56](https://github.com/10up/10up-experience/pull/56))
- WP Acceptance environment instruction for 5.3 version test (props [@felipeelia](https://github.com/felipeelia) via [#62](https://github.com/10up/10up-experience/pull/62))

## [1.6.1] - 2019-12-09

### Removed

- Option failsafes

## [1.6] - 2019-12-03

### Added

- Password protected post functionality turned off by default. Add a setting to "Writing" to re-enable.

### Fixed

- Rewrite rule flushing bug.

## [1.5] - 2019-03-29

### Added

- WP Acceptance tests
- Failsafes if temporary loss of database connection causes required options to be stored in the `notoptions` cache

## [1.4] - 2019-03-22

### Added

- If plugin updates via dashboard are disabled, still show notification that an update exists

### Removed

- 10up users from author archives

## [1.3] - 2018-11-04

### Added

- "Use Classic Editor" toggle to writing settings

### Fixed

- Properly call a hook as a filter, not an action

## [1.2] - 2018-09-24

### Added

- Use a base64-encoded admin bar icon so it can be colorized

### Changed

- Only load admin bar CSS on front-end if the admin bar is showing

### Fixed

- Ensure plugin deactivation message linebreaks are displayed correctly

## [1.1] - 2018-08-03

### Added

- `tenup_experience_remove_stream_menu_item` filter
- `composer.json` file
- `editorconfig` file

### Fixed

- Coding standard issues

## [1.0] - 2018-03-01

- Initial release

[unreleased]: https://github.com/10up/10up-experience/compare/master...develop
[1.18.1]: https://github.com/10up/10up-experience/compare/1.18.0...1.18.1
[1.18.0]: https://github.com/10up/10up-experience/compare/1.17.1...1.18.0
[1.17.1]: https://github.com/10up/10up-experience/compare/1.17.0...1.17.1
[1.17.0]: https://github.com/10up/10up-experience/compare/1.16.5...1.17.0
[1.16.5]: https://github.com/10up/10up-experience/compare/1.16.4...1.16.5
[1.16.4]: https://github.com/10up/10up-experience/compare/1.16.3...1.16.4
[1.16.3]: https://github.com/10up/10up-experience/compare/1.16.2...1.16.3
[1.16.2]: https://github.com/10up/10up-experience/compare/1.16.1...1.16.2
[1.16.1]: https://github.com/10up/10up-experience/compare/1.16.0...1.16.1
[1.16.0]: https://github.com/10up/10up-experience/compare/1.15.0...1.16.0
[1.15.0]: https://github.com/10up/10up-experience/compare/1.14.0...1.15.0
[1.14.0]: https://github.com/10up/10up-experience/compare/1.13.1...1.14.0
[1.13.1]: https://github.com/10up/10up-experience/compare/1.13.0...1.13.1
[1.13.0]: https://github.com/10up/10up-experience/compare/1.12.1...1.13.0
[1.12.1]: https://github.com/10up/10up-experience/compare/1.12.0...1.12.1
[1.12.0]: https://github.com/10up/10up-experience/compare/1.11.2...1.12.0
[1.11.2]: https://github.com/10up/10up-experience/compare/1.11.1...1.11.2
[1.11.1]: https://github.com/10up/10up-experience/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/10up/10up-experience/compare/1.10.3...1.11.0
[1.10.3]: https://github.com/10up/10up-experience/compare/1.10.2...1.10.3
[1.10.2]: https://github.com/10up/10up-experience/compare/1.10.1...1.10.2
[1.10.1]: https://github.com/10up/10up-experience/compare/1.10.0...1.10.1
[1.10.0]: https://github.com/10up/10up-experience/compare/1.9.1...1.10.0
[1.9.1]: https://github.com/10up/10up-experience/compare/1.9.0...1.9.1
[1.9.0]: https://github.com/10up/10up-experience/compare/1.8.1...1.9.0
[1.8.1]: https://github.com/10up/10up-experience/compare/1.8.0...1.8.1
[1.8.0]: https://github.com/10up/10up-experience/compare/1.7.3...1.8.0
[1.7.3]: https://github.com/10up/10up-experience/compare/1.7.2...1.7.3
[1.7.2]: https://github.com/10up/10up-experience/compare/1.7.1...1.7.2
[1.7.1]: https://github.com/10up/10up-experience/compare/1.7...1.7.1
[1.7]: https://github.com/10up/10up-experience/compare/1.6.2...1.7
[1.6.2]: https://github.com/10up/10up-experience/compare/1.6.1...1.6.2
[1.6.1]: https://github.com/10up/10up-experience/compare/1.6...1.6.1
[1.6]: https://github.com/10up/10up-experience/compare/1.5...1.6
[1.5]: https://github.com/10up/10up-experience/compare/1.4...1.5
[1.4]: https://github.com/10up/10up-experience/compare/1.3...1.4
[1.3]: https://github.com/10up/10up-experience/compare/1.2...1.3
[1.2]: https://github.com/10up/10up-experience/compare/1.1...1.2
[1.1]: https://github.com/10up/10up-experience/compare/1.0...1.1
[1.0]: https://github.com/10up/10up-experience/releases/tag/1.0
