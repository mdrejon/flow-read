# 06 — Free Version: Full Workflow

| | |
|---|---|
| Doc version | 1.0 |
| Based on | [01-prd.md](01-prd.md) |
| Related | [02-codebase-audit.md](02-codebase-audit.md) · [03-architecture-and-data-model.md](03-architecture-and-data-model.md) · [04-feature-list.md](04-feature-list.md) · [05-feature-specs-and-use-cases.md](05-feature-specs-and-use-cases.md) |

The rule is: **structure first, then one module at a time.** Each phase ends in a releasable WP.org version. No phase starts before the previous one meets its exit criteria.

```
Phase 0  Foundation ─▶ Phase 1  Existing modules ─▶ Phase 2  Listen ─▶ Phase 3  Controls + Resume
   1.1.0                    1.2.0                       1.3.0               1.4.0
Phase 4  TOC ─▶ Phase 5  Highlight & Share ─▶ Phase 6  End-of-Article ─▶ Phase 7  Insights ─▶ Phase 8  Library ─▶ Pro 2.0
  1.5.0              1.6.0                         1.7.0                      1.8.0              1.9.0
```

---

## Workflow per module (repeat every phase)

1. **Spec check:** re-read the module's spec in [05](05-feature-specs-and-use-cases.md) and its fields in [04](04-feature-list.md). Update the docs first if anything changed.
2. **Schema:** write `schema()` + defaults. Settings UI and sanitisation come for free from Core.
3. **Server:** `boot()` hooks, renderer, block/shortcode/template tag, REST if needed.
4. **Client:** module JS entry on the shared runtime; CSS with custom properties.
5. **Preview:** admin live-preview component.
6. **Pro hooks:** confirm the extension points listed in the spec exist (filters fire, events emit). **Do not** add Pro UI.
7. **Tests:** unit tests (PHP), an E2E smoke test, manual matrix (see DoD).
8. **Docs:** readme.txt section + FAQ, changelog, Help page entry, update the status in [04](04-feature-list.md).
9. **Release:** Plugin Check → version bump in `flow-read.php`, `readme.txt` stable tag and the version constant → SVN tag.

## Definition of Done (every module)

- [ ] Module can be toggled off, and then loads **zero** hooks/assets (verified).
- [ ] Display rules + per-post override respected.
- [ ] All settings come from the schema; there is no custom `$_POST` code.
- [ ] Block + shortcode + template tag (visual modules).
- [ ] Keyboard and screen-reader pass; `prefers-reduced-motion`; RTL check.
- [ ] Tested with Bangla and English content (and Arabic for RTL modules).
- [ ] Themes: Twenty Twenty-Five (block), Astra, GeneratePress, Kadence; plus Elementor content.
- [ ] PHP 7.4 and 8.3; WP minimum and latest.
- [ ] PHPCS + PHPStan + Plugin Check clean.
- [ ] Frontend payload budget respected (see PRD §4).
- [ ] Readme, changelog, Help page and [04](04-feature-list.md) status updated.

---

## Phase 0 — Foundation (1.1.0)

**Goal:** new core, new admin, all critical bugs fixed, existing three released modules migrated **without new features**.

### 0.1 Repo & tooling
- [ ] Commit the current state (Voice Narrator WIP on a branch `wip/voice-narrator`).
- [ ] `package.json` with `@wordpress/scripts`; `src/` → `build/`.
- [ ] `phpcs.xml.dist`, `phpstan.neon`, `.editorconfig`, `.distignore` (exclude docs, src, node_modules, tests).
- [ ] GitHub Actions (or local script): lint, PHPStan, build, Plugin Check.

### 0.2 Bootstrap fixes
- [ ] Move constants to `flow-read.php` with `__FILE__` (B-04).
- [ ] Appsero with the main plugin file; remove the dead require (B-03).
- [ ] Confirm the WP.org slug; align text domain + folder (B-23).
- [ ] Add a `LICENSE` file.

