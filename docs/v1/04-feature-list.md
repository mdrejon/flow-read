# 04 — Complete Feature List (Free + Pro)

| | |
|---|---|
| Doc version | 1.0 |
| Related | [05-feature-specs-and-use-cases.md](05-feature-specs-and-use-cases.md) · [06-free-workflow.md](06-free-workflow.md) · [07-pro-workflow.md](07-pro-workflow.md) |

Legend. **Status:** ✅ shipped · 🟡 exists, needs rework · 🔨 in progress · 🆕 planned. **Field key** = key in the module's settings schema (`flowread_mod_{id}`).

---

## 1. Module overview

| ID | Module (public name) | Module id | Group | Free status | Target free release | Pro add-on |
|---|---|---|---|---|---|---|
| — | Core (Dashboard, Modules, Display Rules, Overrides, Tools) | `core` | — | 🆕 | 1.1.0 | Pro license, Geo rules |
| M01 | Reading Progress Bar | `reading-progress` | reading | 🟡 | 1.2.0 | Progress Pro |
| M02 | Reading Time & Word Count | `reading-time` | reading | 🟡 | 1.2.0 | Pace-Aware Time |
| M03 | Editor Word Counter | `word-counter` | editor | 🟡 | 1.2.0 | Editorial Rules |
| M04 | Listen – Voice Narrator | `voice-narrator` | listening | 🔨 | 1.3.0 | Premium Voices |
| M05 | Reader Controls | `reader-controls` | reading | 🆕 | 1.4.0 | Reading Themes Pro |
| M06 | Resume Reading | `resume-reading` | reading | 🆕 | 1.4.0 | Cross-device Sync |
| M07 | Table of Contents & Section Map | `toc` | navigation | 🆕 | 1.5.0 | Section Map Pro |
| M08 | Highlight & Share | `highlight-share` | engagement | 🆕 | 1.6.0 | Quote Cards & Notes |
| M09 | End-of-Article | `end-of-article` | engagement | 🆕 | 1.7.0 | Smart Recirculation |
| M10 | Reading Insights | `insights` | insights | 🆕 | 1.8.0 | Insights Pro + Geo |
| M11 | Reader Library | `reader-library` | engagement | 🆕 | 1.9.0 | Gamification & Collections |

---

## 2. Free features and fields

### Core (shared by all modules)

| Feature | Fields |
|---|---|
| Module manager | `flowread_modules.{id}` toggle |
| Global content selector | `general.content_selector` (text, default auto) |
| Default display rules | `general.display.post_types` (post types), `general.display.contexts` (singular / front page / blog home / archive / search), `general.display.exclude_ids` (IDs), `general.display.devices` (desktop / tablet / mobile) |
| Per-module display rules | Each visual module has `display` (same shape) with "Use global rules" toggle `display.inherit` |
| Per-post override | Editor sidebar "FlowRead": disable modules for this post; custom reading time; TTS language |
| Tools | Export JSON, Import JSON, Reset module, Reset all |
| Data & privacy | `general.delete_on_uninstall` (toggle), `general.respect_dnt` (toggle) |
| Integrations | Block, shortcode and template tag per visual module |

### M01 Reading Progress Bar

| Section | Field key | Type | Default | Options / range |
|---|---|---|---|---|
| General | `type` | select | `bar` | `bar` (horizontal); vertical side bar is Pro |
| General | `position` | select | `top` | `top`, `bottom` |
| General | `measure` | select | `content` | `content` (article only), `page` (whole document) |
| General | `offset_top` | number | 0 | 0–200 px (sit below a sticky header) |
| Style | `height` | range | 4 | 1–20 px |
| Style | `style` | select | `solid` | `solid`, `gradient` |
| Style | `color` | color | `#2271b1` | — |
| Style | `color_end` | color | `#72aee6` | shown if gradient |
| Style | `track_color` | color | `transparent` | — |
| Style | `rounded` | toggle | off | — |
| Extras | `show_percentage` | toggle | off | small % label at bar end |
| Extras | `milestones` | toggle | off | toast at 25/50/75/100 % |
| Extras | `milestone_text_{25,50,75,100}` | text | translatable defaults | — |
| Display | `display` | display_rules | singular posts | — |

### M02 Reading Time & Word Count

