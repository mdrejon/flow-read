# 08 — Competitor Analysis & Guideline

| | |
|---|---|
| Doc version | 1.0 |
| Research date | 2026-12-01 |
| Previous research | [../plugins-research.rtf](../plugins-research.rtf) §5 |
| Related | [01-prd.md](01-prd.md) · [04-feature-list.md](04-feature-list.md) |

> **Verification note.** Feature and pricing details below combine a web scan on 2026-12-01 with earlier product knowledge. Vendors change plans often. Treat every row marked *(verify)* as a hypothesis and confirm it on the vendor page before using it in marketing copy or pricing decisions.

---

## 1. Market map

FlowRead competes with **single-purpose plugins** in six categories. Nobody combines them in one lightweight, modular, language-correct package. That is our position.

| Category | Typical players | Our module |
|---|---|---|
| Reading time | Read Meter (Brainstorm Force), Reading Time WP, Estimated Reading Time plugins | M02 |
| Progress bar | WP Reading Progress, Worth The Read, Reading Position Indicator, Catch Scroll Progress Bar, Nexter progress bar block | M01 |
| Text-to-speech | BeyondWords, Trinity Audio, GSpeech, Reinvent WP Text to Speech, Easy Text-to-Speech | M04 |
| Reader mode / controls | WP Distraction Free View, ReaderNova Reading Mode, ReadMarker, Reader Mode, accessibility toolbars | M05, M06 |
| TOC | Easy Table of Contents, LuckyWP Table of Contents, theme/builder TOC blocks | M07 |
| Highlight & share | Highlight-and-share style plugins, click-to-tweet plugins *(verify current leaders)* | M08 |
| Content analytics | Independent Analytics, Burst Statistics, Koko Analytics, MonsterInsights (scroll tracking in paid tiers) *(verify)* | M10 |
| Gamification / library | GamiPress, myCred, bookmark/favorites plugins | M11 / Pro |
| Word limits | PublishPress Checklists *(verify)*, word-count limit plugins | M03 |

---

## 2. Feature comparison (by category)

### 2.1 Reading time + progress

| Capability | Read Meter | Worth The Read | WP Reading Progress | Reading Position Indicator | **FlowRead today (1.0.4)** | **FlowRead 1.2 plan** |
|---|---|---|---|---|---|---|
| Reading time | ✅ | ✅ *(verify)* | ❌ | ❌ | ✅ | ✅ |
| Progress bar | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Progress measured on article only | ✅ *(verify)* | ✅ | ✅ | ✅ | ❌ (whole page) | ✅ |
| Image time / comments in time | ✅ (images, comments) | partial | — | — | ❌ | ✅ |
| Shortcode / block | ✅ shortcode | — | — | — | ❌ | ✅ both + template tag |
| Unicode / non-Latin counting | ⚠ unknown *(verify)* | ⚠ | — | — | ❌ (0 words) | ✅ |
| Per-language speed | ❌ *(verify)* | ❌ | — | — | ❌ | ✅ |
| Milestones | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |
| Editor word counter with limits | ❌ | ❌ | ❌ | ❌ | ✅ (unique) | ✅ |

**Takeaway:** the basics are commoditised. We win on language correctness, the editor tooling and the bundle.

### 2.2 Text-to-speech

| Capability | BeyondWords | Trinity Audio | GSpeech | Reinvent WP TTS | Easy TTS | **FlowRead plan** |
|---|---|---|---|---|---|---|
| Free usage | trial only (per WP.org reviewer) | small free tier (~5 articles/mo per roundup) *(verify)* | basic free | ~20K chars/mo free | core free | **unlimited** (browser voices) |
| Paid from | ~$49/mo unlimited (per roundup) *(verify)* | ~$15/mo *(verify)* | commercial plans | Pro BYO key / cloud | Pro (OpenAI) | Pro, one-time/yearly license, BYO key |
| Neural / cloud voices | ✅ | ✅ | ✅ (OpenAI, Google, Gemini) | ✅ | ✅ Pro | Pro |
| Works without account/API key | ❌ | ❌ | partial | partial | ✅ | ✅ |
| Sentence highlighting | ⚠ | ⚠ | ✅ *(verify)* | ⚠ | ⚠ | ✅ free |
| Bangla & regional languages | depends on cloud | depends | ✅ many | depends | depends | ✅ device voices; Pro cloud |
| Podcast feed | ✅ | ✅ | ⚠ | ❌ | ❌ | Pro |
| Data leaves site | yes (SaaS) | yes | yes | yes | yes (Pro) | **no** in free |

**Takeaway:** every serious TTS competitor is SaaS with monthly fees. A free, private, unlimited browser-voice player plus an optional BYO-key Pro tier is a clear wedge, especially for price-sensitive markets (BD/IN).

### 2.3 Reader mode / controls / resume

| Capability | WP Distraction Free View | ReaderNova | ReadMarker | **FlowRead plan** |
|---|---|---|---|---|
| Font size / theme / width | ✅ (light/dark/sepia, localStorage) | ✅ | ✅ | ✅ M05 |
| Resume reading | ✅ local | ❌ | ✅ (position memory) | ✅ M06, member sync in M11 |
| TOC | ✅ | ✅ | ❌ | ✅ M07 |
| TTS | ❌ | ✅ | ❌ | ✅ M04 |
| Bookmarks / reading list | ❌ | ❌ | ❌ | ✅ M11 |
| Analytics | ❌ | ❌ | ❌ | ✅ M10 |

