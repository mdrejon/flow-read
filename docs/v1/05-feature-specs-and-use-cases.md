# 05 — Feature Specifications & Use Cases

| | |
|---|---|
| Doc version | 1.0 |
| Related | [04-feature-list.md](04-feature-list.md) (fields) · [03-architecture-and-data-model.md](03-architecture-and-data-model.md) (contracts) · [06-free-workflow.md](06-free-workflow.md) (order of work) |

Each spec has: **Purpose**, **Use cases**, **Behaviour**, **Acceptance criteria (AC)** and **Pro extension points**. Field names are defined in [04](04-feature-list.md). Actors: **Owner** (admin), **Editor** (writer), **Reader** (visitor), **Member** (logged-in reader).

---

## A. Admin panel redesign

**Purpose.** Replace the current tab page (one long form per addon, inline styles, save-on-render) with a consistent, modern admin that scales to 11+ modules and can absorb Pro fields without redesign.

### A.1 Information architecture

```
FlowRead (menu, book icon)
├── Dashboard   – welcome, quick stats (if Insights on), module status, "what's new"
├── Modules     – grid of module cards grouped: Reading · Listening · Navigation · Engagement · Insights · Editor
│     └── {Module} settings – sections: General · Display · Style · Advanced  + live preview panel
├── Insights    – only when M10 is enabled
├── Settings    – global: content selector, default display rules, privacy, performance
├── Tools       – import / export / reset / system info / legacy migration log
└── Help        – docs links, shortcode & block reference, support
```

### A.2 Module card

| Element | Behaviour |
|---|---|
| Icon, name, one-line description | From `label()`/`description()` |
| Toggle | Enables/disables instantly via REST; snackbar "Reading Time enabled" |
| "Configure" link | Opens the module page; disabled when the module is off |
| Status chip | "Active on: Posts" summarised from display rules |
| Badge "New" | For modules added in the current minor version (no "Pro" badges in free) |

### A.3 Module settings page

- Left: sections as `Panel`/`Card` with fields rendered from the schema (`ToggleControl`, `SelectControl`, `RangeControl`, `ColorPalette`/`ColorPicker`, `FormTokenField` for post types).
- Right (sticky, ≥ 1280 px): **live preview** (mock article with the module applied). Below 1280 px the preview collapses under the form.
- Sticky footer: Save · Reset section · unsaved-changes indicator; `beforeunload` guard.
- Conditional fields with `show_if`.
- Inline help text under each field; "Learn more" links to docs.
- Fully keyboard-accessible; colour contrast AA; RTL.

### A.4 Editor integration

- Block editor: sidebar plugin panel **FlowRead** (document settings) with: module overrides, word/char/reading-time stats, Listen preview, Insights mini-stats.
- Classic editor: equivalent meta box.

### A.5 Use cases

| ID | Actor | Scenario | Result |
|---|---|---|---|
| UC-A1 | Owner | Installs the plugin for the first time | Lands on Dashboard with a 3-step setup (choose modules → pick post types → done). Sensible defaults: Progress, Reading Time and TOC on for posts. |
| UC-A2 | Owner | Wants the read time only on blog posts, not on pages | Opens Reading Time → Display → post types = Posts. |
| UC-A3 | Owner | Moves settings to a new site | Tools → Export JSON → Import on the new site. |
| UC-A4 | Editor | Doesn't want the progress bar on a landing post | Editor sidebar → FlowRead → disable "Reading Progress" for this post. |

### A.6 AC

- No `$_POST` handling inside render callbacks; all saves go through REST with schema validation.
- Disabling a module removes its frontend assets on the next page load (verified in page source).
- Admin JS/CSS load only on FlowRead screens and the post editor.
- Upgrade from 1.0.4 preserves every previous setting (migration test).

---

## M01. Reading Progress Bar

**Purpose.** Show readers how far they are through the **article**, so long content feels finite.

| ID | Use case |
|---|---|
| UC-1.1 | A reader on a 3,000-word guide sees a thin bar at the top fill as they read. It reaches 100% at the end of the article, not at the footer. |
| UC-1.2 | An owner with a sticky header sets `offset_top` = 64 px so the bar sits under the header. |
| UC-1.3 | An owner turns on milestones; at 50% a small toast says "Halfway there!". It auto-hides and never blocks content. |

