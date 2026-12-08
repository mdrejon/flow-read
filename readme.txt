=== FlowRead – Smart Reading Experience for Websites ===
Contributors: sydurrahman
Tags: reading progress bar, reading time, word counter, text to speech, audio
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Reading progress bar, read time, word counter and free AI voice narration (text to speech) that runs in your browser. No API key.

== Description ==

**FlowRead** turns your posts into a better reading experience. Show readers how far they have scrolled and how long an article takes, keep writers on target with a live word counter, and let visitors listen to your posts with free, natural AI voices.

Every feature has its own on/off switch on the FlowRead dashboard, a settings page with a live preview, and a step-by-step guide.

### Features

✨ **Reading Progress Bar**

- A thin bar that fills as the visitor scrolls, fixed at the top or bottom of the screen.
- Solid or gradient style, adjustable thickness, bar, gradient-end and track colours.
- Show it on the content types you choose, or on every page.

⏱️ **Article Read Time**

- Estimated reading time ("Estimated reading time: 5 minute read") before or after the post content.
- Your own reading speed (words per minute) and your own text before and after the number.
- Choose the post types and the page types (single post, blog/home page, archives) where it shows.
- Font size, inner and outer spacing, background and text colours.

🔢 **Dynamic Word Counter**

- **Post editor:** a live word count in the block editor and the classic editor, with minimum and maximum limits, a status label (Too short / Within range / Too long) and a progress bar. Publishing can be blocked until the post is within range.
- **Posts list:** an optional "Word Count" column.
- **Post content (new):** show each post's word count to visitors on the post types you choose. Works with any theme, no CSS selector needed.
- **Frontend fields:** add CSS selectors to put a live counter on comment, review or any other form field, with min/max limits that stop the form from being submitted until the text is within range. A selector can also point at any page element to show the word count of its content.
- Inline display, or a floating badge in the corner you choose. Colours, font size and counting rules (ignore HTML, shortcodes or numbers) are all yours to set.

🎧 **Voice Narrator (free AI narration)**

- Generate natural male or female narration in the post editor with free, open-source voices that run in your browser: no API key, no subscription, no per-character fees.
- Three hand-picked English studio voices: Cori (female, UK), Kristin (female, US) and Joe (male, US).
- Works on any host: no special server setup, no `.mjs` or `.wasm` MIME types to configure.
- The player shows only on posts that have generated audio. Optionally, other languages can fall back to the reader's device voice.
- Audio is generated once, stored encrypted on your own site and reused for every visitor. It plays only through short-lived signed links, with no download button.
- Voice models are downloaded once to your server, so editors don't fetch them again on every visit.
- A player that fits your design: Card, Minimal, Bar or Pill skin, speed control, ±10 s skip, a mini player while scrolling, and "resume where you stopped".
- Place the player automatically, with the **Voice Narrator Player** block, or with the `[flowread_voice_player]` shortcode.
- A "Listen" column in the posts list shows which posts already have audio.

### Why FlowRead?

1. **Keep readers engaged** – progress bars and read times set clear expectations, so visitors read further.
2. **Reach more people** – listeners, commuters and readers with low vision can enjoy your English posts as audio.
3. **Consistent content length** – editors see exactly where they stand against your word limits.
4. **Free where others charge** – voice narration runs on open-source voices, not a paid API.
5. **Lightweight** – each feature loads its files only on the pages where it is switched on.
6. **Clean uninstall** – deleting the plugin removes its downloaded voices and, if you choose, its generated audio.

### Perfect For

- Blogs, news and magazine sites
- Educational and documentation sites
- Long-form content publishers
- Multi-author sites with length guidelines
- Review and community sites with frontend forms
- Any site that wants to offer posts as audio

== Installation ==

