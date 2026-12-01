# 02 — Codebase Audit (Current State)

| | |
|---|---|
| Doc version | 1.0 |
| Plugin version audited | 1.0.4 (+ uncommitted Voice Narrator work) |
| Audit date | 2026-12-01 |
| Related | [01-prd.md](01-prd.md) · [03-architecture-and-data-model.md](03-architecture-and-data-model.md) · [06-free-workflow.md](06-free-workflow.md) |

This document records **what exists today**, how it is wired, where data lives, and what is broken or non-standard. It is the baseline that Phase 0 of the [free workflow](06-free-workflow.md) fixes.

---

## 1. Inventory

| Area | Files | Lines | Status |
|---|---|---|---|
| Bootstrap | `flow-read.php`, `app/Plugin.php` | 163 | Released |
| Admin shell | `app/Admin/Admin.php`, `assets/admin/*` | 434 | Released |
| Frontend shell | `app/Frontend/Frontend.php` | 37 | Empty placeholder |
| Addon loader | `app/Addons/Addons.php` | 40 | Released (modified, uncommitted) |
| Reading Progress Bar | `app/Addons/ReadingProgressBar/`, `assets/app/{css,js}/reading-progressbar.*` | 398 | Released |
| Article Read Time | `app/Addons/ArticleReadTime/`, `assets/app/{css,js}/article-read-time.*` | 401 (+2 empty asset files) | Released |
| Dynamic Word Counter | `app/Addons/DynamicWordCounter/`, `assets/{admin,app}/js/dynamic-word-counter.js`, css | 1,415 | Released in 1.0.3 |
| Voice Narrator ("VoiceCraft"/"FlowVoice") | `app/Addons/VoiceNarrator/**`, `blocks/voice-narrator/`, 4 asset files | ~2,400 | **Untracked in git, unreleased** |
| Vendor | `vendor/appsero/client` via Composer | — | Telemetry SDK (opt-in) |

Git: last commits are "Update changes"; Voice Narrator, `blocks/` and `docs/` are untracked.

---

## 2. Architecture as built

```
flow-read.php
  └─ FlowRead\Plugin::instance()           (singleton, app/Plugin.php)
       ├─ define constants                 FLOWREAD_VERSION / _DIR / _URL / _FILE
       └─ on `init` (prio 9)
            ├─ is_admin()  → Admin\Admin    menu page + Appsero tracker
            ├─ !is_admin() → Frontend\Frontend (does nothing)
            └─ Addons\Addons                hard-coded `new` of every addon
                 ├─ ReadingProgressBar
                 ├─ ArticleReadTime
                 ├─ DynamicWordCounter
                 └─ VoiceNarrator → Frontend, MetaBox, Block, Ajax, Engines\*
```

**Settings page contract.** `Admin::render_settings_page()` builds tabs from the filter `flowread_settings_tabs_menus` and the body from `flowread_settings_tab_content`. Each addon:

1. Adds its tab label through the first filter.
2. In the second filter, **saves `$_POST` and echoes the whole form** while the filter is running, then returns `$content` unchanged.

Observations:

- There is **no module concept**: no enable/disable switch, no id registry, no shared defaults. Every addon is always loaded and always hooks into `wp_enqueue_scripts` / `the_content`.
- The Settings API is not used; forms post back to the same page and save during rendering.
- Each addon re-implements the same fields (post types, colours, font size) and the same "save/sanitise/echo notice" block.
- Hook names are good seeds for extensibility (`flowread_loaded`, `flowread_settings_tabs_menus`, `flowread_settings_tab_content`), but nothing else is filterable.

---

## 3. Data storage map ("database structure")

FlowRead **creates no custom tables**. Everything lives in `wp_options`, `wp_postmeta` and the uploads directory.

### 3.1 Options (`wp_options`, all autoloaded by default)

| Option key | Owner | Shape | Keys |
|---|---|---|---|
| `flowread_reading_bar` | Reading Progress Bar | array | `display_position` (`top`\|`bottom`\|`fixed-top`\|""), `style` (`classic`\|`gradient`), `height` (int px), `background_color`, `primary_color`, `secondary_color` (hex), `post_types` (string[]) |
| `flowread_article_read_time` | Article Read Time | array | `post_types` (string[]), `words_per_minute` (int), `display_location` (`single_post`\|`home_page`\|`archive_page`)[], `position` (`before_content`\|`after_content`), `before_text`, `after_text` (string), `font_size`, `margin`, `padding` (int px), `background_color`, `text_color` (hex) |
| `flowread_dwc_backend` | Word Counter (editor) | array | `post_types`, `min_words`, `max_words`, `display_mode` (`inline`\|`floating`), `floating_position` (4 corners), `show_progress_bar`, `exclude_html`, `exclude_shortcodes`, `exclude_numbers`, `show_word_count_column` (0/1), `bg_color`, `text_color`, `progress_color`, `progress_bg_color` (hex), `font_size` |
| `flowread_dwc_frontend` | Word Counter (frontend fields) | array | same as backend minus `post_types`/`show_word_count_column`, plus `selectors` (CSS selector string) |
| `flowread_voicecraft` | Voice Narrator | array | `post_types` (default `['post']`), `position` (`after_content`\|`before_content`\|`manual`), `language` (19 codes), `voice_gender` (`female`\|`male`), `player_label`, `accent_color` |
| Appsero-managed keys | Appsero SDK | various | tracking consent / notice state (created by the SDK, not by our code) |

