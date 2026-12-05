# FlowRead — Icon & Banner Design Brief

Use your design skill (canvas-design or the best visual-design skill you have) to create a new **plugin icon** and **plugin banner** for FlowRead, a WordPress plugin published on WordPress.org. Aim for the quality of a top-10 WordPress.org plugin or a polished App Store product, not a generic template.

---

## 1. What FlowRead is

**Name:** FlowRead (one word, capital F and R). Full title on WordPress.org: "FlowRead – Smart Reading Experience for Websites".

**One-line idea:** FlowRead turns any WordPress site into a **reading platform**. Readers can read, listen, navigate, resume and share long-form content, and publishers can see how their content is actually *read*, not just opened.

**Product principles that the visuals should reflect:**
- **Modular.** One plugin with many small reading tools. Turn on only what you need.
- **Free is complete.** Every module is genuinely useful for free (no upsell look).
- **Language-first.** Correct word counts and reading times for Bangla, Hindi, Arabic and CJK, not just English.
- **Lightweight and fast.** Vanilla JS, small payload, no clutter.
- **Privacy by default.** Narration audio is stored encrypted on the user's own site.

**Who it is for:** bloggers and creators, news and magazine sites, eLearning and documentation sites, multi-author sites, and regional-language publishers (Bangladesh, India, MENA, Southeast Asia).

---

## 2. Full feature flow (the "reading journey")

Think of FlowRead as one continuous journey through an article: **before reading → while reading → listening → after reading → insight**.

| Stage | Module | What it does | Status |
|---|---|---|---|
| Before reading | **Reading Time & Word Count** | "6 min read · 1,240 words" badge. Language-aware speed. | Released |
| While reading | **Reading Progress Bar** | A thin bar at the top fills as you scroll (solid or gradient). | Released |
| While writing | **Editor Word Counter** | Live word, character and read-time count in the editor, with min/max limits. | Released |
| Listening | **Voice Narrator** | Free AI narration that runs in the browser (open-source Piper voices, male and female) for EN/ES/FR/DE/PL/NL/PT. The device voice covers every other language, including Bangla. Player with speed, ±10 s skip, mini player and resume. | Released (new) |
| While reading | Reader Controls | Font size, contrast, focus mode. | Planned |
| Coming back | Resume Reading | "Continue where you left off". | Planned |
| Navigation | Table of Contents & Section Map | Jump between sections. | Planned |
| Engagement | Highlight & Share | Select text and share it as a quote. | Planned |
| After reading | End-of-Article | Next or related post. | Planned |
| Insight | Reading Insights | Completion rate, not just pageviews. | Planned |
| Loyalty | Reader Library | Saved articles, reading streaks. | Planned |

**The core story the artwork must tell, in this order:**
1. **Reading flow:** text that flows and progresses.
2. **Progress:** you can see how far you are.
3. **Listening:** the article can also be heard.

The headline features for today's release are **Progress Bar, Read Time, Word Counter and Voice Narrator**.

---

## 3. Brand

**Personality:** calm, smart, editorial, modern, trustworthy. It should feel like a beautiful reading app, not a technical dashboard.