1. In your WordPress admin, go to **Plugins → Add New**, search for **FlowRead** and click **Install Now**, then **Activate**. (Or upload the `flowread` folder to `/wp-content/plugins/` and activate it from the **Plugins** menu.)
2. Open **FlowRead** in the admin menu. The dashboard lists every feature with an on/off switch.
3. Switch on the features you want and open each one to configure it. The live preview shows your changes before you save.
4. For Voice Narrator, open a post in the editor, pick a voice in the **Voice Narrator** panel and click **Generate**. The player appears on the post once the audio is ready.

== Frequently Asked Questions ==

= Does FlowRead slow down my website? =
No. Each feature loads its scripts and styles only where it is switched on and configured to show.

= Is the Voice Narrator really free? =
Yes. The voices are open-source Piper models that run inside the editor's browser. There is no API key, no account and no usage fee. The audio file is saved on your own site.

= Which voices and languages are included? =
Three English studio voices: Cori, Kristin and Joe. Posts in other languages can use the reader's device voice if you turn on that fallback in the Voice Narrator settings (off by default).

= Do I need to configure my server for the Voice Narrator? =
No. All files the voice engine needs are loaded in a way that works whatever MIME types your server or CDN sends.

= Can visitors download the audio? =
The player has no download button, and the audio is stored encrypted and served only through short-lived signed links.

= How do I show the word count of my posts to visitors? =
Go to **FlowRead → Word Counter → Frontend**, and pick the post types under **Post content**. The count appears on those single posts, inline below the content or as a floating badge, depending on your display setting. It works with any theme.

