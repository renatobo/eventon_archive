# Changelog

All notable changes to EventON Archive. Format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

## [1.11.0] - 2026-12-25

### Fixed

- Clear the archive when ARMember term rules change. Its Access Rules screen writes with direct SQL and its other term writes use the `arm_term` meta type, and the earlier invalidation saw neither.
- Treat an event as members-only when a parent of one of its terms is protected, as ARMember does. Applies when DROC Noindex Restricted is not active; that plugin makes the same change.
- Drop the cached rule data ARMember leaves behind after an Access Rules save, so a site with a persistent object cache rebuilds from the new rules.
- Clear the archive as soon as an event is unpublished, password protected, excluded from calendars, deleted, or given a membership rule from its edit screen. These waited for the five-minute rebuild, so the title and link stayed public that long.
- Schedule the daily rebuild at 03:20 site time. It ran at 03:20 UTC. An existing schedule keeps its slot until the plugin is reactivated.

### Changed

- Requires WordPress 7.2 and PHP 8.4. Sites on older versions keep the previous release.
- Keep the cache when an event save leaves its terms unchanged.
- Prime posts and terms per batch. A cold rebuild of 200 events dropped from 205 queries to 6 on the integration site.
- Scan events in batches of 200, preserve the previous archive on failed event queries and invalidate cached HTML and counts on membership changes.

- Declare WordPress 7.2 compatibility.
- Refresh development tooling and check archive block registration on WordPress 7.2.

## [1.10.2] - 2026-11-15

### Changed

- Align the settings page with the other local plugins: archive banner,
  repository/version/author links, shared typography, and bordered content panels.
- Load the admin stylesheet only on the archive settings screen and add a
  Settings shortcut to the Plugins list.
- Refresh 11 Composer development dependencies; no runtime dependencies added.

## [1.10.1] - 2026-10-31

### Fixed

- Call DROC Noindex Restricted's actual `droc_noindex_is_arm_restricted()` helper
  so archive membership classification delegates to its restriction rules when
  available. Preserve the standalone ARMember fallback when the helper is absent.
- Add an isolated regression test for delegated restricted and unrestricted results.

## [1.10.0] - 2026-08-09

Version 1.9.0 was never released. Its work is included here, so this release
covers everything since 1.8.0.

### Added

- **An admin notice when EventON is not active.** The archive is built entirely
  from EventON's `ajde_events` posts, so without it there is nothing to collect
  and the next rebuild empties the page while the settings screen reports a
  successful build of zero events. That reads as this plugin being broken. The
  notice names the actual cause.

### Notes

- The dependency is declared at runtime rather than through the `Requires
  Plugins` header. EventON installs into a directory named `eventON`, and
  WordPress drops any dependency slug that is not lowercase-and-hyphens, so it
  can never be named there. The runtime check also catches EventON being
  deactivated after this plugin was already running, which the header does not.

## [1.9.0] - 2026-08-05

### Added

- **`venue` attribute** on `[eventon_archive]`, the block, and
  `[eventon_archive_count]`. Filters the list to one `event_location` term, so a
  venue page can carry a self-maintaining list of every DROC day at that circuit
  or bar instead of hand-typed prose that goes stale. Accepts the term slug or
  the display name, case-insensitively, and both spellings share one cache entry.
  In the block editor it is a dropdown of the venues the site actually has.
- A venue dropdown in the block inspector, fed by a new
  `window.eventonArchiveVenues` global alongside the existing families one.

### Notes

- **`venue` filters, `location` prints.** The pre-existing `location` attribute
  only decides whether the venue name is appended after each title. The two read
  almost the same and do unrelated jobs; a test asserts they stay independent.
- **`venue` is a term, not a taxonomy**, the opposite of `family`. An event with
  more than one `event_location` term matches on any of them, so a ride listing a
  meetup point and a destination still appears on its destination's page.
- An unknown venue lists nothing and says why in an HTML comment, matching the
  existing `family` behaviour. Failing closed matters more here than for family:
  a venue page quietly rendering the whole archive would look plausible.
- `venue` counts as a narrowing option, so it keys `counts_signature()` and
  disqualifies `is_default_view()` the way `family`, `show` and `limit` do.
- Unit tests 61 to 71.