**Current palette** (from the plugin's admin UI). You may refine it, but keep the indigo/violet family so the plugin and its listing match:

| Role | Colour |
|---|---|
| Primary indigo | `#4F46E5` |
| Indigo light | `#6366F1` |
| Violet | `#7C3AED` / `#6D28D9` |
| Deep ink | `#1E1B4B` |
| Text dark | `#101828` |
| Soft background | `#F5F6FA`, `#EEF0FF` |
| Fresh accent (progress / audio) | mint `#5EEAD4`, cyan `#67E8F9` |

**Typography:** a modern geometric or humanist sans for the wordmark (e.g. Plus Jakarta Sans, Manrope, Inter Tight, General Sans). Optionally pair it with an elegant serif for an editorial accent (e.g. Fraunces, Newsreader, Source Serif). Use only fonts with free commercial licences.

---

## 4. Deliverables (exact WordPress.org specs)

All of these files go in the plugin's SVN `/assets/` folder, so the file names must be exact:

| File | Size | Notes |
|---|---|---|
| `icon-256x256.png` | 256×256 | Main icon (retina). |
| `icon-128x128.png` | 128×128 | Must still read clearly at this size and at 64px. |
| `icon.svg` | square, vector | Optional but preferred by WP.org. No embedded fonts and no raster images inside. |
| `banner-1544x500.png` | 1544×500 | Retina banner. |
| `banner-772x250.png` | 772×250 | Standard banner. Must be the same design as the retina one. |

Technical rules:
- PNG or JPG, sRGB. Keep each banner under about 1 MB and each icon under about 100 KB.
- The icon is a **full-bleed square**. WordPress.org displays it square, so don't rely on transparent rounded corners.
- **No text in the icon.** At most one letterform, and only if it is very bold. It must be recognisable at 64×64.
- The banner is shown scaled down on mobile, so all text needs to stay readable at about 50% scale. Keep key content inside a safe area with roughly 40px margin (at 772px wide).
- Banner text, if any: the "FlowRead" wordmark plus **one** short tagline, and optionally 3–4 tiny feature labels. Nothing more.

---

## 5. Creative direction

**Icon concept ideas.** Explore at least three, then pick the strongest:
1. **Open book + progress ring.** A minimal open book with the reading-progress arc around it. One page has text lines, the other has a sound wave (read + listen).
2. **Flowing page.** A page or ribbon that curves into a flowing line, which then becomes a progress bar or a sound wave. This is "Flow" + "Read" in one gesture.
3. **Monogram.** A bold "F" whose horizontal strokes are text lines or progress bars, with one stroke ending in a wave.
4. **Bookmark + wave.** A bookmark shape cut out of a soft gradient, with an audio wave inside.

The icon must be simple: at most 2–3 shapes and 2–3 colours, with strong contrast and a clear silhouette. Think about how a top App Store reading or audio app icon would look.

**Banner concept ideas:**
- **A. Editorial / calm:** soft paper-like or deep-ink background, a large elegant wordmark, a thin glowing progress line flowing across the whole banner that turns into a sound wave at the end.
- **B. Product showcase:** a beautifully crafted, realistic article page (with progress bar, "6 min read" badge and audio player) floating in 3D perspective, with soft depth, lighting and shadows.
- **C. Abstract flow:** lines of text that dissolve into flowing waves (reading → listening), with the wordmark and tagline on the left.

**Tagline options** (choose one or write a better one):
- "Read it. Hear it. Finish it."
- "The complete reading experience for WordPress."
- "Every article, easier to read — and to listen to."

---

## 6. What to avoid

A previous attempt was rejected. It looked like a **generic SaaS template**: a flat indigo gradient, a plain white UI card mock-up, and pill chips. It was clean but had no personality or craft. Avoid that look. Also avoid:
- AI-generator watermarks or sparkles (✦), and any artefacts. The old banner had a Gemini watermark.
- Clip-art books, stock-photo feel, or too many tiny details.
- The WordPress "W" logo or other brands' logos. Saying "for WordPress" in text is fine.
- "Pro", "Premium", price or discount badges. The free plugin must not show upsells.
- Fake ratings or install counts.
- Thin, low-contrast text, and text placed over busy areas.

---

## 7. Process I want you to follow

1. Write a short design philosophy for FlowRead (3–5 sentences) before drawing.
2. Make **3 icon concepts** as small previews, show them side by side at 256px and 64px, and recommend one.
3. Make **2 banner concepts** using the chosen icon and style.
4. Self-review each one: view it at real size, check legibility at 50%, check the safe margins, and check that it would still look right next to other plugin icons on a white page.
5. Polish the chosen direction and export all five files from section 4 with exact names and sizes.
6. Also give me the editable source (SVG, or HTML/CSS) so I can change the text later.
