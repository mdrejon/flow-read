# FlowRead Documentation — v1

| | |
|---|---|
| Docs set version | **v1.0** (2026-12-01) |
| Plugin baseline | 1.0.4 |
| Covers | Free roadmap 1.1.0 → 1.9.0, Pro draft 2.x |
| Origin | MVP research: [../plugins-research.rtf](../plugins-research.rtf) |

This folder is the single source of truth for **what** FlowRead is, **how** it is built, and **in what order** features ship. All documents link to each other; start with the PRD.

## Reading order

| # | Document | Answers | Update when |
|---|---|---|---|
| 01 | [PRD](01-prd.md) | Why, for whom, goals, scope, key decisions, release plan | Scope or a decision changes |
| 02 | [Codebase Audit](02-codebase-audit.md) | What exists today, data storage, bugs/risks, WP.org compliance | After each phase (mark bugs fixed) |
| 03 | [Architecture & Data Model](03-architecture-and-data-model.md) | Module contract, hooks for Pro, options/meta/tables, REST, migration | Any structural change |
| 04 | [Feature List](04-feature-list.md) | Every module: free fields, status, Pro catalogue, country & stats maps | Each release (status column) |
| 05 | [Feature Specs & Use Cases](05-feature-specs-and-use-cases.md) | Admin redesign spec, per-module behaviour, use cases, acceptance criteria | Before building a module |
| 06 | [Free Workflow](06-free-workflow.md) | Phase-by-phase plan, checklists, Definition of Done | Weekly during development |
| 07 | [Pro Workflow](07-pro-workflow.md) | Pro rules (WP.org), technical model, release order, Geo & stats detail | Before Pro planning (draft) |
| 08 | [Competitor Analysis](08-competitor-analysis.md) | Market map, gaps, differentiators, quarterly analysis guideline | Quarterly |
| 09 | [Voice Narrator Plan](09-voice-narrator-plan.md) | Voice Narrator analysis, fully-free engine strategy (in-browser studio voice + device voice), security, phase-by-phase build plan (VN-0 → VN-9) | Each VN phase |

## How the documents connect

```
plugins-research.rtf (MVP idea)
        │
        ▼
 01 PRD ───────────────┬──────────────────────────────┐
   │ decisions          │ scope                        │ competitors
   ▼                    ▼                              ▼
 03 Architecture ◀── 02 Audit (current code)      08 Competitor Analysis
   │ contracts          │ bugs to fix                  │ gaps → features
   ▼                    ▼                              ▼
 05 Specs & Use Cases ◀──────── 04 Feature List (free fields + pro catalogue)
   │                                   │
   ▼                                   ▼
 06 Free Workflow (build order) ──▶ 07 Pro Workflow (after free 1.9)
```

## Conventions

- **Module ids** (`reading-progress`, `reading-time`, `word-counter`, `voice-narrator`, `reader-controls`, `resume-reading`, `toc`, `highlight-share`, `end-of-article`, `insights`, `reader-library`) are used identically in code, options (`flowread_mod_{id}`), REST and docs.
- **IDs:** modules `M01–M11`; use cases `UC-<module>.<n>`; bugs `B-nn`; decisions `D-n`.
- **Free vs Pro:** the free plugin never shows Pro UI until Pro launches (PRD principle 3).
- **Versioning the docs:** small edits bump the doc version inside each file (1.0 → 1.1). A new major plan (for example after the Pro launch) gets a new folder `docs/v2/`; `v1` stays as history.
- Code links are relative to this folder (`../../app/...`).

## Status at a glance (2026-12-01)

| Module | Status |
|---|---|
| M01 Reading Progress Bar | Released, needs rework (Phase 1) |
| M02 Reading Time | Released, critical bugs B-01/B-02 (Phase 0) |
| M03 Editor Word Counter | Released (Phase 1 polish) |
| M04 Listen – Voice Narrator | Unreleased WIP; engine decision D-2 (Phase 2) |
| M05–M11 | Planned |
| Admin redesign + Core framework | Next up: **Phase 0 → release 1.1.0** |

## Changelog

| Docs version | Date | Change |
|---|---|---|
| v1.0 | 2026-12-01 | First complete set: PRD, audit, architecture, feature list, specs, free/pro workflows, competitor analysis. |
| v1.1 | 2026-12-02 | Admin UI rebuilt (dashboard, per-feature pages with live preview, on/off switch per feature, AJAX save, help page). Option keys unchanged; `enabled` flag added inside each feature's option. Audit items fixed: B-01, B-07, B-13, B-16, B-17, B-19, B-20, B-21, and B-12 in part (assets load only when the feature is on). PRD D-3 updated. |
| v1.2 | 2026-12-02 | **Voice Narrator built (free, Piper).**
- Studio voices for EN/ES/FR/DE/PL/NL/PT (male + female, commercial licences) generated in the editor's browser.
- Device-voice fallback for all other languages.
- Encrypted private storage with signed, Range-capable streaming.
- Editor panel (block + classic), "Listen" posts-list column, new player (4 skins, speed, skip, mini player, resume), settings (voice table, design, security, voice test).
- Unofficial TTS engines removed. Details and test results in [09](09-voice-narrator-plan.md#implementation-status-2026-12-02). |
| v1.1.1 | 2026-12-02 | Admin feedback round: Coloris colour picker (MIT, bundled) replaces the native browser picker; per-addon items removed from the WP admin menu (only Dashboard + Help; addon pages live at `?page=flowread-settings&tab={id}`); Help page rebuilt as "Help & Guides", with per-addon guides and shortcodes supplied by each addon (`guide`, `shortcodes` keys in `flowread_admin_features`). |