Missing: no `flowread_version` / `flowread_db_version` option, so there is no way to run migrations.

### 3.2 Post meta (`wp_postmeta`) — Voice Narrator only

| Meta key | Type | Meaning |
|---|---|---|
| `_flowread_voice_url` | string | Public MP3 URL |
| `_flowread_voice_file` | string | **Absolute server path** to MP3 |
| `_flowread_voice_generated` | int | Unix timestamp |
| `_flowread_voice_size` | int | Bytes |
| `_flowread_voice_name` | string | Voice id (currently always empty, see bug B-14) |

Storing absolute paths breaks after a host migration or domain/path change. Store a path relative to `wp_upload_dir()['basedir']`, or register the MP3 as an attachment and store its ID.

### 3.3 Files

`wp-content/uploads/flowread-voice/post-{ID}/voice-{timestamp}.mp3` plus an empty `index.html`. Files are not registered as Media Library attachments and are never cleaned up on uninstall or post deletion.

### 3.4 Lifecycle

| Concern | Present? |
|---|---|
| Activation hook (seed defaults, version) | No |
| Deactivation hook | No |
| `uninstall.php` (options, meta, files) | No |
| DB version and migrations | No |
| Per-post override (disable feature on one post) | No |
| Caching of computed values (word count, read time) | No (recomputed on every render) |

---

## 4. Feature-by-feature review

### 4.1 Reading Progress Bar — [ReadingProgressBar.php](../../app/Addons/ReadingProgressBar/ReadingProgressBar.php)

Does: fixed bar at top/bottom, classic or two-colour gradient, height, three colours, post-type filter.

Gaps vs market: progress is measured on the **whole document**, not the article body. There is no "show on singular only", no percentage label, no circular/side variants, no RTL support, no mobile/desktop toggle, no per-post disable, and no `prefers-reduced-motion` handling.

### 4.2 Article Read Time — [ArticleReadTime.php](../../app/Addons/ArticleReadTime/ArticleReadTime.php)

Does: `the_content` injection before/after, WPM, location (single/home/archive), before/after text, box styling.

Gaps: no shortcode, block or template tag (so themes cannot place it in post meta lines), no image time, no rounding options ("< 1 min"), no word count display, no per-language speed, no cached value.

### 4.3 Dynamic Word Counter — [DynamicWordCounter.php](../../app/Addons/DynamicWordCounter/DynamicWordCounter.php)

Does: live counter in Gutenberg/Classic editor and on any frontend textarea by CSS selector, min/max with publish blocking, inline or floating badge, mini progress bar, word-count column in the post list.

Gaps: no character, sentence or paragraph counts; no reading-time preview in the editor; counting is ASCII-only on the server side.

### 4.4 Voice Narrator (unreleased) — [VoiceNarrator/](../../app/Addons/VoiceNarrator/)

Does: editor meta box "FlowVoice – Generate Audio", server-side MP3 generation via StreamElements with a Google Translate TTS fallback, a custom player (auto-inject, shortcode `[flowread_voice_player]` / legacy `[flowread_voicecraft]`, block `flowread/voice-player`), and deletion.

Three engine classes exist (`StreamElementsEngine`, `GoogleFreeEngine`, `MicrosoftEdgeEngine`). Only StreamElements, with its internal Google fallback, is used. **All three call unofficial, undocumented endpoints** (see §6).

Naming is inconsistent: the addon is called VoiceNarrator, the tab "VoiceCraft", the meta box and block "FlowVoice", and the loader comment "VoiceFlow".

---

## 5. Bug and risk register

Severity: **H** = data loss, fatal error or WP.org rejection risk · **M** = wrong behaviour visible to users · **L** = code quality.