## [1.8.0] - 2026-08-05

Version 1.7.0 was never released. Its work is included here, so this release
covers everything since 1.6.0.

### Added

- **`family` attribute** on both the block and the shortcode: limit the list to
  one EventON event family. Accepts the display name (`family="Bike Night"`) or
  the taxonomy slug (`family="event_type_2"`), case-insensitively. An unknown
  family lists nothing rather than falling back to the whole archive, so a typo
  in a shortcode cannot turn a hub page into a duplicate of the main archive.
- **`limit` attribute**: cap the number of rows. `0` means no cap. The counters
  are unaffected — they describe the window, not the slice rendered from it.
- **`group` attribute**: set to `no` for one flat list with the year on every
  row, for a short "coming up" list inside a page whose heading outline you do
  not want disturbed.
- **`[eventon_archive_count]` shortcode**: one figure, for use inline in a
  sentence, so a claim like "we have run 119 bike nights since 2018" stays true
  without anyone editing it. Takes `family`, `show`, `of`
  (`total` | `listed` | `members_only`) and `format` (`html` | `plain`). Reads
  the same tallies as the counters strip, so the two can never disagree.
- **"Shown on" row** on Settings → EventON Archive, listing the published pages
  that actually render the archive. "Events listed: 376" previously looked
  identical whether the archive was on a linked page or on no page at all.
- The rebuild notice now reports how many events were listed.

### Fixed

- **A rebuild interrupted partway no longer empties the archive.** The old
  order discarded the cache and then rebuilt it, so a rebuild stopped by a PHP
  timeout left nothing behind, and the settings screen reported "never / 0" as
  though the plugin had broken. The replacement is now built first and written
  only once it exists. Applies to both the settings button and the daily cron
  run.
- **A rebuild that finds no events now says so.** It previously showed the same
  green "Archive rebuilt." as a successful one, which hid exactly the failures
  worth noticing: EventON deactivated, or no published events.
- **Editor sidebar strings are translatable, and the editor script is
  versioned.** WordPress was registering the block's editor script with no
  declared dependencies, which silently skipped
  `wp_set_script_translations()` and left the script URL without a version, so
  browsers kept a stale copy after an update.
- **`limit` is bounded on the server.** The editor's slider stopped at 50 but
  nothing enforced that server-side, and each distinct value built and stored
  its own cached copy of the page.
- The event-family label fallback now works. A family whose EventON menu label
  is empty falls back correctly instead of showing nothing.
- The cached HTML option is written with a boolean autoload flag rather than a
  legacy string.

### Security

- **The release zip no longer contains the plugin's `.git` directory.** Zips
  built before this release packed the entire repository — 92 files including
  full history — which ended up under `wp-content/plugins/` on the server,
  readable by anyone who guessed the path. The 1.8.0 zip is 15 files.
  **If you installed 1.6.0 or earlier from a zip, check for a readable `.git`
  directory in the plugin folder and delete it.**

### Development

Nothing in this section ships; the plugin still has no runtime dependencies and
no build step.

- PHPStan (level 5, with WordPress stubs) and PHPUnit (61 tests, no database)
  run together via `composer check`.
- Every invariant the test suite covers was verified by deliberately breaking
  the behaviour and confirming the suite failed, rather than trusting a green
  run.

## [1.6.0] - 2026-08-01

Last release before 1.8.0. The repository's history begins here as a single
commit, so per-version detail for 1.6.0 and earlier is not recoverable from
git.

Two fixes from that period are documented because they shaped the design, and
both are the kind of thing that could plausibly regress:

- **1.2.0** — Event families are the EventON *taxonomies*
  (`event_type`, `event_type_2`, …), not the terms inside them. 1.2.0 counted
  terms within `event_type` alone and so reported the wrong families.
- **1.0.0** — Event dates are stored by EventON as local wall time in a UTC
  timestamp. Reading them with the site's timezone applied shifted printed
  dates by a day, and put a 1 January event under the previous year's heading.

[1.9.0]: https://github.com/renatobo/eventon_archive/releases/tag/v1.9.0
[1.8.0]: https://github.com/renatobo/eventon_archive/releases/tag/v1.8.0
[1.6.0]: https://github.com/renatobo/eventon_archive/releases/tag/v1.6.0
