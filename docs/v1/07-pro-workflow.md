# 07 — Pro Version: Full Workflow (Draft)

| | |
|---|---|
| Doc version | 1.0 (**draft**: refine before 2.0 planning) |
| Depends on | Free 1.9.0 complete ([06-free-workflow.md](06-free-workflow.md)) |
| Feature catalogue | [04 §3](04-feature-list.md#3-pro-feature-catalogue-planned) |

The free plugin is finished first. This document fixes the **rules and order** for Pro so that the free architecture is built to support them.

---

## 1. Ground rules (WordPress.org compliance)

| Rule | How we comply |
|---|---|
| Guideline 5: no trialware or locked features in the hosted plugin | Pro is a **separate plugin** `flowread-pro`, distributed from our own store. The free plugin contains no Pro code, no disabled toggles, no license checks. |
| Guideline 11: no admin hijacking | After the Pro launch, the free plugin may show: one "Upgrade" submenu item, and a small, dismissible notice at most once after a meaningful event (e.g. 30 days of use). No nags on other admin screens. Until launch: **nothing**. |
| Guideline 6: SaaS must be real and documented | Cloud TTS and AI features use the owner's own API key with official APIs, documented in the Pro readme and settings. |
| Guideline 7: consent for tracking | Geo and analytics stay first-party; country data only from CDN headers or a local database; no data sent to us. |
| Guideline 8: no remote code | Pro updates go through the license server's standard update API (Appsero), never `eval`/remote includes. |

## 2. Technical model

```
flow-read (free, WP.org)                       flowread-pro (paid)
────────────────────────                       ───────────────────
Core\ModuleRegistry  ◀── flowread_register_modules ── Pro modules (new: TL;DR, Polls…)
Settings schema      ◀── flowread_module_schema ───── Pro fields (tier = 'pro')
Context::should_render ◀ flowread_should_render ───── Geo / schedule / role rules
TextAnalyzer         ◀── flowread_reading_time ────── Pace-aware time
TTS engines          ◀── flowread_tts_engines ─────── Cloud engines + background jobs
Runtime JS events    ◀── flowread:* events ────────── Heatmap, milestone actions
Admin app            ◀── flowread_admin_pages / JS hooks ── Reports, license page
```

- Pro checks `defined( 'FLOWREAD_VERSION' )` and a minimum free version on `plugins_loaded`; if unmet it shows an admin notice and stays idle.
- Pro tables are created by Pro's own installer (names reserved in [03 §6.3](03-architecture-and-data-model.md#63-custom-tables-created-when-insights--reader-library-is-first-enabled)).
- License: Appsero License (SDK already in free for telemetry) or an alternative chosen in PRD open question 2.
- Background jobs: Action Scheduler (bundled in Pro) for TTS generation, bulk operations and email reports.

## 3. Pricing model (proposal)

| Plan | Sites | Includes |
|---|---|---|
| Personal | 1 | All Pro modules |
| Business | 5 | + priority support, white-label |
| Agency | 100 | + multisite network settings |

All plans include all features, so feature-gating stays simple. Lifetime option to be decided by market test.

## 4. Pro release sequence

The order follows value to users × effort, and reuses data collected by free modules.

| Release | Pro package | Why this order |
|---|---|---|
| 2.0.0 | **Core Pro** (license, updates, Geo/Schedule/Role display rules) + **Insights Pro** (heatmap, abandonment, geo report, exports) | Insights data already flows from free 1.8; Geo rules are cross-cutting. Strongest "aha" for publishers. |
| 2.1.0 | **Premium Voices** (cloud engines, background generation, auto-generate, bulk, download, podcast feed) | Highest willingness to pay; competitors charge monthly fees. |
| 2.2.0 | **Pace-Aware Time** + **Progress Pro** + **Section Map Pro** | Uses Insights reading speed and section data. |
| 2.3.0 | **Smart Recirculation** (infinite next post, A/B CTA, country CTAs, conversion tracking) | Revenue-linked for owners. |
| 2.4.0 | **Gamification & Collections** + **Cross-device Sync** | Builds on Reader Library. |
| 2.5.0 | **Reading Themes Pro**, **Quote Cards & Notes**, **Editorial Rules** | Polish and editor tools. |
| 2.6.0+ | New modules: TL;DR (AI), Polls & Reactions, Paragraph Comments, Quiz | Larger scope; validate demand first. |

## 5. Per-package workflow

Same loop as free ([06](06-free-workflow.md#workflow-per-module-repeat-every-phase)), plus:

1. Confirm the free extension point exists; if missing, ship it in a **free** patch release first.
2. Pro fields are added only through the schema filter and the module's free fields keep working.
3. Deactivating Pro must leave the site working with free behaviour (no fatal errors, no orphaned shortcodes). Pro blocks/shortcodes degrade to free equivalents or render nothing.
4. Data created by Pro is removed by Pro's own uninstall routine.

## 6. Country features: detail

| Feature | Data source | Notes |
|---|---|---|
| Reader country | `CF-IPCountry` / `CloudFront-Viewer-Country` / `X-Country-Code` headers → fallback local GeoLite2 (optional, owner provides a MaxMind licence key) | Store only ISO-2 code; never the IP. |
| Country display rules | `flowread_should_render` filter | Per module and per CTA; include/exclude lists; region presets (EU, SAARC, GCC…). |
| Country CTAs | M09 Pro | Different offer/currency per country. |
| Country voices | M04 Pro | Map country → voice/language (e.g. BD → `bn-BD` voice, IN → `hi-IN`). |
| Geo report | Insights Pro | Map + table: views, completion, avg time by country. |
| Caching caveat | — | Country rules on full-page-cached sites render client-side (JS swaps content) or rely on cache-vary by country header; document this clearly. |

## 7. Statistics & user tracking: detail

| Report | Source | Pro storage |
|---|---|---|
| Section heatmap | `flowread:section` events | `flowread_section_daily` |
| Abandonment point | last depth bucket per session | `flowread_section_daily.exits` |
| Retention / returning readers | daily visitor hash + Reader Library | aggregate only |
| Per-member history | `flowread_reads` | free table, Pro reports |
| Author/category reports | join aggregates with taxonomy | — |
| Exports & email reports | Action Scheduler | — |
| GA4 / Matomo forwarding | client-side event mirror | no server storage |

## 8. Open items before Pro planning

- Final licensing platform and checkout.
- Pricing validation (survey free users after 1.8 using the Appsero opt-in channel).
- Support capacity for cloud TTS (API key troubleshooting docs).
- Legal review of the privacy text for Geo + member tracking (GDPR, Bangladesh data protection rules).
