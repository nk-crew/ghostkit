---
"ghostkit": patch
---

Reduced the scripts, touch handling and database queries Ghost Kit runs on pages, most of all on pages with counters and countdowns. `init.blocks.gkt` no longer fires when only text changes after the page has loaded.