**Behaviour**
- `measure = content`: progress = (viewport bottom − content top) / content height, clamped 0–100. Content is resolved by the runtime (see [03 §9](03-architecture-and-data-model.md#9-frontend-runtime)).
- Rendered in `wp_footer` only when `should_render()` is true; no assets otherwise.
- `role="progressbar"` with `aria-valuenow` updated at most every 5%; `prefers-reduced-motion` disables transitions.
- Milestones fire the `flowread:milestone` event (used by Insights and Pro).

**AC**
- 0% at article start, 100% when the last paragraph is fully in view (±2%).
- No layout shift (CLS 0) and no jQuery.
- Works in RTL (bar fills right-to-left).

**Pro extension points:** `type` options (vertical/circle) via `flowread_module_schema`; milestone actions via the JS event.

---

## M02. Reading Time & Word Count

**Purpose.** Set expectations before reading; correct for every language.

| ID | Use case |
|---|---|
| UC-2.1 | A Bangla news site shows "৫ মিনিটে পড়ুন" with correct word counting and Bengali digits (via locale). |
| UC-2.2 | A theme developer places the read time in the post meta line using the `flowread_reading_time()` template tag, with auto-insert off. |
| UC-2.3 | The owner sorts the Posts list by the "Read time" column to find long-form content. |
| UC-2.4 | A Japanese post uses characters-per-minute instead of words. |

**Behaviour**
- `TextAnalyzer` computes `{words, chars, images, lang, minutes}` on `save_post` and caches it in `_flowread_stats`; the frontend reads the cache. Fallback compute happens lazily for old posts.
- Counting: strip shortcodes/blocks markup → `wp_strip_all_tags` → split on Unicode whitespace (`/[\s\p{Z}]+/u`). For `ja`, `zh`, `ko`, `th` use the character count ÷ `cpm`.
- Language: post override → Polylang/WPML post language → site locale.
- Minutes: `rounding` rule; below 1 minute show `less_than_one_label`.
- Text via `_n( '%s min read', '%s min read', $n )` when the template is the default; custom template tokens otherwise.
- Injection guarded: main query, in the loop, not feed/REST/embed.

**AC**
- Division by zero is impossible (wpm/cpm clamped ≥ 1 on save **and** read).
- An English 1,000-word post at 200 wpm shows "5 min read"; a 1,000-word Bangla post at 180 wpm shows 6 minutes.
- Archive badge appears once per post card, never inside widgets.

**Pro extension points:** `flowread_reading_time` filter (pace-aware), `flowread_text_stats` (media time), schema fields.

---

## M03. Editor Word Counter

**Purpose.** Help editors hit length targets and enforce limits on posts and frontend submissions.

| ID | Use case |
|---|---|
| UC-3.1 | A multi-author blog requires 800–2,000 words. The Publish button is blocked with a notice until the post is within range (`enforce = block_publish`). |
| UC-3.2 | A review site limits frontend review textareas to 300 words with a live counter. |
| UC-3.3 | An editor sees words, characters and estimated reading time live while typing. |

**Behaviour**
- Gutenberg: subscribes to `core/editor` content (debounced 300 ms) and uses `lockPostSaving()` / `unlockPostSaving()` for blocking. Classic: TinyMCE + textarea listeners.
- The same counting rules as M02 (shared JS port of `TextAnalyzer`).
- Frontend: attaches to the configured selectors; `enforce` prevents form submit with an accessible error message.

**AC**
- Counts match the server `TextAnalyzer` within ±1% on the test corpus (EN, BN, AR, JA).
- No inline `<script>` in admin pages (fixes audit B-17).

**Pro extension points:** additional rule types via schema; `flowread.wordCounter.rules` JS filter.

---

## M04. Listen – Voice Narrator

**Purpose.** Let readers listen to any article in their language, free, with no server cost or third-party data sharing.

| ID | Use case |
|---|---|
| UC-4.1 | A commuter taps "Listen" and hears the article in a device voice; the current sentence is highlighted. |
| UC-4.2 | A Bangla reader on Android gets a Bangla voice automatically (`lang = bn`). |
| UC-4.3 | A reader changes the speed to 1.5× and picks another voice; the choice is remembered. |
| UC-4.4 | The owner excludes code blocks and captions from narration via `skip_selectors`. |
| UC-4.5 | A post that already has a legacy MP3 (generated in 1.0.x dev builds) keeps playing it. |

**Behaviour (free browser engine)**
- Text extracted client-side from the content container minus `skip_selectors`, split into sentences (`Intl.Segmenter` when available, regex fallback).
- Uses `speechSynthesis` with queued utterances per sentence (avoids Chrome's ~15 s utterance cut-off). Play/pause/stop, ±15 s skip (sentence-based), speed, voice select.
- Voice selection: matching `lang` → preferred gender keywords → first available. If no voice exists for the language, show "No voice for this language on your device" and hide the play button.
- Sticky mini player appears when the main player scrolls out of view.
- Fires `flowread:audio` events (play, 25/50/75%, complete) for Insights.
- Legacy MP3: if `_flowread_voice_url` / `_flowread_voice.attachment_id` exists, the player uses `<audio>` instead of speech synthesis.

**AC**
- Works in current Chrome, Edge, Safari (macOS/iOS) and Firefox; graceful message where `speechSynthesis` is missing.
- Zero external requests from the free module (verified in the network panel).
- Player is fully keyboard-operable with visible focus and `aria-live` status.
- The readme documents that no external service is used.

**Pro extension points:** `flowread_tts_engines` (cloud engines implementing `EngineInterface`), background generation, player skins.

---

## M05. Reader Controls

**Purpose.** Readers adjust the page to their comfort and accessibility needs.

| ID | Use case |
|---|---|
| UC-5.1 | A low-vision reader increases the font size two steps and switches to the dark theme; both persist across articles. |
| UC-5.2 | A night reader with OS dark mode gets the dark reading theme automatically (`auto`). |
| UC-5.3 | A reader enables focus mode to hide sidebars and the header. |

**Behaviour**
- Floating "Aa" button opens a popover (a dialog with focus trap) holding the controls.
- Applies CSS custom properties on the content container scope (`--fr-font-scale`, `--fr-line-height`, `--fr-measure`) and a `data-fr-theme` attribute on `<html>`.
- Themes override text/background only within the scope (plus `body` when focus mode is on), so theme layouts are not broken.

**AC**
- No FOUC: a tiny inline head script applies the saved preferences before first paint.
- WCAG 2.2 AA contrast in all themes.

**Pro extension points:** custom themes, fonts and reading ruler via schema + JS hooks.

---

## M06. Resume Reading

**Purpose.** Return readers to where they stopped.

| ID | Use case |
|---|---|
| UC-6.1 | A reader leaves at 40%, comes back tomorrow and sees "Continue where you left off?" → jumps to the right section. |
| UC-6.2 | A reader who finished (≥ 95%) is not prompted. |
| UC-6.3 | The "Continue reading" block on the homepage lists the reader's unfinished articles (guest, localStorage). |

**Behaviour**
- Stores `{postId: {pct, anchor, ts, title, url}}` in localStorage (max 50 entries, LRU). The anchor is the nearest heading/paragraph id, which is more robust than pixel offsets.
- For members with M11 enabled, also syncs to `flowread_reads`.

**AC:** the resume prompt never auto-scrolls without consent unless `prompt_style = auto_scroll`; the data expires per `expire_days`.

---

## M07. Table of Contents & Section Map

**Purpose.** Show structure and allow jumping between sections; foundation for section-level analytics.

| ID | Use case |
|---|---|
| UC-7.1 | A tutorial with 8 H2s gets an auto TOC before the first heading; the active section highlights while scrolling. |
| UC-7.2 | A docs site places the TOC block in a sidebar template. |
| UC-7.3 | A desktop reader uses the slim floating section map to jump ahead. |

**Behaviour**
- Server-side: parse headings from rendered content (DOMDocument with UTF-8 handling), add missing `id`s (Unicode-safe slugs, deduplicated), cache in `_flowread_toc`.
- TOC is server-rendered HTML (SEO-friendly, works without JS); JS adds scroll-spy and smooth scroll.
- Does not double up if another TOC plugin is active (detects `ez-toc` / `lwptoc` markup and shows an admin notice).

**AC:** heading ids are stable across saves; works with Bangla/Arabic headings; `min_headings` respected.

**Pro extension points:** per-section time/read status; `flowread:section` events for the heatmap.

---

## M08. Highlight & Share

**Purpose.** Turn great sentences into shares.

| ID | Use case |
|---|---|
| UC-8.1 | A reader selects a sentence → a small toolbar appears → shares to WhatsApp with a link that scrolls straight to the quote. |
| UC-8.2 | A reader copies the quote with an attribution link. |

**Behaviour:** `selectionchange` inside the content scope only; toolbar positioned with `getBoundingClientRect`; on mobile it sits above the native selection menu. Links use the text fragment `#:~:text=` when `text_fragment_links` is on. Share clicks are counted via a beacon.

**AC:** no toolbar for selections outside the content, inside inputs, or shorter than `min_chars`; keyboard selection supported.

---

## M09. End-of-Article

**Purpose.** Convert completion into the next action (recirculation or conversion).

| ID | Use case |
|---|---|
| UC-9.1 | On finishing, a "Next in Category" card slides in. |
| UC-9.2 | A course site shows a CTA "Get the full course" after each lesson. |
| UC-9.3 | A blog shows 3 related posts by shared tags. |

**Behaviour:** completion = the content end in view (from the runtime). Related/next queries are cached in a transient per post (12 h) and invalidated on `save_post`.

**AC:** no extra queries on cache hit; the slide-in is dismissible and remembers dismissal per session.

---

## M10. Reading Insights

**Purpose.** Show owners whether content is **read**, not just opened.

| ID | Use case |
|---|---|
| UC-10.1 | The owner sees the 30-day completion rate on the Dashboard and the top 10 posts by completion. |
| UC-10.2 | An editor sees "62% read past half, avg 4:10" in the post sidebar and rewrites a weak intro. |
| UC-10.3 | A privacy-conscious owner keeps DNT respected and admins excluded (defaults). |

**Behaviour**
- Client: runtime batches events (view, depth buckets, complete, active reading seconds — paused when the tab is hidden or idle > 30 s, audio, share/TOC/CTA clicks) and sends **one** `sendBeacon` on `pagehide`/`visibilitychange`.
- Server: `/flowread/v1/track` validates and inserts into `flowread_events`; hourly cron rolls up into `flowread_stats_daily`; daily cron prunes raw events older than `retention_days`.
- No cookies; the anonymous visitor hash rotates daily (see [03 §6.3](03-architecture-and-data-model.md#63-custom-tables-created-when-insights--reader-library-is-first-enabled)).

**AC:** one request per page view at most; tracking adds < 2 KB JS; the dashboard query runs < 100 ms on 1M event rows (aggregates only); the privacy text is offered via `wp_add_privacy_policy_content`.

**Pro extension points:** `flowread_track_event`, extra tables, `flowread_admin_pages`, REST response filters.

---

## M11. Reader Library

**Purpose.** Give members a personal reading space: saved articles and history.

| ID | Use case |
|---|---|
| UC-11.1 | A member clicks "Save" on an article; it appears under Saved on the Library page. |
| UC-11.2 | A member opens the Library and sees "In progress (3)" with progress bars and "Completed (12)". |
| UC-11.3 | A guest clicks "Save" → it is stored locally with a hint "Log in to sync across devices" (`guest_mode = local`). |

**Behaviour:** REST `/me/reads`; the Library is rendered by `[flowread_library]` / block `flowread/library`; GDPR exporter and eraser registered (`wp_privacy_personal_data_exporters` / `_erasers`).

**AC:** a user can only read/write their own rows; personal data export/erase covers `flowread_reads`.

**Pro extension points:** collections, streaks, badges, digest emails (tables reserved in [03](03-architecture-and-data-model.md)).
