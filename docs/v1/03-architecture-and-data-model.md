# 03 — Target Architecture & Data Model

| | |
|---|---|
| Doc version | 1.0 |
| Applies from | Plugin 1.1.0 |
| Related | [02-codebase-audit.md](02-codebase-audit.md) (current state) · [01-prd.md §9](01-prd.md#9-key-decisions) (decisions) · [07-pro-workflow.md](07-pro-workflow.md) |

Goal: a structure where **each feature is a self-contained module**, the free plugin is complete on its own, and a separate **Pro plugin can extend any module** (new fields, engines, renderers, reports) without editing free code.

---

## 1. Folder structure

```
flow-read/
├── flow-read.php                  # header, constants (with __FILE__), bootstrap, activation hooks
├── uninstall.php                  # opt-in data removal
├── app/
│   ├── Plugin.php                 # container: boots Core services, then modules
│   ├── Core/
│   │   ├── Module.php             # abstract base class for every module
│   │   ├── ModuleRegistry.php     # discovers, enables, boots modules
│   │   ├── Settings.php           # schema → defaults, sanitize, get/set per module
│   │   ├── Schema/Field.php       # field types: toggle, select, multiselect, number, color, text, textarea, post_types, display_rules, repeater
│   │   ├── Context.php            # "should this module render here?" (display rules + per-post override)
│   │   ├── Assets.php             # conditional enqueue, script translations, inline config
│   │   ├── TextAnalyzer.php       # Unicode word/char counts, per-language WPM, cache in post meta
│   │   ├── Installer.php          # activation, db version, migrations, dbDelta
│   │   ├── Migrations/            # Migration_1_1_0.php, ...
│   │   ├── Rest/                  # SettingsController, ModulesController, (later) StatsController
│   │   └── Compat/                # theme/page-builder helpers
│   ├── Admin/
│   │   ├── AdminApp.php           # registers menu, mounts React app, passes schemas
│   │   └── PostOverrides.php      # editor sidebar panel + classic meta box
│   ├── Modules/
│   │   ├── ReadingProgress/        (M01)  Module.php, Renderer.php, block/, assets/
│   │   ├── ReadingTime/            (M02)
│   │   ├── WordCounter/            (M03)
│   │   ├── VoiceNarrator/          (M04)  Engines/EngineInterface.php, Engines/BrowserEngine.php
│   │   ├── ReaderControls/         (M05)
│   │   ├── ResumeReading/          (M06)
│   │   ├── TableOfContents/        (M07)
│   │   ├── HighlightShare/         (M08)
│   │   ├── EndOfArticle/           (M09)
│   │   ├── Insights/               (M10)
│   │   └── ReaderLibrary/          (M11)
│   └── Support/                   # helpers (Arr, Html, Lang registry)
├── src/                           # JS/React sources (built by @wordpress/scripts)
│   ├── admin/                     # React admin app
│   ├── runtime/                   # tiny shared frontend runtime (event bus, content detection, storage)
│   └── modules/<id>/              # per-module frontend entry
├── build/                         # compiled assets (shipped)
├── blocks/                        # block.json per block
├── languages/
└── docs/
```

Namespace changes from `FlowRead\Addons\*` to `FlowRead\Modules\*` in 1.1.0. Keep `class_alias` shims for one minor version if any third party referenced the old classes.

---

## 2. Module contract

```php
namespace FlowRead\Core;

abstract class Module {
    abstract public function id(): string;          // 'reading-progress'
    abstract public function label(): string;       // translatable
    public function description(): string { return ''; }
    public function group(): string { return 'reading'; }   // reading | listening | navigation | engagement | insights | editor
    public function default_enabled(): bool { return false; }
    public function requires(): array { return []; }        // other module ids

    /** Field definitions; Pro extends via `flowread_module_schema`. */
    abstract public function schema(): array;

    /** Register hooks. Called ONLY when the module is enabled. */
    abstract public function boot(): void;

    /** Frontend config passed to JS; Pro extends via `flowread_frontend_config`. */
    public function frontend_config(): array { return []; }

    /** Default display rules (overridable per module). */
    public function display_defaults(): array { return [ 'post_types' => [ 'post' ], 'contexts' => [ 'singular' ] ]; }

    // Helpers available to every module
    final public function settings(): array { /* Settings::get( $this->id() ) */ }
    final public function should_render(): bool { /* Context::check( $this ) */ }
}
```

`ModuleRegistry`:

1. Registers the core modules.
2. Fires `do_action( 'flowread_register_modules', $registry )` so Pro or third parties can `$registry->add( new MyModule() )`.
3. Reads `flowread_modules` (enable map) and calls `boot()` on enabled modules only.

### 2.1 Schema field shape

```php
[
  'key'      => 'height',
  'type'     => 'number',            // toggle|select|multiselect|number|range|color|text|textarea|post_types|display_rules|repeater
  'label'    => __( 'Height', 'flowread' ),
  'section'  => 'style',             // general | display | style | advanced
  'default'  => 4,
  'min'      => 1, 'max' => 20, 'unit' => 'px',
  'options'  => [],                  // for select types
  'show_if'  => [ 'style' => 'gradient' ],  // conditional visibility
  'tier'     => 'free',              // Pro fields set 'pro' and are added ONLY by the Pro plugin
]
```

`Settings::sanitize()` derives sanitisation from `type`/`min`/`max`/`options`, so modules never hand-write `$_POST` handling again. This also fixes audit B-01 and B-16 structurally.

---

## 3. Request lifecycle

```
plugins_loaded → Plugin::boot()
  ├─ Installer::maybe_upgrade()          (compare flowread_db_version)
  ├─ ModuleRegistry::register_core()
  ├─ do_action('flowread_register_modules')   ← Pro adds modules here
  └─ boot enabled modules
init        → blocks, shortcodes, REST routes
wp          → Context resolves current request once (post id, type, context, overrides)
wp_enqueue_scripts → Assets: runtime + chunks ONLY for modules whose should_render() is true
                      + window.flowread = { modules: { id: frontend_config } }
the_content → modules that inject markup (guarded: main query, in loop, not feed)
wp_footer   → fixed UI (progress bar, toolbar, toasts)
```

---

## 4. Extension points (hooks contract)

Stable public API. Pro relies on it; changes need a deprecation cycle.

| Hook | Type | Purpose |
|---|---|---|
| `flowread_loaded` | action | Core ready (exists today). |
| `flowread_register_modules` | action(`$registry`) | Add modules. |
| `flowread_module_schema` | filter(`$fields`, `$module_id`) | Add or modify settings fields. |
| `flowread_module_defaults` | filter(`$defaults`, `$module_id`) | Change defaults. |
| `flowread_frontend_config` | filter(`$config`, `$module_id`) | Add JS config. |
| `flowread_should_render` | filter(`$bool`, `$module_id`, `$context`) | Custom display rules (Pro: country/device/schedule rules). |
| `flowread_render_{module}` | filter(`$html`, `$args`) | Change markup. |
| `flowread_reading_time` | filter(`$minutes`, `$post_id`, `$stats`) | Adjust time (Pro: pace-aware). |
| `flowread_text_stats` | filter(`$stats`, `$post_id`) | Word/char/image counts. |
| `flowread_tts_engines` | filter(`$engines`) | Register TTS engines (Pro: cloud engines). |
| `flowread_share_networks` | filter(`$networks`) | Share targets. |
| `flowread_track_event` | action(`$event`) | Fired per stored analytics event. |
| `flowread_admin_pages` | filter(`$pages`) | Add admin screens (Pro: reports). |
| `flowread_rest_stats_response` | filter | Extend stats API. |

JS side: `window.flowread.hooks` uses `@wordpress/hooks` in admin (`flowread.admin.fields`, `flowread.admin.preview.{module}`) and a tiny event bus on the frontend (`flowread:progress`, `flowread:milestone`, `flowread:complete`, `flowread:audio`).

---

## 5. Migration from 1.0.4

`Migration_1_1_0` runs once when `flowread_db_version` is missing.

| Old option | New option | Mapping notes |
|---|---|---|
| `flowread_reading_bar` | `flowread_mod_reading-progress` | `display_position` → `position` (`fixed-top` → `top`); `post_types` → `display.post_types`; empty `post_types` → `['post']` + contexts `['singular']`; enable module if `display_position` was set. |
| `flowread_article_read_time` | `flowread_mod_reading-time` | `words_per_minute` clamp ≥ 1 → `wpm`; `before_text`/`after_text` → `template` = `"{before}{time}{after}"`; `display_location` → `display.contexts`; enable if `post_types` and `display_location` were non-empty. |
| `flowread_dwc_backend` + `flowread_dwc_frontend` | `flowread_mod_word-counter` | Nested under `editor` and `frontend` sections; enable if editor `post_types` non-empty or frontend `selectors` set. |
| `flowread_voicecraft` | `flowread_mod_voice-narrator` | Keep `position`, `player_label`, `accent_color`, `post_types`; `language` → default voice language; engine set to `browser`. Existing MP3 meta stays valid; the player keeps serving it. |

Old keys are deleted after a successful migration. A backup copy goes to `flowread_legacy_backup` (autoload no), removed in 1.3.0.

---

## 6. Data model

### 6.1 Options

| Key | Autoload | Content |
|---|---|---|
| `flowread_db_version` | yes | e.g. `1.1.0` |
| `flowread_modules` | yes | `{ "reading-progress": true, "reading-time": true, ... }` |
| `flowread_general` | yes | Global settings: content selector, default display rules, delete-data-on-uninstall, analytics consent mode |
| `flowread_mod_{id}` | yes for frontend modules, no for admin-only | Module settings (schema-validated) |
| `flowread_install` | no | `{ installed_at, first_version, migrated_from }` |
| `flowread_legacy_backup` | no | Temporary, see §5 |

### 6.2 Post meta

| Key | Type | Writer | Notes |
|---|---|---|---|
| `_flowread_stats` | array | `TextAnalyzer` on `save_post` | `{ words, chars, images, lang, minutes, hash, v }`. `hash` = md5 of content, so the value is recomputed only on change. Also used for list columns and REST. |
| `_flowread_overrides` | array | Post overrides panel | `{ disabled: ["reading-progress"], reading_time_minutes: null, tts_lang: "bn" }` |
| `_flowread_voice` | array | Voice Narrator | Replaces the 5 old keys: `{ attachment_id, engine, voice_id, lang, duration, generated_at, text_hash }`. Old keys are read as fallback until migrated lazily. |
| `_flowread_toc` | array | TOC (cache) | Parsed headings `{ id, level, text }[]` + hash |

All meta keys are registered with `register_post_meta( ..., show_in_rest => true, auth_callback )` where the editor needs them.

### 6.3 Custom tables (created when Insights / Reader Library is first enabled)

Created via `dbDelta` in `Installer`. All use `$wpdb->prefix` and `utf8mb4`.

#### `{prefix}flowread_events` — raw events (short retention)

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT PK | |
| `post_id` | BIGINT UNSIGNED | |
| `event` | VARCHAR(24) | `view`, `depth`, `complete`, `audio_play`, `audio_complete`, `share`, `toc_click`, `cta_click`, `next_click` |
| `value` | SMALLINT UNSIGNED | depth % / seconds / network id |
| `visitor` | BINARY(8) | truncated SHA-256 of (IP + UA + daily salt). Not reversible, rotates daily. |
| `user_id` | BIGINT UNSIGNED NULL | only for logged-in users and only if the site enables it |
| `country` | CHAR(2) NULL | **Pro Geo** only; filled from CDN header / GeoIP |
| `device` | TINYINT UNSIGNED | 1 desktop, 2 tablet, 3 mobile |
| `created_at` | DATETIME | UTC |

Indexes: `KEY post_time (post_id, created_at)`, `KEY time (created_at)`. Retention: free 30 days (daily cron prune), Pro configurable.

#### `{prefix}flowread_stats_daily` — aggregates (kept)

| Column | Type |
|---|---|
| `post_id` | BIGINT UNSIGNED |
| `day` | DATE |
| `views` | INT UNSIGNED |
| `readers_25`, `readers_50`, `readers_75` | INT UNSIGNED |
| `completions` | INT UNSIGNED |
| `read_seconds` | BIGINT UNSIGNED (sum of active reading time) |
| `audio_plays`, `audio_completions` | INT UNSIGNED |
| `shares` | INT UNSIGNED |

PK `(post_id, day)`, KEY `(day)`. Filled by an hourly cron that rolls up `flowread_events`.

#### `{prefix}flowread_reads` — per-user reading state (Reader Library)

| Column | Type | Notes |
|---|---|---|
| `user_id` | BIGINT UNSIGNED | |
| `post_id` | BIGINT UNSIGNED | |
| `progress` | TINYINT UNSIGNED | 0–100 |
| `anchor` | VARCHAR(64) NULL | heading/paragraph anchor for resume |
| `status` | TINYINT | 0 reading, 1 completed |
| `bookmarked` | TINYINT(1) | |
| `first_read_at`, `last_read_at`, `completed_at` | DATETIME NULL | |

PK `(user_id, post_id)`, KEY `(user_id, last_read_at)`, KEY `(user_id, bookmarked)`.

Guests: resume position and bookmarks live in `localStorage` only (no DB row).

#### Pro-only tables (created by the Pro plugin, documented here to reserve names)

| Table | Purpose |
|---|---|
| `{prefix}flowread_section_daily` | `(post_id, day, section_idx)` → views, exits, dwell seconds. Feeds the heatmap and abandonment report. |
| `{prefix}flowread_collections` | User reading collections `(id, user_id, name, slug, is_public)` + relation via `flowread_reads.collection_id`. |
| `{prefix}flowread_achievements` | `(user_id, badge, earned_at, meta)` for gamification. |
| `{prefix}flowread_geo_daily` | `(post_id, day, country)` → views, completions. |

### 6.4 Files

`uploads/flowread/audio/{post_id}/{hash}.mp3`, registered as an **attachment** (post_parent = post) so it is backed up, offloaded to CDN by media plugins, and removed with the post. Only engines that produce files (Pro cloud engines) write here; the free browser engine writes nothing.

---

## 7. REST API (namespace `flowread/v1`)

| Route | Method | Permission | Purpose |
|---|---|---|---|
| `/modules` | GET, POST | `manage_options` | List modules + toggle enable |
| `/settings/{module}` | GET, POST | `manage_options` | Read/write module settings (schema-validated) |
| `/settings/export`, `/settings/import` | GET / POST | `manage_options` | JSON backup |
| `/posts/{id}/stats` | GET | `edit_post` | Text stats + reading stats |
| `/track` | POST | public, nonce-less, rate-limited, `sendBeacon` | Batched analytics events |
| `/me/reads` | GET, POST, DELETE | logged-in | Reader Library (progress, bookmarks) |
| `/insights/summary`, `/insights/posts` | GET | `edit_others_posts` | Dashboard data |

The public `/track` endpoint accepts a strictly validated payload, caps events per request, applies an IP-hash-based transient rate limit, and ignores bots (UA list + `navigator.webdriver` flag from the client).

---

## 8. Admin app

- One top-level menu **FlowRead** with sub-pages: **Dashboard**, **Modules**, **Insights** (when M10 is on), **Settings** (global), **Tools** (import/export, reset, system info), **Help**.
- React (`@wordpress/components`, `@wordpress/data` store `flowread/settings`), mounted per page. Schemas come from PHP via `wp_add_inline_script`; Pro fields appear automatically because they are part of the schema.
- Live preview components per visual module (progress bar, read-time badge, player, toolbar).
- Detailed UI spec: [05 §A](05-feature-specs-and-use-cases.md#a-admin-panel-redesign).

---

## 9. Frontend runtime

- `runtime.js` (~3 KB): content-container detection (configured selector → `[data-flowread-content]` marker added via `the_content` → common theme selectors), scroll observer (single `requestAnimationFrame` loop shared by modules), storage wrapper (localStorage with try/catch), event bus, beacon queue.
- Each module entry subscribes to the runtime instead of attaching its own scroll listeners.
- CSS uses custom properties (`--flowread-accent`, `--flowread-bar-height`, …) set from settings in one inline `<style>` block, so styling needs no per-element inline CSS.

---

## 10. Quality gates

- PHPCS `WordPress-Extra` + `WordPress-Docs`, PHPStan (szepeviktor/phpstan-wordpress) level 5.
- Plugin Check (PCP) clean.
- Unit tests for `TextAnalyzer`, `Settings::sanitize`, `Context`, migrations (WP PHPUnit).
- E2E smoke (Playwright via `@wordpress/e2e-test-utils-playwright`): enable module → visit post → element present.