| Section | Field key | Type | Default | Notes |
|---|---|---|---|---|
| Calculation | `wpm` | number | 200 | ≥ 1 (server-enforced) |
| Calculation | `wpm_by_language` | repeater | built-in table | e.g. `bn` 180, `hi` 180, `ar` 180; CJK uses `cpm` (characters/min) 400 |
| Calculation | `count_images` | toggle | off | +12 s first image, decreasing to 3 s (Medium-style) |
| Calculation | `include_comments` | toggle | off | — |
| Calculation | `rounding` | select | `up` | `up`, `nearest`, `half` |
| Calculation | `less_than_one_label` | text | "Less than a minute" | — |
| Output | `template` | text | `{time} min read` | tokens `{time}`, `{words}`, `{chars}` |
| Output | `show_words` | toggle | off | adds "· 1,240 words" |
| Output | `icon` | select | `clock` | `none`, `clock`, `book`, `eye` |
| Placement | `auto_insert` | select | `before_content` | `before_content`, `after_content`, `before_title` (via `the_title` in loop, opt-in), `none` (manual) |
| Placement | `show_on_archives` | toggle | off | badge in archive/home loops |
| Style | `style_preset` | select | `pill` | `plain`, `pill`, `boxed` |
| Style | `font_size`, `text_color`, `bg_color`, `radius` | number/color | theme-friendly | — |
| Admin | `admin_column` | toggle | on | "Read time" column, sortable |
| Display | `display` | display_rules | singular posts | — |
| Manual | block `flowread/reading-time`, shortcode `[flowread_reading_time]`, `flowread_reading_time( $post_id )` | — | — | — |

### M03 Editor Word Counter

| Section | Field key | Type | Default |
|---|---|---|---|
| Editor | `editor.post_types` | post_types | `post` |
| Editor | `editor.min_words`, `editor.max_words` | number | 0 (off) |
| Editor | `editor.enforce` | select | `warn` — `off`, `warn`, `block_publish` |
| Editor | `editor.show` | multiselect | words, characters, reading time |
| Editor | `editor.display_mode` | select | `inline` — `inline`, `floating` |
| Editor | `editor.floating_position` | select | `bottom-right` |
| Editor | `editor.exclude` | multiselect | shortcodes, numbers |
| Editor | `editor.list_column` | toggle | on |
| Frontend | `frontend.selectors` | textarea | empty (off) |
| Frontend | `frontend.min_words`, `frontend.max_words`, `frontend.enforce` | number/select | 0 / `warn` |
| Frontend | `frontend.display_mode`, `frontend.floating_position` | select | `inline` |
| Style | `ui.bg_color`, `ui.text_color`, `ui.progress_color`, `ui.track_color`, `ui.font_size` | color/number | current defaults |

### M04 Listen – Voice Narrator

| Section | Field key | Type | Default | Notes |
|---|---|---|---|---|
| Engine | `engine` | select | `browser` | Free: `browser` (Web Speech API). Pro adds cloud engines. |
| Voice | `default_lang` | select | site locale | Full language registry incl. `bn` |
| Voice | `prefer_gender` | select | `any` | `any`, `female`, `male` (best-effort for browser voices) |
| Voice | `rate` | range | 1.0 | 0.5–2.0 |
| Voice | `allow_reader_voice_choice` | toggle | on | Reader can pick voice/speed |
| Player | `position` | select | `before_content` | `before_content`, `after_content`, `manual` |
| Player | `label` | text | "Listen to this article" | — |
| Player | `show_duration` | toggle | on | estimated from words ÷ speech rate |
| Player | `skin` | select | `minimal` | `minimal`, `compact` |
| Player | `accent_color` | color | `#2271b1` | — |
| Player | `sticky_mini_player` | toggle | on | Mini player on scroll |
| Reading | `highlight_current` | toggle | on | highlight sentence being spoken |
| Reading | `skip_selectors` | textarea | `figure figcaption, pre, code, .no-tts` | content to skip |
| Reading | `read_title` | toggle | on | — |
| Display | `display` | display_rules | singular posts | — |
| Manual | block `flowread/listen`, shortcode `[flowread_listen]` | — | — | Legacy `[flowread_voice_player]` kept |

### M05 Reader Controls

| Field key | Type | Default | Notes |
|---|---|---|---|
| `trigger` | select | `floating_button` | `floating_button`, `inline_bar`, `manual` |
| `button_position` | select | `bottom-right` | 4 corners |
| `controls` | multiselect | font size, theme, line height, width | Also: font family (system serif / sans / dyslexia-friendly system stack), letter spacing |
| `themes` | multiselect | light, sepia, dark | + `auto` (follows `prefers-color-scheme`) |
| `font_size_steps` | number | 5 | 3–7 steps |
| `remember` | toggle | on | localStorage |
| `focus_mode` | toggle | on | hides sidebars/header via body class |
| `scope_selector` | text | content container | — |
| `display` | display_rules | singular | — |