= How do I add a word counter to my comment form? =
Go to **FlowRead → Word Counter → Frontend**, and add `#comment` (or your field's CSS selector) under **CSS selectors**. Set minimum or maximum words to stop comments that are too short or too long.

= My frontend word counter doesn't appear. What should I check? =
Make sure the Word Counter is switched on, then check that you picked a post type under **Post content** or that your CSS selector matches an element on that page. Selectors that match nothing are skipped silently. Your theme must also show the field (for example, the comment form).

= Can I customise the colours? =
Yes. The progress bar, read time box, word counter and voice player all have their own colour settings.

= Can I change the words per minute for the reading time? =
Yes. Set your own reading speed in the Article Read Time settings.

= Can I choose where each feature appears? =
Yes. Each feature lets you choose the post types (and, for read time, the page types) where it shows.

= Is it mobile-friendly? =
Yes. All features are responsive and work on phones and tablets.

= What happens to my data when I delete the plugin? =
Downloaded voice models are always removed. Generated narration audio is kept by default, so you never lose it by accident. Turn on **Delete audio when FlowRead is deleted** in the Voice Narrator settings to remove it as well.

== Screenshots ==

1. FlowRead dashboard: every feature with its own on/off switch, active features and audio narration count at a glance.
2. Reading Progress Bar: position, content types, solid or gradient style, thickness and colours, with live preview.
3. Article Read Time: post and page types, position, reading speed and text, with live preview.
4. Dynamic Word Counter: post types, word count column and min/max word limits, with a live counter to test.
5. Voice Narrator: where the player appears, the no-audio behaviour and the free studio voices, with a live player preview.

== Changelog ==

= 1.1.0 =
* New: Voice Narrator – free AI narration with open-source Piper voices that run in the editor's browser (no API key). Three English studio voices (Cori, Kristin, Joe) and an optional device-voice fallback.* New: Narration audio is stored encrypted on your site and played only through short-lived signed links.
* New: Voice library – voice models are downloaded once to your server; generation runs in parallel for faster results.
* New: Voice Narrator player with Card, Minimal, Bar and Pill skins, speed control, ±10 s skip, mini player, resume playback, a "Voice Narrator Player" block and the `[flowread_voice_player]` shortcode.
* New: "Listen" column in the posts list.
* New: Word Counter can show each post's word count to visitors on chosen post types, in any theme (no CSS selector needed).
* New: Word Counter CSS selectors can now point at any page element (counts its content), not only form fields. Selectors that match nothing, or are invalid, are skipped.
* New: Completely redesigned admin – a dashboard with an on/off switch per feature, settings pages with live preview, Help & Guides page and a modern colour picker.
* Improved: Floating word counter badge stays fixed in the chosen screen corner for page content.
* Improved: Reading Progress Bar – track colour setting, and with no content type selected the bar shows on every page.
* Improved: Article Read Time – page type choice, spacing, colour and font size settings.
* Improved: Frontend scripts are refreshed automatically after updates (no stale cached files).
* Fix: Folder name case (`app/Addons`) for servers with case-sensitive file systems.
* New: Clean uninstall – removes downloaded voice models, and generated audio too when "Delete audio when FlowRead is deleted" is on.
* Tested with WordPress 7.1.

= 1.0.4 =
* Added: Appsero SDK
* Update: readme.txt file

= 1.0.3 =
* New: Dynamic word counter feature

= 1.0.2 =
* Fix: Use wp_enqueue functions for all assets

= 1.0.1 =
* Fix: Rightful owner issue
* Fix: Text domain issue

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.1.0 =
Big update: free AI Voice Narrator, a redesigned admin with per-feature switches, and a post content word count for visitors. Your existing settings are kept.

== Development ==

**Requirements:**

- PHP 7.4 or higher
- WordPress 6.0 or later

**Built with:**

- Object-oriented PHP with PSR-4 autoloading (Composer)
- WordPress coding standards
- Vanilla JavaScript admin (no build step); the Voice Narrator runtime is built from `tools/voice-studio`

== Support ==

For support, feature requests or bug reports, please use the plugin's support forum: https://wordpress.org/support/plugin/flowread/

== External services ==

**Hugging Face (voice models for Voice Narrator)**
The first time a voice is used (when an editor generates audio or plays a voice sample), your server downloads the selected open-source Piper voice model (a `.onnx` file and its `.json` settings) from `https://huggingface.co/rhasspy/piper-voices` and stores it in `wp-content/uploads/flowread-voices`. After that, editors' browsers load the voice from your own site.
No post text, personal data or site data is sent: the download is a plain file request. Readers never contact Hugging Face; they stream the audio stored on your own site.
Hugging Face terms: https://huggingface.co/terms-of-service, privacy: https://huggingface.co/privacy.

All speech synthesis happens inside the editor's browser. FlowRead does not send post content to any text-to-speech service.

== Privacy Policy ==

FlowRead - Smart Reading Experience for Websites uses [Appsero](https://appsero.com) SDK to collect some telemetry data upon user's confirmation. This helps us to troubleshoot problems faster and make product improvements.

Appsero SDK **does not gather any data by default.** The SDK only starts gathering basic telemetry data **when a user allows it via the admin notice**. We collect the data to ensure a great user experience for all our users.

Integrating Appsero SDK **DOES NOT IMMEDIATELY** start gathering data, **without confirmation from users in any case.**

Learn more about how [Appsero collects and uses this data](https://appsero.com/privacy-policy/).

== Credits ==

- Developed by Sydur Rahman
- Admin colour picker: [Coloris](https://github.com/mdbassit/Coloris) by Momo Bassit, MIT License (bundled in `assets/vendor/coloris`)
- Voice Narrator runtime (bundled in `assets/voice-studio`, source and build script in `tools/voice-studio`): Piper (MIT), ONNX Runtime Web (MIT), piper-wasm phonemizer (MIT, includes eSpeak NG data, GPL-3.0), lamejs MP3 encoder (LGPL-3.0). See `assets/voice-studio/THIRD-PARTY-LICENSES.txt`.
- Voice models: open-source Piper voices whose dataset licences allow commercial use (CC0, public domain, CC BY, CC BY-SA). Each voice and its licence is listed in `app/Addons/VoiceNarrator/LanguageRegistry.php`.

== License ==

This plugin is licensed under the GPL-2.0+ License.
You are free to use, modify and distribute this plugin under the terms of the GPL-2.0+ license.
