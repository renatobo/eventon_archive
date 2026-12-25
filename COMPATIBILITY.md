# eventon_archive compatibility status

## WordPress 7.2 and plugin 1.11.0

`tests/archive-integration.php` passed on WordPress 7.2 (SQLite), with and without ARMember Lite 6.3.1 active and without EventON: batching, failed-query safety, every invalidation path, the 03:20 site-time schedule, and a cold rebuild of 199 events in 5 queries (7 with ARMember). With ARMember active it also checks a term rule saved through ARMember's `arm_term` metadata and an event in a child of a protected term. The Access Rules screen itself was exercised in DROC Noindex Restricted's `tests/arm.php`, where a real save fired no metadata hook; here its hooks are fired by hand. Not run: ARMember Premium at runtime, MySQL, a persistent object cache.

Re-run 2026-12-24 with ARMember Premium 8.3 and Lite 6.5 active: the script passes. A real Premium Access Rules save on an event fired `arm_update_access_rules_from_outside` once, dropped the cache, and the event left the next render. The same call on Lite 6.5 alone fires no hook, which is why the AJAX request and `shutdown` path exists.

Reviewed 2026-10-31; plugin **1.10.1** (working-tree fix based on HEAD `310abfb091f24fa372bec6d5bf206a7e4e3b5fd7`).

| Target | Source assessment |
| --- | --- |
| ARMember premium 8.0 + WordPress 7.1.4 | Source-compatible; helper delegation fixed in 1.10.1 |
| ARMember Lite 6.2 + WordPress 7.1.4 | Source-compatible; helper delegation fixed in 1.10.1 |

Post rules and `get_arm_term_meta` remain callable in both sources. Version 1.10.1 fixes delegation to `droc_noindex_is_arm_restricted`, the helper exported by DROC Noindex Restricted. The standalone post/term fallback remains in place. The term-meta reader also exists in Lite 6.2.

Validation: 72 tests / 94 assertions passed; EventON plus ARMember runtime not exercised. PHP syntax checks passed under PHP 8.5.12. **No runtime test on WordPress 7.1.4 was performed.** Existing `Tested up to` headers remain unchanged.

Source archives: premium `armember_8.0.zip`; Lite `armember-membership_6.2.zip`. The originally supplied `armemberlite_6.2.zip` contains premium 8.0 and was not used as Lite evidence.