| ID | Sev | Where | Finding | Fix |
|---|---|---|---|---|
| B-01 | **H** | [ArticleReadTime.php:310-317](../../app/Addons/ArticleReadTime/ArticleReadTime.php#L310-L317) | `words_per_minute` saved as `0` (empty field → `absint('')` = 0) causes `ceil($n / 0)`, which throws `DivisionByZeroError` on PHP 8 and breaks every post. The HTML `min="1"` is not enforced server-side. | Clamp to ≥ 1 at save and at read time. |
| B-02 | **H** | [ArticleReadTime.php:314](../../app/Addons/ArticleReadTime/ArticleReadTime.php#L314), [DynamicWordCounter.php:270](../../app/Addons/DynamicWordCounter/DynamicWordCounter.php#L270) | `str_word_count()` only counts ASCII letters. Bangla, Hindi, Arabic, Cyrillic or CJK posts count ~0 words, so the site shows "**0** minute read". This blocks the "country/language" positioning. | Shared `TextAnalyzer` using `preg_split('/[\s\p{Z}]+/u')` with a character-based mode for CJK/Thai. |
| B-03 | **H** | [Admin.php:204-208](../../app/Admin/Admin.php#L204-L208) | Appsero client receives `__FILE__` of `Admin.php` instead of the main plugin file, so the SDK resolves the wrong basename/slug. The fallback `require` points at a non-existent `app/Admin/appsero/src/Client.php`. | Pass `FLOWREAD_PLUGIN_FILE`; drop the dead fallback. |
| B-04 | **H** | [Plugin.php:63](../../app/Plugin.php#L63) | `FLOWREAD_PLUGIN_FILE` resolves to `app/flow-read.php`, which does not exist. Any future `register_activation_hook`, `plugin_basename` or Appsero call using it will fail silently. | Define constants in `flow-read.php` with `__FILE__`. |
| B-05 | **H** | `VoiceNarrator/Engines/*` | Unofficial endpoints (Google `translate_tts`, Edge read-aloud with a hard-coded `TrustedClientToken`, StreamElements `kappa/v2/speech`) carry ToS risk, can break without notice, and send post text to third parties without readme disclosure (WP.org Guidelines 6/7). | See §6 and the decision in [01-prd.md §9](01-prd.md#9-key-decisions). |
| B-06 | **H** | `VoiceNarrator/Ajax.php` | Generation runs synchronously in one AJAX request with `usleep` between 100–250-char chunks. A 2,000-word article means ~50–120 HTTP calls and will hit `max_execution_time` (30 s) on shared hosting. | Background job (Action Scheduler or WP-Cron) with chunk progress, or the client-side engine for free. |
| B-07 | M | [ReadingProgressBar.php:73-87](../../app/Addons/ReadingProgressBar/ReadingProgressBar.php#L73-L87) | A pre-built attribute string is passed through `esc_attr()`, which turns its quotes into `&quot;` and produces broken markup (`data-position=&quot;top&quot;`). | Escape each value, not the assembled string. |
| B-08 | M | [ReadingProgressBar.php:38-43](../../app/Addons/ReadingProgressBar/ReadingProgressBar.php#L38-L43) | With no post types selected the bar shows **everywhere** (home, archives, search). Read Time does the opposite and shows nowhere, so the two modules behave inconsistently. `get_post_type()` on archives returns the first post's type. | Explicit "Display on" rules (singular/front/archive) shared by all modules. |
| B-09 | M | `reading-progressbar.js` | Progress uses the full document height (footer and comments included), so the bar reaches 100% late and never reflects the article itself. | Measure against the content container (configurable selector, default `.entry-content` / main `the_content` wrapper marker). |
| B-10 | M | `ArticleReadTime::add_reading_time_to_content`, `VoiceNarrator\Frontend::auto_inject` | `the_content` filters have no `in_the_loop()` / `is_main_query()` guard, so the badge and player get injected into widgets, feeds, REST output and page-builder loops. | Guard with main-query + loop + `! is_feed()` checks. |
| B-11 | M | [ArticleReadTime.php:368](../../app/Addons/ArticleReadTime/ArticleReadTime.php#L368) | The singular/plural ternary returns the same string on both branches, and the variable is unused. "1 minute read" vs "5 minute read" is not translatable properly. | `_n()` with `%d` placeholders, and text templates like `{time} min read`. |
| B-12 | M | All addons | Assets load on **every** frontend page, including empty 0-byte `article-read-time.css/js` files and progress bar CSS/JS where no bar renders. | Conditional enqueue through a shared `Context::should_render()`. Delete empty files. |
| B-13 | M | `VoiceNarrator\Block::render` | When a post has no audio, the block prints "No audio has been generated for this post yet." **to public visitors**. | Render that message only in the editor (`ServerSideRender` context) and return `''` on the frontend. |
| B-14 | M | `voice-narrator-admin.js` + `Ajax.php` | The meta box lists **browser** voices (e.g. "Microsoft David"), but the request only sends a guessed gender + language, and the server picks a Polly voice (e.g. "Matthew"). The chosen voice is never what you hear, and `_flowread_voice_name` is always empty. | List the engine's real voices; send `voice_id`. |
| B-15 | M | `VoiceNarrator` settings | No Bangla (`bn`) among 19 languages despite the primary market, and the language list is duplicated in 2 files. | Single language registry; add `bn`, `ur`, `id`, `ms`, `vi`, `th` and others. |
| B-16 | M | All addon settings | Saving happens inside a display filter; the content is echoed while the caller expects a return value, and the `wp_kses_post()` wrapper in `Admin.php:108` is meaningless (it would strip `<form>`/`<input>` if content were ever returned). | Settings API or REST with schema-driven sanitisation (see [03](03-architecture-and-data-model.md)). |
| B-17 | M | [DynamicWordCounter.php:579-596](../../app/Addons/DynamicWordCounter/DynamicWordCounter.php#L579-L596) | Inline `<script>` printed in the settings page. WP.org review flagged `wp_enqueue` usage in 1.0.2; this would likely be flagged again. | Move to `admin.js` or `wp_add_inline_script`. |
| B-18 | M | readme FAQ | "Don't select any post types to hide the features" is false for the progress bar (B-08). | Rewrite the readme after Phase 1. |
| B-19 | L | [DynamicWordCounter.php:262](../../app/Addons/DynamicWordCounter/DynamicWordCounter.php#L262) | `exclude_html` ternary has identical branches, so the option does nothing server-side. | Implement or remove. |
| B-20 | L | `Admin.php:65-70, 120-164` | Dead nonce branch and three unused `render_*_settings()` methods referencing unregistered setting groups. | Delete. |
| B-21 | L | Many | Inline `style=""` everywhere in admin markup; hard-coded widths (`calc(33% - 16px)`). | Admin redesign (Phase 0). |
| B-22 | L | `DynamicWordCounter.php` docblock | `@since 1.1.0` while the shipped version was 1.0.3. | Correct. |
| B-23 | L | Text domain | Text domain is `flowread`, folder is `flow-read`. WP.org requires the text domain to equal the **directory slug on WP.org**. | Confirm the live WP.org slug; align domain and folder to it. |
| B-24 | L | Voice files | Absolute file path in meta; MP3s are not attachments; files remain after post deletion or uninstall. | Relative path / attachment ID; `before_delete_post` cleanup; uninstall cleanup. |
| B-25 | L | Voice naming | Four names for one feature (VoiceNarrator / VoiceCraft / FlowVoice / VoiceFlow). | One public name: **"Listen" (Voice Narrator)**. |

---

## 6. WordPress.org compliance check

| Guideline | Status | Note |
|---|---|---|
| 1. GPL | OK | GPL-2.0+ declared. Add a `LICENSE` file. |
| 5. No trialware | OK today | Must stay true: no locked or disabled features inside the free zip. See [07-pro-workflow.md](07-pro-workflow.md). |
| 6. SaaS allowed if it provides real service | **Risk** | Unofficial TTS endpoints are neither our service nor documented APIs. Every external call must be documented in the readme ("External services" section: what, when, which data, ToS and privacy links). |
| 7. No tracking without consent | OK | Appsero is opt-in and documented in the readme. Future analytics must be first-party and documented. |
| 8. No remote code | OK | None. |
| 11. Don't hijack the admin | OK | No nags today. Keep upsells to a single dismissible location when Pro ships. |
| 12. Readme spam | Minor | Remove the "SEO Keywords" section from readme.txt; WP.org treats keyword stuffing as spam. |
| Security basics | Partial | Nonces present on all forms ✓; capability check relies on menu cap only (acceptable for `manage_options` pages, but add explicit `current_user_can` on save); output escaping mostly good; `$_POST['voice']` not unslashed. |

---

## 7. What is good and should be kept

- PSR-4 autoload, namespaced classes, singleton bootstrap: a clean foundation.
- Filter-driven tabs: the right instinct for extensibility. It will be formalised as a module registry.
- `EngineInterface` for TTS: the right abstraction for free/pro engines.
- Word Counter editor integration (Gutenberg `wp-data` + Classic) works and is a real differentiator; few reading plugins have it.
- Escaping discipline in templates is generally correct.

---

## 8. Recommendations (feeds Phase 0)

1. Introduce `Core\Module` base class + `ModuleRegistry` + schema-driven `Settings` (see [03](03-architecture-and-data-model.md)).
2. Fix B-01…B-04 and B-07…B-13 before any new feature.
3. Shared services: `TextAnalyzer` (Unicode word/char counting, per-language WPM), `Context` (where to render), `Assets` (conditional enqueue).
4. Add install/upgrade/uninstall lifecycle and `flowread_db_version`.
5. Migrate the five existing option keys into the new structure with a one-time migration (mapping in [03 §5](03-architecture-and-data-model.md#5-migration-from-104)).
6. Rebuild the admin as a single app (dashboard + module pages), in line with the admin spec in [05 §A](05-feature-specs-and-use-cases.md#a-admin-panel-redesign).
7. Rework Voice Narrator around official engines (see PRD decision D-2).