**Takeaway:** nobody offers bookmarks/reading list or analytics alongside reader mode, so "Reader Library" + "Insights" is open ground.

### 2.4 Analytics

General analytics plugins measure pageviews; deep read-depth/section analytics are either missing or locked in expensive tiers *(verify per vendor)*. FlowRead's angle is **content-reading analytics**: completion rate, depth, section heatmaps. It complements a pageview tool and does not replace it.

---

## 3. What competitors have that we don't (gap list)

| Gap | Seen in | Plan |
|---|---|---|
| Shortcode/block for read time | Read Meter | M02 (1.2) |
| Image time & comments in estimate | Read Meter | M02 (1.2) |
| Progress on article only | most progress plugins | M01 (1.2) |
| Device-specific visibility | ReadBar *(from MVP research)* | Core display rules (1.1) |
| Live customizer / preview | Reading Progress Bar *(MVP research)* | Admin live preview (1.1) |
| Reader mode themes, resume | WP Distraction Free View, ReadMarker | M05/M06 (1.4) |
| Neural voices, podcast feed | BeyondWords, Trinity | Pro 2.1 |
| TOC | Easy TOC, LuckyWP | M07 (1.5) |

## 4. What we have (or will have) that they don't

1. **All-in-one modular**: one settings UI, one tiny runtime, per-module toggles.
2. **Language-correct**: Unicode counting, per-language speed, Bangla first-class.
3. **Free unlimited private TTS** with sentence highlighting.
4. **Editor word limits** + reading-time preview while writing.
5. **Reading Insights**: completion and depth per post, first-party.
6. **Reader Library**: bookmarks and history for members.
7. **Pro by depth, not by locks**: Geo, heatmaps, premium voices, gamification.

---

## 5. Positioning statement

> **FlowRead** is the all-in-one reading experience plugin for WordPress: reading time, progress, listen, reader controls, table of contents, share and reading analytics, in one lightweight plugin that works correctly in every language.

WP.org tag targets (max 5 per readme): `reading time`, `reading progress bar`, `text to speech`, `table of contents`, `reader mode`.

---

## 6. Competitor analysis guideline (repeat every quarter)

### 6.1 Cadence and owner
- Quarterly (Jan / Apr / Jul / Oct) and before every Pro pricing decision.
- Output: update this file (new doc version row) and the gap list in §3.

### 6.2 Steps
1. **Discover:** search WP.org for each category tag (`reading time`, `reading progress`, `text to speech`, `table of contents`, `reader mode`, `reading list`). Record the top 5 by active installs plus any plugin updated in the last 90 days with ≥ 4.5★.
2. **Snapshot** per plugin: active installs, rating and count, last updated, tested-up-to, free features, paid features + price, external services used, payload size (install on the test site and measure).
3. **Hands-on test** (top 3 per category): set up on the test site with Bangla and English posts; note counting accuracy, UX, a11y, performance (Lighthouse delta).
4. **Read 1★–3★ reviews and support threads:** list recurring complaints. These are our feature requirements and readme FAQ topics.
5. **Classify** each finding: *Parity* (we must have it), *Differentiator* (we can beat it), *Ignore* (off-strategy).
6. **Feed back:** parity items go to the next free phase in [06](06-free-workflow.md); differentiators go to the Pro catalogue in [04](04-feature-list.md); update §3–§4 here.

### 6.3 Snapshot template

| Field | Value |
|---|---|
| Plugin / URL | |
| Category | |
| Active installs / rating | |
| Last updated / tested up to | |
| Free features | |
| Paid features / price | |
| External services | |
| Frontend payload (KB) | |
| Bangla counting OK? | |
| Top complaints (reviews) | |
| Classification | Parity / Differentiator / Ignore |

---

## Sources (web scan 2026-12-01)

- [WP Reading Progress – WordPress.org](https://wordpress.org/plugins/wp-reading-progress/)
- [Reading Position Indicator – WordPress.org](https://wordpress.org/plugins/reading-position-indicator/)
- [Reading progress bar WordPress plugins – InstaWP](https://instawp.com/reading-progress-bar-wordpress-plugins/)
- [Progress bar in WordPress – Kinsta](https://kinsta.com/blog/progress-bar-wordpress/)
- [Best progress bar plugins – NexterWP](https://nexterwp.com/blog/best-progress-bar-plugins-for-wordpress.md)
- [Best WordPress progress bar plugins – The Plus Addons](https://theplusaddons.com/blog/best-wordpress-progress-bar-plugins/)
- [Neo332 Reading Progress Bar Lite – WordPress.org](https://wordpress.org/plugins/neo332-reading-progress-bar-lite/)
- [BeyondWords – WordPress.org](https://wordpress.org/plugins/speechkit/)
- [GSpeech TTS – WordPress.org](https://www.wordpress.org/plugins/gspeech)
- [Easy Text-to-Speech – WordPress.org](https://wordpress.org/plugins/easy-text-to-speech/)
- [Reinvent WP Text to Speech – WordPress.org](https://wordpress.org/plugins/natural-text-to-speech/)
- [7 Best Text-To-Speech WordPress Plugins – WPExplorer](https://www.wpexplorer.com/text-to-speech-wordpress-plugins)
- [WP Distraction Free View – WordPress.org](https://wordpress.org/plugins/wp-distraction-free-view)
- [Reader Mode – Common Ninja listing](https://discover.commoninja.com/wordpress/plugin/reader-mode)
- [reading-mode tag – WordPress.org](https://sk.wordpress.org/plugins/tags/reading-mode/)
