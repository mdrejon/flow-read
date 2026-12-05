# 01 — Product Requirements Document (PRD)

| | |
|---|---|
| Product | FlowRead – Smart Reading Experience for Websites |
| Doc version | 1.0 |
| Plugin baseline | 1.0.4 |
| Date | 2026-12-01 |
| Source research | [../plugins-research.rtf](../plugins-research.rtf) (MVP research) |
| Related | [04-feature-list.md](04-feature-list.md) · [05-feature-specs-and-use-cases.md](05-feature-specs-and-use-cases.md) · [06-free-workflow.md](06-free-workflow.md) · [07-pro-workflow.md](07-pro-workflow.md) |

---

## 1. Vision

FlowRead turns any WordPress site into a **reading platform**: every tool a reader needs to read, listen, navigate, resume and share long-form content, plus the insights a publisher needs to understand how content is actually read.

> One plugin, modular: switch on only what you need. Every module is useful for free. Pro deepens each module; it never unlocks something the free version pretends to have.

## 2. Problem

| Who | Pain today |
|---|---|
| Readers | Long articles feel endless; no idea how long they will take; lose their place; can't adjust text size/contrast; can't listen on the go. |
| Publishers / bloggers | Need 4–8 separate plugins (read time, progress bar, TOC, TTS, share, analytics) that each add CSS/JS, clash visually and have separate settings. |
| Publishers in non-English markets | Reading-time plugins count words with ASCII rules, so Bangla, Hindi, Arabic or CJK content shows wrong or zero time; TTS plugins skip their languages. |
| Editors / content teams | No word-limit enforcement or content-length guidance inside the editor. |
| Site owners | Pageview analytics tell you a post was opened, not whether it was **read**. |

## 3. Target users

| Segment | Primary jobs |
|---|---|
| Bloggers & creators | Better reading UX with zero configuration. |
| News & magazine sites | Engagement, completion and recirculation (next/related post), audio articles. |
| eLearning / documentation | Section navigation, resume reading, progress, accessibility. |
| Multi-author / UGC sites | Word limits on posts and frontend submissions. |
| Regional-language publishers (BD, IN, MENA, SEA) | Correct counting, local-language TTS, local formats. |

## 4. Goals and success metrics

| Goal | Metric | Target (12 months after 1.1.0) |
|---|---|---|
| Become the "all-in-one reading" plugin on WP.org | Active installs | 5,000+ |
| Quality perception | WP.org rating | ≥ 4.7 with ≥ 30 reviews |
| Performance credibility | Frontend payload with 3 modules on | ≤ 15 KB JS + 6 KB CSS gzipped, no jQuery on frontend |
| Engagement value for owners | Sites with Insights module on | ≥ 25% of active installs |
| Pro readiness | Modules with a documented Pro extension point | 100% |

## 5. Product principles

1. **Modular.** Each feature is a module with an on/off switch. A disabled module loads zero PHP hooks and zero assets.
2. **Free is complete.** Each free module solves its job fully for a typical blog. Pro adds depth, scale, automation and insight.
3. **No Pro noise now.** Until Pro launches, the free plugin shows **no** upsells, locked toggles or "Pro" badges.
4. **Pro-ready architecture.** Every module exposes a settings schema, a frontend config and hooks so a separate Pro plugin can extend it without touching free code (see [03](03-architecture-and-data-model.md)).
5. **WordPress-native.** Settings API/REST, blocks + shortcodes + template tags, `@wordpress/components` admin UI, i18n everywhere, WP.org guidelines respected.
6. **Language-first.** Unicode-correct counting and language-aware reading speeds from day one.
7. **Privacy by default.** First-party data, no third-party calls without explicit, documented opt-in; no PII in analytics.
8. **Performance budget.** Conditional loading, vanilla JS, `defer`, no layout shift.

## 6. Scope

### 6.1 Free — in scope (v1.x line)

Modules shipped by 1.9.0 (details: [04-feature-list.md](04-feature-list.md)):