### M06 Resume Reading

| Field key | Type | Default |
|---|---|---|
| `min_progress` | number | 10 % (don't offer resume below) |
| `max_progress` | number | 95 % (treat as finished) |
| `prompt_style` | select | `toast` — `toast`, `banner`, `auto_scroll` |
| `prompt_text` | text | "Continue where you left off?" |
| `expire_days` | number | 30 |
| `continue_reading_widget` | toggle | off — "Continue reading" block listing unfinished posts (localStorage, guests) |

### M07 Table of Contents & Section Map

| Field key | Type | Default |
|---|---|---|
| `auto_insert` | select | `before_first_heading` — `before_content`, `before_first_heading`, `none` |
| `min_headings` | number | 3 |
| `levels` | multiselect | H2, H3 |
| `title` | text | "Contents" |
| `collapsible` | toggle | on |
| `numbering` | select | `none` — `none`, `decimal`, `nested` |
| `highlight_active` | toggle | on (scroll-spy) |
| `smooth_scroll` + `scroll_offset` | toggle + number | on / 80 px |
| `floating_map` | toggle | off — slim side rail with section progress dots (desktop) |
| `exclude_selectors` | text | `.no-toc` |
| Manual | block `flowread/toc`, shortcode `[flowread_toc]` | — |

### M08 Highlight & Share

| Field key | Type | Default |
|---|---|---|
| `networks` | multiselect | X, Facebook, LinkedIn, WhatsApp, Telegram, Copy |
| `min_chars` / `max_chars` | number | 10 / 280 |
| `append` | select | `link` — `none`, `link`, `link_and_title` |
| `text_fragment_links` | toggle | on — shared URL scrolls to the quote (`#:~:text=`) |
| `ui_style` | select | `dark` — `dark`, `light`, `accent` |
| `display` | display_rules | singular |

### M09 End-of-Article

| Block | Field key | Type | Default |
|---|---|---|---|
| Completion message | `complete.enabled`, `complete.text` | toggle, text | off |
| Next post | `next.enabled`, `next.source` | toggle, select | on, `same_category` — `same_category`, `same_tag`, `newest`, `previous_by_date` |
| Next post | `next.style` | select | `card` — `card`, `bar`, `slide_in` |
| Related | `related.enabled`, `related.count`, `related.by` | toggle, number, select | on, 3, `taxonomy` |
| CTA | `cta.enabled`, `cta.heading`, `cta.text`, `cta.button_label`, `cta.url` | — | off |
| Display | `display` | display_rules | singular posts |

### M10 Reading Insights

| Field key | Type | Default |
|---|---|---|
| `track_logged_in` | toggle | off (exclude admins/editors by default) |
| `exclude_roles` | multiselect | administrator, editor |
| `respect_dnt` | toggle | on |
| `retention_days` | number | 30 (raw events; aggregates kept) |
| `dashboard_widget` | toggle | on |
| `post_list_columns` | toggle | on — "Read %" and "Completion" |

Free reports: overview (views, avg read depth, completion rate, avg reading time, audio plays) for 7/30 days; top posts by completion; per-post panel in the editor.

### M11 Reader Library (logged-in readers)

| Field key | Type | Default |
|---|---|---|
| `bookmarks` | toggle | on — "Save" button on posts |
| `history` | toggle | on — tracks reading progress for logged-in users |
| `library_page` | page select | none — page that renders `[flowread_library]` |
| `guest_mode` | select | `local` — `local` (localStorage), `login_prompt` |
| `button_position` | select | `with_read_time` |

---

## 3. Pro feature catalogue (planned)

Pro is a separate plugin (`flowread-pro`). Nothing below appears in the free plugin until Pro is launched; see [07-pro-workflow.md](07-pro-workflow.md). Each item notes **why it is meaningful**: it adds depth, automation, scale or insight, never a removed free capability.

### Core Pro

| Feature | Value |
|---|---|
| License & updates (Appsero) | Required for Pro |
| **Geo & country display rules** | Show/hide any module or CTA by reader country/region (CDN header or GeoIP) |
| Schedule rules | Enable modules by date range or time of day |
| Role/membership rules | Show only to logged-in, specific roles, or membership levels |
| White-label | Hide FlowRead branding in reader UI |
| Multisite network settings | Push settings to subsites |

### M01 Progress Pro
Vertical side bar, circular indicator with % and back-to-top, multiple bars (per section), animated/striped styles, per-post-type styles, custom milestone actions (confetti, badges, CTA at 75 %).

### M02 Pace-Aware Time
Personal pace: learns each reader's actual speed (from Insights) and shows "≈ 6 min for you"; time-left-while-reading badge; per-category WPM; video/audio embed time; schema.org `timeRequired` output.

### M03 Editorial Rules
Per-role/per-post-type limits; heading/paragraph/sentence-length readability checks; keyword density hints; title/excerpt length limits; "content checklist" gate before publish; frontend-form integrations (CF7, WPForms, Gravity Forms, WooCommerce reviews).

### M04 Premium Voices
Cloud neural engines with the owner's key (Google Cloud TTS, Azure, OpenAI, ElevenLabs, Amazon Polly); MP3 generation in background jobs; auto-generate on publish/update; bulk generation for old posts; multi-voice (quote vs body); pronunciation dictionary; **per-country/language voice mapping**; download button; podcast RSS feed of articles; audio analytics (listen-through rate).

### M05 Reading Themes Pro
Custom theme builder (colours, fonts incl. Google Fonts locally hosted), dyslexia font (bundled OpenDyslexic), reading ruler/line focus, bionic-style emphasis, translate button, print-friendly/PDF export.

### M06 Cross-device Sync
Resume position synced for logged-in users across devices; "Continue reading" email reminders; resume in audio position.

### M07 Section Map Pro
Floating mini-map with per-section **read status** and estimated time per section; sticky TOC on mobile (bottom sheet); per-section share links; section completion analytics (feeds heatmap).

### M08 Quote Cards & Notes
Auto-generated image quote cards (Open Graph image per quote), private reader notes and highlights (saved to Library), "most highlighted" passages shown to everyone (Medium-style), click-to-tweet blocks.

### M09 Smart Recirculation
Infinite next-post scroll, A/B testing of CTAs, AI/semantic related posts, exit-intent CTA, per-category CTA rules, **country-specific CTAs**, conversion tracking.

### M10 Insights Pro
Reading-depth heatmap per section, scroll abandonment point, attention time, cohort/retention (returning readers who finish), author and category reports, **geo report (country/region)**, device/source breakdown, real-time view, CSV export, scheduled email reports, GA4/Matomo event forwarding.

### M11 Gamification & Collections
Reading streaks, badges, goals ("read 10 articles this month"), leaderboards, points integration (GamiPress/myCred), public/private collections, follow authors/topics, weekly digest email, reader profile page.

### New Pro-only modules (later)
- **TL;DR / AI Summary**: generated summary box with the owner's API key.
- **Reader Polls & Reactions**: end-of-article feedback ("Was this helpful?").
- **Paragraph Comments**: inline discussion anchored to paragraphs.
- **In-content Quiz**: section check questions for eLearning.

---

## 4. Country & language feature map

| Capability | Free | Pro |
|---|---|---|
| Unicode word counting (Bangla, Hindi, Arabic, Cyrillic…) | ✅ | — |
| Character-based time for CJK/Thai | ✅ | — |
| Per-language WPM table | ✅ | Per-category/per-reader pace |
| Localised numbers/dates (`number_format_i18n`, locale digits e.g. ৫ মিনিট) | ✅ | — |
| RTL layouts for all UI | ✅ | — |
| TTS in reader's language (browser voices) | ✅ | Cloud voices per language/country |
| Country display rules | — | ✅ |
| Country analytics | — | ✅ |
| Country-specific CTAs/next-post | — | ✅ |
| Regional privacy presets (EU consent mode) | Basic DNT respect | ✅ consent-plugin integrations (Complianz, CookieYes) |

## 5. Statistics & tracking map

| Signal | Free (M10) | Pro (Insights Pro) |
|---|---|---|
| Views, read depth 25/50/75/100 | ✅ | ✅ |
| Completion rate, avg reading time | ✅ | ✅ |
| Audio plays / completions | ✅ | listen-through curve |
| Share & TOC & CTA clicks | ✅ counts | per-network, per-CTA conversion |
| Section heatmap / abandonment | — | ✅ |
| Reader retention / cohorts | — | ✅ |
| Country / device / source | device only | ✅ all |
| Per-user history (logged-in) | ✅ via Reader Library | ✅ reports per user |
| Export / email reports / GA4 forwarding | — | ✅ |