### 0.3 Core framework ([03](03-architecture-and-data-model.md))
- [ ] `Core\Module`, `ModuleRegistry`, `Settings` (schema/defaults/sanitize), `Context`, `Assets`, `TextAnalyzer`, `Installer`.
- [ ] REST: `/modules`, `/settings/{module}`, export/import.
- [ ] Public hooks from [03 §4](03-architecture-and-data-model.md#4-extension-points-hooks-contract) registered and documented in the Help page.
- [ ] Shared frontend runtime (content detection, scroll loop, storage, event bus).

### 0.4 Data lifecycle
- [ ] `flowread_db_version`, `flowread_install`.
- [ ] `Migration_1_1_0` (mapping in [03 §5](03-architecture-and-data-model.md#5-migration-from-104)) with unit tests using real 1.0.4 option dumps.
- [ ] `uninstall.php`: delete options/meta/tables/files only if `general.delete_on_uninstall` is on.
- [ ] `before_delete_post` cleanup of FlowRead meta and files.

### 0.5 Admin redesign ([05 §A](05-feature-specs-and-use-cases.md#a-admin-panel-redesign))
- [ ] React app: Dashboard, Modules grid, Module page (schema form + preview), Settings, Tools, Help.
- [ ] Editor sidebar panel "FlowRead" (overrides + stats) and a classic meta box.
- [ ] First-run setup wizard (3 steps).
- [ ] Remove old tab system, inline styles and inline scripts (B-16, B-17, B-20, B-21).

### 0.6 Port released modules (behaviour parity + bug fixes only)
- [ ] M01 → `Modules/ReadingProgress` (fix B-07, B-08, B-09, B-12).
- [ ] M02 → `Modules/ReadingTime` (fix B-01, B-02, B-10, B-11, B-12).
- [ ] M03 → `Modules/WordCounter` (fix B-02, B-19).
- [ ] Voice Narrator: **not shipped** in 1.1.0 (stays on its branch).

### 0.7 Release
- [ ] Readme rewritten (remove the keyword-spam section, fix the FAQ — B-18), new screenshots.
- [ ] Upgrade test: 1.0.4 site with all options filled → 1.1.0 → settings identical in effect.

**Exit criteria:** all **H** bugs in [02 §5](02-codebase-audit.md#5-bug-and-risk-register) closed; the upgrade test passes; Plugin Check clean.

---

## Phase 1 — Existing modules to standard (1.2.0)

| Module | Work |
|---|---|
| M01 Progress | `measure=content`, `offset_top`, percentage label, milestones + toasts, rounded, RTL, a11y. |
| M02 Reading Time | Per-language WPM table, CJK `cpm`, image time, rounding, template tokens, icons/presets, archive badge, sortable admin column, block + shortcode + template tag, cached `_flowread_stats`. |
| M03 Word Counter | Characters + reading time in the editor, `enforce` modes using `lockPostSaving`, shared JS counter matching the server, list column from cache. |

**Exit:** DoD for all three; `bn_BD` translation of all strings submitted to translate.wordpress.org.

---

## Phase 2 — Listen / Voice Narrator (1.3.0)

Decision D-2 in the [PRD](01-prd.md#9-key-decisions): the free engine is the browser Web Speech API.

- [ ] Remove `StreamElementsEngine`, `GoogleFreeEngine` and `MicrosoftEdgeEngine` from the shipped build (keep them out of the repo's release branch).
- [ ] Keep `EngineInterface`; add `BrowserEngine` (client-side; the PHP side only declares capabilities).
- [ ] Language registry (shared with M02) incl. `bn`, `ur`, `ta`, `te`, `mr`, `id`, `ms`, `vi`, `th`, `fa`.
- [ ] Player: main + sticky mini; speed; voice picker; sentence highlight; skip selectors.
- [ ] Legacy MP3 playback compatibility (UC-4.5).
- [ ] Rename to "Listen" everywhere (B-25); block `flowread/listen` and shortcode `[flowread_listen]`, keeping old shortcodes as aliases.
- [ ] Fix B-13 (no public "no audio" message).

**Exit:** zero external requests; works on Android Chrome with a Bangla voice installed; DoD.

---

## Phase 3 — Reader Controls + Resume Reading (1.4.0)

- [ ] M05: popover UI, themes (light/sepia/dark/auto), font scale, line height, width, focus mode, no-FOUC head script.
- [ ] M06: localStorage store, anchor-based resume, prompt styles, "Continue reading" block.

---

## Phase 4 — Table of Contents & Section Map (1.5.0)

- [ ] Server heading parser + id injection + cache; TOC block/shortcode; scroll-spy; floating section map (desktop).
- [ ] Conflict detection with other TOC plugins.
- [ ] Emits `flowread:section` events (consumed later by Insights and Pro).

---

## Phase 5 — Highlight & Share (1.6.0)

- [ ] Selection toolbar; networks; text-fragment links; copy with attribution; mobile placement.

---

## Phase 6 — End-of-Article (1.7.0)

- [ ] Completion detection from the runtime; next post (card/bar/slide-in); related posts (cached); simple CTA; completion message.

---

## Phase 7 — Reading Insights (1.8.0)

- [ ] Tables `flowread_events`, `flowread_stats_daily` via `Installer` (created on first enable).
- [ ] `/track` endpoint with validation, rate limiting and bot filtering.
- [ ] Beacon batching in the runtime; active-time measurement.
- [ ] Cron: hourly roll-up, daily prune.
- [ ] Admin: Insights page (overview + top posts), Dashboard widget, editor sidebar stats, post-list columns.
- [ ] Privacy policy text + readme disclosure.

**Exit:** load test with 1M events (seeded) — dashboard < 100 ms; no PII stored.

---

## Phase 8 — Reader Library (1.9.0)

- [ ] Table `flowread_reads`; `/me/reads`; Save button; Library page/block; guest local mode; resume sync with M06.
- [ ] GDPR exporter/eraser.

**Exit:** DoD; privacy tools verified via Tools → Export/Erase Personal Data.

---

## Reader & owner flows (free, end state at 1.9.0)

**Owner flow**
```
Install → Setup wizard (pick modules, post types) → Modules page: fine-tune → Publish post
  → Editor sidebar: stats, overrides, Listen preview → Insights: completion & top posts
```

**Reader flow (single post)**
```
Open post → sees read time + Listen + Save
  → progress bar fills, TOC highlights section, Aa controls for comfort
  → selects a quote → shares
  → leaves at 40% → returns → "Continue where you left off?"
  → finishes → completion message + next post / related / CTA
  → (member) post appears in Library → Completed
```

---

## Branching & versioning

- `main` = released code; `develop` = next minor; `feature/<module-id>` per module.
- SemVer: minor per phase, patch for fixes. The docs folder is versioned separately (`docs/v1/`); create `docs/v2/` when the Pro launch changes the plan materially.
