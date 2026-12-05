=== Malvyn AI Lip Sync ===
Contributors: malvyn
Tags: lip sync, dubbing, ai video, localization, media
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Record once, sell in every language: lip sync any talking video to a new voice or language, right from your WordPress site.

== Description ==

**Record once, sell in every language.**

Film your lesson, your pitch, your walkthrough — once. Then give Malvyn AI Lip Sync the same video and a new audio track, in Spanish, French, Mandarin, or any voice you have, and get back the same video with the speaker's lips matched to the new audio. One take becomes every market you serve, without a reshoot, a studio day, or a new recording session.

**What it does**

Give it a video of one person talking, plus the audio you want them to say. The plugin sends both to the Malvyn generation service, keeps an eye on the job in the background (WP-Cron, every two minutes), and delivers the finished clip straight into your site's own Media Library, ready to drop into any post or page.

Dubbing leads, but the same tool covers the everyday fixes:

* **Re-voicing** — a flubbed line, an outdated price, a name said wrong: fix the words, keep the take. No reshoot.
* **A different voice** — your narration read the way you want it, matched to the person on screen.
* **And yes, singing** — a performance video can carry a new vocal take, or a song can travel into another language.

**The honest limits, up front**

* **Clips up to 60 seconds per job.** The audio sets the length; longer work is split into clips.
* **Quality follows the source.** A clear, front-on face in steady light syncs beautifully. A profile shot in bad light will not — the form inside the plugin tells you what makes a good source before you spend a credit.
* **The charge is measured, never estimated.** Lip Sync costs 2 credits per 10 seconds of audio; the service measures your audio's real duration and the exact charge is confirmed when the job is accepted. A full 60-second clip costs 12 credits.

**The trust lines, in plain language**

* **Failed job = automatic full credit refund.** If a job fails, every credit it was charged comes back automatically. No forms, no tickets, no chasing.
* **Your finished media lives on your site.** Completed clips are stored in your own Media Library, under your control — uninstalling this plugin never deletes them.
* **Prepaid credits, no surprises.** Jobs draw against the prepaid credit balance on your Malvyn account. Credits are good for 24 months from purchase. When the balance can't cover a job, nothing is charged and no job is started — the plugin shows you your balance and the shortfall instead.

**Make it yours**

The widget's appearance is set in the plugin settings, not in code: accent colour, layout (standard or compact), and the action button's label (the default is "Create"). Place it anywhere with the Gutenberg block or the `[malvyn_ai_lip_sync]` shortcode. Who may lip sync is role-based — editors and above by default, adjustable in settings, because lip sync spends account credits.

Looking to generate brand-new videos from text instead? That's the companion plugin, Malvyn AI Video Generator — the two run happily side by side on the same account and the same credit balance.

== Installation ==

1. Upload the `malvyn-ai-lip-sync` folder to `/wp-content/plugins/`, or install the plugin through the WordPress plugins screen.
2. Activate the plugin.
3. Go to **Malvyn AI Lip Sync → Settings**, paste your API key, save, and press **Test connection** to confirm your account name and credit balance.
4. Set who may lip sync and the design options.
5. Add the **Malvyn AI Lip Sync** block to any page, or use the `[malvyn_ai_lip_sync]` shortcode.

== Frequently Asked Questions ==

= How long can a clip be? =

Up to 60 seconds per job. The audio track sets the length — if your audio runs longer, split it and sync the video in matching clips.

= How much does a lip sync cost? =

2 credits per 10 seconds of audio. The service measures the audio's real duration when the job is submitted, and the exact charge is shown when the job is accepted — a 10-second clip costs 2 credits, a 25-second clip costs 6, and a full 60-second clip costs 12.

= How long are credits good for? =

Credits are good for 24 months from purchase. We email you a warning 90 days, and again 30 days, before any balance is due to lapse — an expiring balance never arrives as a surprise. Loading up is simple: a $40 first load (20 credits), then $10 increments (5 credits each) whenever you need them, with volume packs at 500 credits ($1,000) and 2,000 credits ($3,600) for heavy users.

= How do I provide the video and audio? =

Upload each file, pick it from your Media Library, or paste a URL — whichever suits you. Uploaded and picked files live in your Media Library like any other attachment, and their URLs are what the service works from.

= What makes a good source video? =

One person, face visible and looking at the camera, front-on rather than in profile, in steady, even light. The widget repeats this guidance right on the form. A clear source syncs well; a profile shot in bad light does not, and we'd rather tell you that before you spend credits.

= What happens if a job fails? =

Its credits are refunded in full, automatically, by the service. The job list in the widget and in the admin shows the failure and the refund amount — you never need to ask.

= Where are finished clips stored? =

In your own site's Media Library, as regular attachments. They stay there even if you deactivate or uninstall the plugin.

= What is sent to the service? =

The source video URL and the audio URL you provide, so the service can sync your clip. Finished media is then downloaded back to your site. See the External Services note below.

= Who can use the widget? =

Signed-in users at or above the role you choose in settings — editors and above by default. Visitors who are not signed in see a sign-in notice, never the widget.

= Can my visitors lip sync their own videos on my site? =

Not with this plugin — Malvyn AI Lip Sync is the creator's tool: you lip sync for your own site. A companion plugin for selling lip sync to your visitors is a separate product.

= Does this work alongside Malvyn AI Video Generator? =

Yes. The plugins are independent, share one Malvyn account and one credit balance, and can be active on the same site at the same time.

== External Services ==

This plugin connects to the Malvyn generation service (store.malvyn.ai) to lip sync your media. When you submit a job, the source video URL and the audio URL you provide are sent to the service over HTTPS, authenticated with your account's API key — the service retrieves the media from those URLs, measures the audio duration, processes the job, reports its status, and provides the finished file, which the plugin downloads into your Media Library. Credit balance, rates, charges, and refunds are managed by the service; the plugin displays them and never extends credit of its own.

Malvyn generation service Terms of Service: https://store.malvyn.ai/terms
Malvyn generation service Privacy Policy: https://store.malvyn.ai/privacy

== Screenshots ==

1. The lip sync widget on a page: the guidance column (what makes a good source, the 60-second cap, the exact cost rule), the source video and audio fields, and your job list below.
2. Settings and connection: paste your API key, test the connection, and see your account balance and the Lip Sync rate. Choose who may lip sync and the design options.
3. The Jobs screen lists every lip sync with its status, what was charged and what was refunded — failed jobs are refunded in full, automatically.
4. Finished clips are delivered into your WordPress Media Library, like any other upload, and stay there even if the plugin is removed.

== Changelog ==

= 1.0.0 =
* Initial release: Lip Sync as a focused, single-service plugin.
* Record once, sell in every language: dub any talking video to a new voice or language; re-voicing and vocal-take swaps use the same form.
* Gutenberg block and `[malvyn_ai_lip_sync]` shortcode sharing one widget UI, with the good-source guidance and the 60-second cap on the form itself.
* WP-Cron job polling with automatic Media Library import.
* Automatic full-refund display for failed jobs.
* Owner design controls: accent colour, layout, button label.