| # | Module | Status |
|---|---|---|
| M01 | Reading Progress Bar (+ milestones) | Exists → harden |
| M02 | Reading Time & Word Count | Exists → harden |
| M03 | Editor Word Counter (Dynamic Word Counter) | Exists → harden |
| M04 | Listen – Voice Narrator | In progress → rework |
| M05 | Reader Controls (font size, theme, width, line height) | New |
| M06 | Resume Reading | New |
| M07 | Table of Contents & Section Map | New |
| M08 | Highlight & Share | New |
| M09 | End-of-Article (next post, related, CTA) | New |
| M10 | Reading Insights (basic first-party analytics) | New |
| M11 | Reader Library (bookmarks & history, logged-in users) | New |
| — | Core: admin dashboard, module manager, global display rules, import/export, per-post overrides | New |

### 6.2 Pro — planned, separate plugin (v2.0+)

Per-module depth listed in [04 §3](04-feature-list.md#3-pro-feature-catalogue-planned) and sequenced in [07](07-pro-workflow.md). Cross-cutting Pro pillars:

- **Insights Pro:** heatmaps, scroll abandonment, cohorts, retention, exports, email reports.
- **Geo & Country:** reader country stats, country/region display rules, country-specific CTAs, regional compliance presets.
- **Reader Accounts Pro:** streaks, badges, goals, collections, digest emails.
- **Premium voices:** cloud neural voices, bulk generation, podcast RSS, multi-language audio.

### 6.3 Out of scope (v1)

- Hosting audio on our own servers or offering our own SaaS.
- AI summarisation (TL;DR) in free; it is a candidate for Pro because it needs an API key or credits.
- Comments on paragraphs (high moderation cost; revisit after 2.0).
- Quizzes/polls inside content (overlap with form plugins; revisit after 2.0).

## 7. Functional requirements (summary)

Full specs: [05-feature-specs-and-use-cases.md](05-feature-specs-and-use-cases.md).

| ID | Requirement | Priority |
|---|---|---|
| FR-CORE-1 | Admin dashboard lists all modules with enable toggles, status and a "Configure" link. | Must |
| FR-CORE-2 | Each module has its own settings screen generated from a schema, with live preview where visual. | Must |
| FR-CORE-3 | Global **display rules** (post types, singular/front/archive, exclude IDs, device) reusable by every module. | Must |
| FR-CORE-4 | Per-post override panel in the editor sidebar: disable any module for that post. | Must |
| FR-CORE-5 | Settings import/export (JSON) and reset to defaults per module. | Should |
| FR-CORE-6 | Install, upgrade (migrations) and uninstall (opt-in data removal). | Must |
| FR-CORE-7 | Every visual module available as block, shortcode and PHP template tag. | Must |
| FR-TEXT-1 | Unicode-aware word count; character-based estimate for CJK/Thai; per-language WPM table. | Must |
| FR-A11Y-1 | All frontend UI keyboard-operable, ARIA-labelled, respects `prefers-reduced-motion` and `prefers-color-scheme`, RTL-ready. | Must |
| FR-PERF-1 | Disabled or non-applicable modules enqueue nothing; no jQuery on the frontend. | Must |
| FR-PRIV-1 | No external request without the admin explicitly enabling that engine/service; all documented in the readme. | Must |
| FR-EXT-1 | Public hooks: `flowread_register_modules`, `flowread_module_schema`, `flowread_frontend_config`, `flowread_render_{module}` etc. (catalogue in [03 §4](03-architecture-and-data-model.md#4-extension-points-hooks-contract)). | Must |

## 8. Non-functional requirements

| Area | Requirement |
|---|---|
| Compatibility | WP ≥ 6.3, PHP ≥ 7.4 (test 7.4–8.4), Classic + Block themes, Gutenberg + Classic editor, Elementor/Divi content areas via selector setting. |
| Performance | Lighthouse delta ≤ 2 points with all free frontend modules enabled. DB writes from analytics batched (≤ 1 request per page view via `sendBeacon`). |
| Security | Nonces + capability checks on every write; REST routes with `permission_callback`; escape late; sanitise from schema. |
| i18n | All strings translatable; `_n()` for plurals; JS via `wp_set_script_translations`. Ship `bn_BD` translation first. |
| Quality | PHPCS (WordPress-Extra), PHPStan level 5, Plugin Check (PCP) clean before each release. |

## 9. Key decisions

| ID | Decision | Rationale |
|---|---|---|
| D-1 | Free and Pro are **two plugins** (`flow-read` on WP.org, `flowread-pro` sold separately). Pro hooks into free. | WP.org Guideline 5 forbids locked features in hosted code. |
| D-2 | **Superseded 2026-12-02 by [09 §3](09-voice-narrator-plan.md#3-engine-strategy--fully-free-two-layers):** fully free. "Studio voice" = open-source models (Kokoro, Piper) run in the editor's browser, generated once, stored encrypted and reused; "Device voice" (Web Speech API) is the fallback for other languages. Paid API engines (owner's key) come later. *Original text:* **Voice Narrator free = browser Web Speech API** (instant, no server cost, no third-party data). Server MP3 generation moves behind `EngineInterface` with **official** APIs only (Google Cloud TTS, Azure, OpenAI, ElevenLabs, Amazon Polly) using the owner's own key. That engine work ships in Pro. The unofficial StreamElements, Google Translate and Edge engines **do not ship**. | Legal/ToS safety, reliability, no execution-time limits, WP.org Guideline 6. |
| D-3 | **Updated 2026-12-02:** the admin UI was rebuilt with server-rendered PHP components (`app/Admin/UI.php`) + vanilla JS (`assets/admin/js/admin.js`), with no build step. Features register via the `flowread_admin_features` filter; saves and on/off toggles go through AJAX. React/`@wordpress/components` stays an option for later if the admin grows (e.g. the Insights dashboard). | Keeps the existing structure and option keys unchanged, needs no Node build in the release pipeline, and already gives live previews and a modern look. |
| D-4 | Settings are stored **per module** (`flowread_mod_{id}`) plus a `flowread_modules` enable map. | Small autoloaded rows; independent migrations; Pro can add keys without collisions. |
| D-5 | Analytics are first-party in custom tables with daily aggregation and anonymous, rotating visitor hashes. | Privacy, performance, GDPR-friendly; feeds Pro heatmaps and Geo. |
| D-6 | Frontend JS is vanilla ES2017, one small runtime plus per-module chunks. | Payload budget, no jQuery dependency. |
| D-7 | Public feature name for TTS is **"Listen"**; the module id is `voice-narrator`. | Ends the VoiceCraft/FlowVoice/VoiceFlow confusion. |

## 10. Release plan (overview)

| Version | Theme | Details |
|---|---|---|
| 1.1.0 | Foundation: core framework, admin redesign, bug fixes, migrations | [06 Phase 0](06-free-workflow.md#phase-0--foundation-110) |
| 1.2.0 | Existing modules to standard (M01–M03) | Phase 1 |
| 1.3.0 | Listen (M04) | Phase 2 |
| 1.4.0 | Reader Controls + Resume Reading (M05, M06) | Phase 3 |
| 1.5.0 | TOC & Section Map (M07) | Phase 4 |
| 1.6.0 | Highlight & Share (M08) | Phase 5 |
| 1.7.0 | End-of-Article (M09) | Phase 6 |
| 1.8.0 | Reading Insights (M10) | Phase 7 |
| 1.9.0 | Reader Library (M11) | Phase 8 |
| 2.0.0 | Pro launch | [07-pro-workflow.md](07-pro-workflow.md) |

## 11. Risks

| Risk | Mitigation |
|---|---|
| Scope creep ("everything for reading") dilutes quality | One module per release; Definition of Done in [06](06-free-workflow.md#definition-of-done-every-module). |
| Theme conflicts (content container detection) | Configurable content selector + auto-detect + `the_content` marker wrapper. |
| Analytics DB growth | Raw events pruned (free: 30 days), daily aggregates kept; indexes defined in [03](03-architecture-and-data-model.md). |
| Browser TTS voice quality varies by device | Clear UI copy; Pro cloud voices as upgrade path. |
| WP.org review rejection | Run Plugin Check before every submission; follow the compliance checklist in [02 §6](02-codebase-audit.md#6-wordpressorg-compliance-check). |

## 12. Open questions

1. Confirm the live WP.org slug (`flowread` or `flow-read`) to align text domain and folder (audit B-23).
2. Licensing/checkout platform for Pro: Appsero (already integrated) vs Freemius vs EDD/own store. Recommendation: Appsero, since the SDK is already present.
3. Should the Pro "Geo" pillar use CDN country headers only (Cloudflare `CF-IPCountry`), or also bundle a local GeoLite2 database (licence + update burden)?
4. Minimum WP version bump to 6.3 (needed for block/admin APIs): acceptable for the current user base?
