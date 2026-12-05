# 09 — Voice Narrator: Analysis & Free Build Plan

| | |
|---|---|
| Doc version | **1.1** (2026-12-02): rewritten for a **100% free** engine strategy (no cost to us, no cost or API key for the site owner) |
| Scope | Finish the **free** Voice Narrator addon. Paid/API engines are a later "Advanced" option. |
| Supersedes | v1.0 of this doc (BYOK-first), M04 sections in [04](04-feature-list.md) and [05](05-feature-specs-and-use-cases.md), PRD D-2 in [01](01-prd.md#9-key-decisions) |
| Related | [02-codebase-audit.md](02-codebase-audit.md) (B-05, B-06, B-13, B-14, B-15, B-24) |

---

## 1. What the owner wants (requirements)

| # | Requirement |
|---|---|
| R0 | **Fully free.** FlowRead pays nothing, the site owner pays nothing, and no API key is needed. Install → generate → readers listen. |
| R1 | Works on posts, pages and any public post type chosen in settings. |
| R2 | Player shows automatically (before/after content) **or** is placed with the shortcode / block. |
| R3 | Audio is **generated from the editor** while creating content; the editor shows the audio's status and info. |
| R4 | **Generate once, reuse everywhere** (frontend, editor, posts list). |
| R5 | **Multi-language**: narration follows the language the content is written in. |
| R6 | **Male and female** voices. |
| R7 | Natural voice with **some emotion/expressiveness**. |
| R8 | A practical set of popular languages; skip niche/complex ones for now. |
| R9 | **Player design fully customisable** (colours, icon, layout). |
| R10 | Posts list gets a **"Listen" column** with an icon when audio exists. |
| R11 | Audio is **secure**: not directly downloadable or accessible outside FlowRead's player/process. |
| Later | "Advanced" paid engines (Google, Azure, OpenAI, ElevenLabs…) with the owner's own key, for users who want premium voices. |

---

## 2. Current state (what exists in code)

| Area | Status | Notes |
|---|---|---|
| Settings page | ✅ | Post types, position, default language (19), gender, label, accent colour. |
| Auto-inject + `[flowread_voice_player]` + `[flowread_voicecraft]` + block `flowread/voice-player` | ✅ | Works when audio meta exists. |
| Editor meta box | ⚠️ | Lists **browser** voices (e.g. "Microsoft Zira") that are never used for generation (B-14). |
| Engines | ❌ | `StreamElementsEngine` (unofficial) with Google Translate TTS (unofficial) fallback; `MicrosoftEdgeEngine` and `GoogleFreeEngine` unused. |
| Generation | ❌ | One synchronous request; long posts time out (B-06). |
| Text extraction | ❌ | Uses `the_content`, so other plugins' injected text (share buttons, related posts, ads), code and captions get narrated. |
| Storage | ❌ | Public, guessable MP3 URL; absolute path in meta (B-24). |
| Language | ⚠️ | Manual only, no detection, no Bangla (B-15). |
| Outdated detection, posts-list column, cleanup | ❌ | Missing. |
| Player | ⚠️ | One skin, accent colour only. |

### 2.1 Free engines tested on 2026-12-02

| Engine | Works today? | Quality vs R5–R7 | Verdict |
|---|---|---|---|
| StreamElements (unofficial) | Yes | Old robotic Polly voices; no male voice for several languages | ❌ Not shippable: undocumented, can close any day, WP.org risk |
| Google Translate TTS (unofficial) | Yes | One robotic voice per language, no male/female | ❌ Same |
| Microsoft Edge Read Aloud (unofficial) | **Reportedly blocked since 2025-12-17** | Very natural | ❌ Broken |

Unofficial endpoints fail R6/R7 and are a business risk: one block by the provider breaks every install at once. They are removed.

---

## 3. Engine strategy: fully free, two layers

Neither the owner nor FlowRead pays anything, because the audio is **made on a computer the site already has**: the editor's browser (Layer 1) or the reader's device (Layer 2).

```
                 ┌──────────────────────────────────────────────────────────┐
 LAYER 1         │  STUDIO VOICE  (generate once → file → reuse everywhere) │
 Editor's        │  Open-source AI voice models run INSIDE the editor's     │
 browser         │  browser (WebGPU / WebAssembly). Output MP3 is uploaded, │
                 │  encrypted and stored on the site. Readers stream it.    │
                 └──────────────────────────────────────────────────────────┘
                                 │ no studio voice for this language yet?
                                 ▼
                 ┌──────────────────────────────────────────────────────────┐
 LAYER 2         │  DEVICE VOICE  (instant, any language, nothing stored)   │
 Reader's        │  Browser Web Speech API reads the article live using the │
 device          │  reader's own system voices. Same FlowRead player UI.    │
                 └──────────────────────────────────────────────────────────┘

 LATER           ADVANCED ENGINES (owner's own API key, paid by the owner):
                 Google Cloud TTS, Azure, OpenAI, ElevenLabs …
```

### 3.1 Layer 1 — Studio voice (in-browser open models)

| Model | Licence | Languages | Voices | Quality | Runs with |
|---|---|---|---|---|---|
| **Kokoro-82M** (`kokoro-js`) | Apache-2.0 (code + weights) | English US + UK (JS version) | ~28: e.g. `af_heart`, `af_bella`, `af_nicole` (F); `am_michael`, `am_fenrir`, `am_puck` (M); `bf_emma` (F), `bm_george` (M) | Natural, expressive prosody (near commercial neural) | transformers.js (ONNX Runtime Web), WebGPU or WASM |
| **Piper** voices (`piper-tts-web`) | Engine MIT; **each voice has its own licence** | ~40 languages (Spanish, French, German, Portuguese, Italian, Dutch, Russian, Turkish, Arabic, Hindi, Vietnamese, Chinese…; a Bengali voice exists under CC BY-SA 4.0) | 1–several per language; not every language has both genders | Clear, less expressive than Kokoro | ONNX Runtime Web (WASM) |

Rules:
- Only voices whose **model card allows commercial use** go on our allowlist (reviewed per voice; licence stored with the voice entry).
- Model weights (~20–90 MB per voice, measured in the spike) are downloaded **once** into the editor's browser cache from Hugging Face, the free public model host. Readers never download models.
- The JS/WASM runtime is **bundled in the plugin** (WP.org does not allow loading scripts from CDNs). If the bundle becomes too large for the main plugin, it moves into a small companion plugin, "FlowRead Voice Studio", installed on demand from WP.org.

### 3.2 Layer 2 — Device voice (Web Speech API)

- Covers **every language the reader's device supports**, including Bangla. Android uses Google's TTS engine; Microsoft Edge offers natural online voices; iOS/macOS use Siri voices.
- Used when no studio audio exists for the post, or the language has no studio voice yet, or the owner chooses "Device voice only".
- Nothing is generated or stored, so there is nothing to secure (R11 not applicable); R4/R10 do not apply either.
- Quality and the male/female choice depend on the reader's device. The player picks the best voice that matches the language + preferred gender.

### 3.3 How the requirements are met

| Req | Studio voice (Layer 1) | Device voice (Layer 2) |
|---|---|---|
| R0 Free | ✅ | ✅ |
| R3/R4 generate once, reuse | ✅ | — (live, nothing stored) |
| R5 Multi-language | English now; more via Piper allowlist | ✅ any language the device has |
| R6 Male/Female | ✅ English (many of each); Piper varies per language | Depends on device |
| R7 Emotion | Good (Kokoro natural prosody); no explicit "cheerful/sad" control | Depends on device |
| R10 Posts-list play | ✅ | Device read-aloud preview |
| R11 Secure | ✅ encrypted, signed streaming | Nothing to protect |

**Honest limits of free:** the generation speed depends on the editor's computer (WebGPU is fast; older CPUs are slower; the tab must stay open while generating). Explicit emotion styles and studio-grade Bangla need either a suitable open model (see VN-1 spike) or the later Advanced engines.

### 3.4 Decisions

| ID | Decision |
|---|---|
| D-VN1 | Free engine = **Studio voice (in-browser open models) + Device voice fallback**. |
| D-VN2 | Remove StreamElements, Google Translate and Edge engines before release. |
| D-VN3 | Studio audio is a private, encrypted asset served only through signed, short-lived URLs (§6). |
| D-VN4 | Generation runs in a Web Worker in the editor; audio is uploaded in parts, so nothing can time out and it can resume. |
| D-VN5 | Paid API engines (BYOK) come later as "Advanced engines", behind the same `EngineInterface`. |

---

## 4. Languages (R5, R8)

### 4.1 Tier-1 set

| Language | Studio voice (initial target) | Device voice |
|---|---|---|
| English (US, UK) | ✅ Kokoro, many F/M | ✅ |
| English (IN, AU) | via UK/US studio voices | ✅ |
| Spanish, French, German, Portuguese (BR), Italian, Dutch, Russian, Turkish | Piper, **if** a commercially-licensed voice passes review | ✅ |
| Arabic, Hindi, Urdu, Indonesian | Piper / open model, if licence + quality pass | ✅ |
| **Bengali** | Spike candidates: Piper bn (CC BY-SA 4.0), Apache-2.0 Bengali VITS models; ship only if licence + quality pass | ✅ Android, Edge |
| Japanese, Chinese (Mandarin), Korean | Later (needs extra phonemizer work) | ✅ |

Tier 2 (later): Vietnamese, Thai, Polish, Swedish, Persian, Tamil, Telugu, Marathi, Malay, Filipino.

The settings page shows, per language, which layer will be used ("Studio voice" / "Device voice"), so owners always know what readers get.

### 4.2 Narrate the language the content is in

Resolution order:
1. Per-post override in the editor panel.
2. Polylang / WPML post language.
3. **Auto-detect** from the text: Unicode script (Bengali, Devanagari, Arabic, Cyrillic, Kana, Hangul, Han), then a stop-word score within the script (en, es, pt, fr, de, it, nl, tr, id; ar vs ur; hi vs mr).
4. Site locale.
5. Settings default.

Mixed-language text uses the main language's voice.

---

## 5. Voice controls (R6, R7)

| Control | Studio voice | Device voice |
|---|---|---|
| Female / Male + specific voice picker + ▶ sample | ✅ from allowlist | Preferred gender; best device match |
| Speed | Generation speed (Kokoro `speed` 0.8–1.2) + player speed | `rate` |
| Pauses | Sentence/paragraph splitting with silence inserted between parts (heading 600 ms, paragraph 350 ms) | Utterance per sentence |
| Read the title | ✅ | ✅ |
| Emotion | Kokoro's natural prosody; voice choice changes the tone (e.g. warm vs news-like). No explicit style tags in free. | Device-dependent |

---

## 6. Security design (R11, studio audio)

**Honest limit:** anything a browser plays can be recorded. The goal is to block direct download, link sharing, hot-linking and scraping.

### 6.1 Storage
- **Private folder:** `uploads/flowread-private/<random-32-hex>/`, with `.htaccess` (deny all), `web.config` and an `index.php` guard.
- **Filenames:** random `<random-32-hex>.fra`.
- **Encryption at rest:** AES-256-CTR (OpenSSL). Header `FRA1` + 16-byte IV. HMAC-SHA256 integrity value kept in meta. CTR mode allows range decryption, which seeking needs.
- **Key:** a random 32-byte key in option `flowread_voice_key` (not autoloaded). It is not derived from WP salts, because security plugins rotate salts.
- **nginx:** `.htaccess` is ignored there, but files are ciphertext, so a direct download is useless.
- **No OpenSSL:** files are stored unencrypted in the private folder, and Site Health shows a warning.

### 6.2 Delivery
1. The player HTML contains **no audio URL**.
2. When the reader presses Play, the player calls `POST /wp-json/flowread/v1/voice/token`. This works on fully cached pages and is rate-limited per IP hash.
3. The server checks the post is published/readable, the addon is on and audio exists, then returns `?flowread_audio=<post>&exp=<ts>&sig=<hmac>` (default TTL 2 h).
4. The stream handler validates the signature and expiry, optionally checks the Referer / `Sec-Fetch-Site` against the site host, then decrypts and streams with **HTTP Range** support (needed by Safari/iOS).
5. Response headers: `audio/mpeg`, `Accept-Ranges`, `Content-Disposition: inline`, `Cache-Control: private`, `X-Robots-Tag: noindex`, `Cross-Origin-Resource-Policy: same-origin`.
6. The player creates `<audio>` by JS with `controlsList="nodownload"`. There is no download button, and the context menu is blocked on the player.
7. The editor panel and posts-list column use the same handler with a logged-in token. Drafts and private posts play only for users who can edit them.

---

## 7. Studio generation pipeline (R3, R4)

```
Editor clicks "Generate audio"   (post must be saved; auto-saves draft first)
  │
  ├─ 1. REST voice/prepare  → server: TextExtractor → language → sentences
  │                           → returns text segments + job id (+ text_hash)
  ├─ 2. Browser Web Worker  → load model (cached after first time)
  │                           → synthesize segment by segment (Kokoro / Piper)
  │                           → insert pauses → encode MP3 (lamejs) in batches
  ├─ 3. REST voice/upload   → part i (~1 MB) → private temp folder   (repeat)
  │      progress: "Generating 12 / 31 · uploading…", cancel, resume after reload
  ├─ 4. REST voice/finish   → server joins parts → encrypts → saves meta
  │                           → deletes old file + temp parts
  └─ Panel: ✓ Ready · 6:42 · Heart (Female, US) · English · just now
```

- **TextExtractor**: parse blocks.
  - Narrated: paragraph, heading, list/list-item, quote, pullquote, verse, details.
  - Skipped: code, preformatted, html, embed, image, gallery, video, audio, table, buttons, shortcode, file, and FlowRead's own blocks.
  - Classic content: `strip_shortcodes`, then remove `pre`/`code`/`figure`/`script`/`style`.
  - Never runs `the_content`. Adds the title, honours the `.no-tts` class opt-out, and accepts an optional custom text.
- **Upload validation**: `edit_post` capability + nonce, MP3 frame sniffing, size caps per part and in total, and a part count that must match the job.
- **Reuse (R4)**: `text_hash` = hash(extracted text + voice settings). Audio is reused until regenerated.
- **Outdated detection**: recomputed on `save_post`. The panel and the list show "Content changed. Regenerate?"; the old audio keeps playing.
- **Device check before generating**: detect WebGPU/WASM support and memory; show "Estimated time on this computer: ~3 min" after a 2-sentence benchmark.

---

## 8. Data model (structure kept stable)

### Option `flowread_voicecraft` (existing key; new fields added)

| Field | Default |
|---|---|
| existing: `enabled`, `post_types`, `position`, `language`, `voice_gender`, `player_label`, `accent_color` | unchanged |
| `mode` | `studio_with_device_fallback` \| `device_only` |
| `language_mode` | `auto` \| `fixed` |
| `studio_voices` | `{ "en-US": { "female": "af_heart", "male": "am_michael" }, … }` |
| `device_gender`, `device_rate` | `female`, `1.0` |
| `speed`, `read_title`, `skip_blocks` | `1.0`, on, preset |
| `token_ttl`, `block_other_sites` | 7200, on |
| player design fields (§10) | — |

### Post meta `_flowread_voice` (one array replacing the 5 legacy keys)

```
{ "v":1, "file":"flowread-private/<dir>/<name>.fra", "hmac":"…", "encrypted":true,
  "engine":"kokoro", "voice":"af_heart", "gender":"female", "lang":"en-US",
  "speed":1.0, "bytes":2411520, "duration":402, "text_hash":"sha1…",
  "generated_at":1764662400, "generated_by":1, "device":"webgpu" }
```

Legacy keys are read as a fallback and migrated (dev sites only; the addon was never released).

---

## 9. Editor experience (R3)

Block editor: a document sidebar panel "Voice Narrator", written in plain JS with no build step. Classic editor: a meta box with the same controller.

```
┌ Voice Narrator ───────────────────────┐
│ Status: ✓ Ready · 6:42 · 2.3 MB        │
│ [ ▶ Play ]  generated 2 h ago          │
│ ⚠ Content changed — regenerate?       │
│                                        │
│ Language  [Auto: English (US)   ▾]     │
│ Engine    Studio voice (free)          │
│ Voice     (•) Female  ( ) Male         │
│           [Heart              ▾] ▶     │
│ Speed     [1.0×               ▾]       │
│ ▸ Custom text (optional)               │
│                                        │
│ [ Generate audio ]  [ Delete ]         │
│ ▓▓▓▓▓▓▓░░░░ 12 / 31 · ~1 min left      │
│ First time: downloads voice (~90 MB)   │
└────────────────────────────────────────┘
```

If the detected language has no studio voice, the panel says: "Readers will hear this post with their device's voice (Bangla). No generation needed." The ▶ Play button then previews with the device voice.

---

## 10. Player design & customisation (R9)

| Group | Fields |
|---|---|
| Layout | Skins: **Minimal**, **Card** (title + duration + speed), **Bar** (single line), **Pill** (expands on click) · width · alignment |
| Icon | Icon set: headphones, speaker, microphone, waveform, play-circle, none · icon colour · size · position |
| Colours | Accent, background, text, track, border · "Use theme colours" toggle |
| Shape | Radius, border, shadow |
| Text | Heading text, estimated duration ("6 min listen"), font: inherit theme / system |
| Controls | Speed 0.75×–2×, skip ±10 s, time display, keyboard (Space, ←/→) |
| Behaviour | Sticky mini player on scroll · remember position per post · pause other players |
| Device-voice mode | Same skins; the progress bar tracks sentences; "Voice: device" hint optional |
| Accessibility | Labelled controls, `aria-valuenow`, visible focus, reduced motion, RTL (ar/ur) |

Shortcode/block attributes allow per-instance overrides (`[flowread_voice_player skin="bar"]`). `showDownload` is removed.

---

## 11. Posts list column (R10)

- "🎧 Listen" column after **Tags** (the position marked by the owner).
- States:
  - **▶** studio audio ready: plays in a popover via the secure endpoint.
  - **⚠** outdated.
  - **🗣** device voice: language without a studio voice; click to preview.
  - **—** none, with a "Generate" link.
- Row action: "Generate audio" / "Regenerate audio".

---

## 12. Build plan: one step at a time

### VN-0 · Cleanup & foundations — S
- [ ] Rename to **Voice Narrator** everywhere; keep both shortcodes and the block name.
- [ ] `LanguageRegistry`, `TextExtractor`, `LanguageDetector` + unit tests (EN/BN/AR/JA samples).
- [ ] Remove the three unofficial engines (D-VN2).

**Done when:** a post with share buttons + a code block + Bangla text extracts as clean Bangla text only.

### VN-1 · Spike: in-browser studio voice proof of concept — S (decision gate)
Build a standalone test page in the admin that generates a 1,500-word article with Kokoro (WebGPU + WASM) and one Piper voice, then measure:
- [ ] Bundle size of runtime JS/WASM (main plugin vs companion plugin decision).
- [ ] Model download size and cache behaviour.
- [ ] Generation time on: a recent laptop (WebGPU), an older laptop (WASM only), and a mid-range Android phone.
- [ ] Audio quality (owner listening test), MP3 size, joining parts without gaps or clicks.
- [ ] Licence review of candidate Piper/Bengali voices (allowlist v1).

**Done when:** a written result table is added to this doc and the owner says go or no-go. If no-go, the free plan falls back to Device voice only, with Advanced engines later.

#### VN-1 results (measured 2026-12-02)

Setup: Edge (headless, automated) on the dev laptop (8 CPU threads, 16 GB RAM). Same 89-word English text. Generation ran in a Web Worker through FlowRead's own bundled script; no server work and no paid service.

| Engine | Mode | Speed vs real time | ≈ 1,500-word article | One-time download | Languages |
|---|---|---|---|---|---|
| **Kokoro-82M** | WebGPU, fp32 | **1.4× faster** | ~7 min | ~330 MB (cached) | English US/UK, 28 voices (F+M) |
| Kokoro-82M | WASM, q8, 4 threads ("fast mode") | 2.4× slower | ~24 min | ~90 MB | same |
| Kokoro-82M | WASM, q8, 1 thread | 3.2× slower | ~33 min | ~90 MB | same |
| **Piper** (`en_US-hfc_female-medium`) | WASM (CPU) | **2.2× faster** | **~4 min** | ~60 MB per voice | 37 locales (no Bengali/Hindi; Arabic only ar_JO) |

Other measurements:
- Model load once cached: 3–4 s.
- Kokoro bundle size added to the plugin: worker 2.1 MB + ONNX Runtime WASM 20.6 MB (≈ 6 MB compressed).
- Only data (models and voices) is fetched from huggingface.co; no remote code.
- Merging sentences into ~380-character chunks saved ~10%.
- All samples validated as real speech (proper level, natural ~30% pauses).

Conclusions:
1. In-browser generation **works** with FlowRead's own script. Nothing is needed on the server, and no API key.
2. **Kokoro** gives the most natural English but needs WebGPU to be practical. On CPU-only machines it is too slow.
3. **Piper** is fast on any computer (CPU) and covers many languages, with slightly flatter quality.
4. Proposed engine choice: **WebGPU available → Kokoro (English); otherwise → Piper.** Other languages use Piper voices that pass the licence review. Bengali/Hindi/Arabic use Device voice until an open model is found.
5. Server-side generation on typical WordPress hosting is not viable: PHP cannot run these models and shared hosts don't allow native binaries.

Pending: owner's listening test of the samples; Piper voice licence review; testing on a non-dev laptop and on Android.

#### Piper male/female verification (2026-12-02)

Method: every candidate voice generated one sentence **in its own language** in the browser. Median pitch was measured with YIN, run twice with two methods that agree: male ≈ 85–155 Hz, female ≈ 170–255 Hz. Each voice's licence was read from its official MODEL_CARD (rhasspy/piper-voices). Only licences that allow commercial use count: CC0, public domain, CC BY, CC BY-SA, Apache-2.0, Unlicense.

**✅ Both male and female, commercially usable**

| Language | Female | Male |
|---|---|---|
| English (US) | kristin (public domain; card says female, low pitch 140 Hz) | joe (CC0), norman, bryce, john (public domain) |
| English (UK) | alba (CC BY), cori (CC BY), southern_english_female (CC BY-SA) | northern_english_male (CC BY-SA) |
| Spanish (Spain) | mls_10246, mls_9972 (CC BY), sharvard #1 (CC BY 3.0) | davefx (CC0), carlfm (PD), sharvard #0 (CC BY 3.0) |
| French | siwis (CC BY), upmc #0 (CC BY-SA) | upmc #1 (CC BY-SA) |
| German | kerstin (CC0) | thorsten (CC0) |
| Polish | gosia (CC0) | darkman, mc_speech (CC0), mls_6892 (CC BY) |
| Dutch | mls_5809, mls_7432 (NL, CC BY) | rdh (Belgian Dutch, CC0) |
| Portuguese | tugão (Portugal, CC0) | faber (Brazil, CC0) |

English also has **Kokoro** (Apache-2.0): many US/UK female and male voices when WebGPU is available.

**⚠️ Needs one more check**

| Language | Status |
|---|---|
| Italian | Female paola (CC0) ✅. Male riccardo: M-AILABS licence to confirm; pitch borderline (162 Hz). |
| Russian | Male denis (CC0, 161 Hz, likely male). Female candidate dmitri (CC0) measured 185 Hz: **owner listening check**. irina: licence unknown ✗. |
| Spanish (Mexico) | Female claude (Apache-2.0) ✅. ald (Unlicense) borderline 163 Hz. |
| Arabic | Male kareem only; licence "see URL" to confirm. No female voice. |

**❌ Only one gender, or no usable licence**

| Language | Status |
|---|---|
| Vietnamese | Female vais1000 (CC BY) only |
| Swedish | Male nst (CC0) only |
| Persian | Male amir (CC0) only |
| Ukrainian | ukrainian_tts (CC0): all 3 speakers measured female-range |
| Turkish | dfki is non-commercial; fahrettin/fettah have no licence file |
| Chinese | huayan licence unknown |

**Excluded for licence:**
- Non-commercial: hfc_female, hfc_male, ryan, pavoque, ruslan, dfki, vivos.
- All rights reserved: en_GB alan.
- AGPL: fr tom.
- Likely non-commercial: en_US lessac (Blizzard licence).
- To verify: en_US amy, en_GB jenny_dioco.

**Runtime notes:**
- Several 16 kHz low/x_low models fail in this library (OrtRun error): fr gilles, fr mls_1840, pt_BR edresson, vi 25hours/vivos, uk lada.
- The library always uses speaker 0. Our runner must pass the speaker id, which unlocks commercially-usable **multi-speaker** models with many male + female voices: LibriTTS-R (en_US, 904 speakers, CC BY), VCTK (en_GB, 109), MLS (French 125, German 236, Dutch 52; CC BY). This was proven on sharvard and upmc.
- Bonus: `de_DE-thorsten_emotional` (CC0) has 8 emotion speakers (neutral, amused, angry, surprised, whisper…), a free option for emotion in German.

Raw results: `gender-results-yin.tsv` (dev scratch).

### VN-2 · Studio engine + upload pipeline — M
- [ ] `EngineInterface` v2 (client-side engines declare voices, languages, licence).
- [ ] Web Worker running Kokoro/Piper; silence insertion; lamejs MP3 encoding.
- [ ] REST `voice/prepare`, `voice/upload`, `voice/finish`, `voice/cancel`, `voice/delete`; resume; part validation.
- [ ] `text_hash`, outdated detection on `save_post`.

**Done when:** a 5,000-word English post generates on a WASM-only machine with live progress, survives a page reload (resume), and is flagged outdated after editing.

### VN-3 · Secure storage & streaming — M
- [ ] Private folder, random names, AES-256-CTR with range decrypt, HMAC.
- [ ] Token endpoint (rate-limited) + stream handler (Range, headers, hot-link check).
- [ ] Legacy MP3 migration; cleanup on post delete and uninstall; Site Health checks.

**Done when:** direct file access gives 403 or ciphertext; a bad or expired signature gives 403; seeking works on Chrome, Firefox and Safari/iOS; it works on a fully cached page.

### VN-4 · Device voice player (Layer 2) — S
- [ ] Web Speech API controller: sentence queue (avoids Chrome's long-utterance cut-off), voice matching by language + gender, rate, pause/resume, sentence highlight.
- [ ] Automatic fallback when no studio audio or no studio voice for the language; `device_only` mode.

**Done when:** a Bangla post plays on Android Chrome and Edge desktop with no generation, through the same player UI.

### VN-5 · Editor panel — M
- [ ] Sidebar panel + classic meta box, one JS controller.
- [ ] Language auto/override, studio/device indicator, voice male/female + sample, speed, custom text.
- [ ] Generate (worker) with progress, ETA, cancel/resume; play (secure); regenerate; delete; outdated warning.

**Done when:** the full flow (write → generate → play → edit → regenerate → delete) works in both editors without a reload.

### VN-6 · Posts list column — S
- [ ] Column after Tags; ▶ / ⚠ / 🗣 / — states; popover player; row actions.

### VN-7 · Player redesign & customisation — L
- [ ] New markup + CSS variables; 4 skins; icon set; speed, skip, keyboard; sticky mini player; remember position; RTL; reduced motion.
- [ ] Settings groups (§10) with live preview for every skin; block + shortcode attributes.

**Done when:** every setting shows in the preview and on the frontend; keyboard/screen-reader pass; looks right in Twenty Twenty-Five, Astra and GeneratePress.

### VN-8 · Hardening & release — S
- [ ] Readme: model download from Hugging Face (what, when: only in the editor), voice licences/credits, no reader data sent anywhere. Privacy text via `wp_add_privacy_policy_content`.
- [ ] Help & Guides entries + FAQ ("Why does the first generation download a voice?").
- [ ] Test matrix: PHP 7.4/8.3, Apache + nginx, Chrome/Firefox/Safari/iOS/Android, EN/BN/AR posts, cached pages. Plugin Check clean.

### VN-9 · Advanced engines (later, owner's own key) — M each
- [ ] Google Cloud TTS, Azure AI Speech (emotion styles, multilingual voices), then OpenAI / ElevenLabs. Same pipeline: the server synthesizes instead of the browser; storage, security and player are unchanged.

---

## Implementation status (2026-12-02)

Owner decisions: Piper as the studio engine; 7 studio languages (8 incl. English US/UK) with male + female voices; all other languages use the device voice; the settings page shows which is which.

| Area | Files | Tested |
|---|---|---|
| Piper runner + MP3 (own worker, speaker id, speed, Cache Storage) | `tools/voice-studio/src/worker.js` → `assets/voice-studio/` | ✅ Browser: valid MP3, decodes to exact length, ~3× faster than real time; multi-speaker #1 male verified; Unicode voice path OK |
| Languages & voices | `LanguageRegistry.php` | ✅ Pitch + licence verified; default English female changed to Cori (Kristin is low-pitched) |
| Language detection | `LanguageDetector.php` | Lint |
| Text extraction | `TextExtractor.php` | Lint; live device-mode text OK |
| Encrypted storage + signed streaming | `AudioVault.php`, `Audio.php` | ✅ 300 random CTR-range tests; full + 5 Range streams byte-identical; tampered, expired, other-post and cross-site requests → 403 |
| REST API | `RestController.php` | ✅ Live: editor routes 401 when logged out, token 404 without audio |
| Player (studio + device, 4 skins, speed, skip, mini, resume) | `Player.php`, `Frontend.php`, `assets/app/js|css/voice-narrator-player.*` | ✅ Live site: device mode speaks, no audio URL in HTML, no JS errors, mini player shows when off-screen |
| Editor panel (block + classic) | `Editor.php`, `assets/admin/js/voice-narrator-editor.js` | ⚠️ Not yet run in a logged-in editor (auto-login for tests was not permitted): **owner test pending** |
| Posts list column | `ListColumn.php`, `voice-narrator-list.js` | ⚠️ Owner test pending |
| Settings page + voice test | `VoiceNarrator.php`, `voice-lab.js` | ✅ Renders without PHP errors (harness); voice test in the browser pending in real admin |
| Block | `Block.php`, `blocks/voice-narrator/*` | Lint |
| Cleanup | `before_delete_post`, `uninstall.php` (opt-in) | Lint |

Removed: `Engines/*` (StreamElements, Google Translate, Edge), `Ajax.php`, `MetaBox.php`, old admin JS/CSS.

Known limits / next:
- Studio audio is generated from the **last saved** version. The block editor saves automatically before generating; in the classic editor, save first.
- The editor's browser tab must stay open while generating (≈1 min per 1,000 words on a normal laptop, plus a ~60 MB voice download the first time).
- Plugin zip grows by ≈12 MB (ONNX Runtime 3 MB + eSpeak data 9 MB compressed). If WP.org objects, move `assets/voice-studio` into a companion plugin.

## 13. Risks

| Risk | Mitigation |
|---|---|
| Runtime bundle too large for the main plugin | Measured in VN-1; companion plugin "FlowRead Voice Studio" if needed. |
| Slow generation on old computers | Benchmark + ETA before generating; WebGPU when available; resume support; "Device voice" always available as an instant alternative. |
| Voice licence problems | Per-voice allowlist with licence recorded; only commercial-use licences; credits in the readme. |
| Hugging Face download unavailable | Clear error message; retry; device voice fallback. |
| Device voices vary by reader | Clearly labelled as device voice; studio voice recommended for important languages. |
| Page cache serves stale player | No URL in HTML; token fetched on play. |

---

## 14. Side findings (Word Counter backlog)

From the owner's editor screenshot (2026-12-02):
- The floating word-count badge covers the editor sidebar panels.
- Editor count (2,464) ≠ posts-list column (2,238): the JS and PHP counting rules differ. Fix with one shared rule (audit B-02).

---

## Sources (checked 2026-12-02)

- kokoro-js (Apache-2.0, voices list): [npm](https://npmjs.com/package/kokoro-js), [README](https://cdn.jsdelivr.net/npm/kokoro-js@1.2.0/README.md)
- Piper in the browser: [Mintplex-Labs/piper-tts-web](https://github.com/Mintplex-Labs/piper-tts-web), [diffusionstudio/vits-web](https://github.com/diffusionstudio/vits-web); voice licences vary: [PYTHAI/voaice](https://huggingface.co/PYTHAI/voaice)
- Bengali open models (licences to verify): [nahidbrur/tts_bn_vits_female](https://huggingface.co/nahidbrur/tts_bn_vits_female/blob/main/README.md), [bangla-speech-processing/bangla_tts_male](https://huggingface.co/bangla-speech-processing/bangla_tts_male)
- Edge endpoint block report: [Edge TTS Firefox add-on](https://addons.mozilla.org/firefox/addon/edge-tts/)
- Advanced engines pricing (for VN-9): [Google TTS](https://cloud.google.com/text-to-speech/pricing), [Azure Speech](https://azure.microsoft.com/en-us/pricing/details/speech/)
