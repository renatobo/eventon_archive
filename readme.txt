=== EventON Archive ===
Contributors: renatobo
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 1.11.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display a cached archive of published EventON events.

== Description ==

Display a cached archive of published EventON events. See README.md for configuration and usage details.

== Installation ==

Install EventON and activate this plugin. Use Settings > EventON Archive to inspect or rebuild the archive. Add the EventON Archive block or use the shortcode described in README.md.

== Changelog ==

= 1.11.0 =
* Requires WordPress 7.2 and PHP 8.4. Sites on older versions keep the previous release.
* Clear the archive when ARMember term rules change. Its Access Rules screen writes with direct SQL and its other term writes use the `arm_term` meta type, and the earlier invalidation saw neither.
* Treat an event as members-only when a parent of one of its terms is protected, as ARMember does.
* Drop the cached rule data ARMember leaves behind after an Access Rules save.
* Clear the archive as soon as an event is unpublished, password protected, excluded from calendars, deleted, or given a membership rule from its edit screen. These waited for the five-minute rebuild, so the title and link stayed public that long.
* Schedule the daily rebuild at 03:20 site time. It ran at 03:20 UTC. An existing schedule keeps its slot until the plugin is reactivated.
* Keep the cache when an event save leaves its terms unchanged.
* Prime posts and terms per batch. A cold rebuild of 200 events dropped from 205 queries to 6 on the integration site.
* Scan events in batches of 200, preserve the previous archive on failed event queries and invalidate cached HTML and counts on membership changes.
* Declare WordPress 7.2 compatibility.
* Refresh development tooling and check archive block registration on WordPress 7.2.
