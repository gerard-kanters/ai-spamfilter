=== AI Spamfilter ===
Contributors: gkanters
Tags: spam, contact form, comments, anti-spam, artificial intelligence
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Judges contact form entries, comments and newsletter sign-ups with fixed rules and the AI model of your choice.

== Description ==

AI Spamfilter catches the spam that gets past reCAPTCHA and keyword lists, such as sales pitches written by people. Fixed rules run first. What is left goes to an AI model, which answers with a verdict, a confidence and a reason.

Spam from forms is not refused but set aside. The visitor sees the normal confirmation, and you can release an entry with one click. The emails are then sent after all.

= Supported =

* Contact Form 7 (also with Flamingo)
* WPForms
* Fluent Forms
* Ninja Forms
* Formidable Forms
* Forminator
* Jetpack Forms
* Gravity Forms
* Elementor Pro forms
* WordPress comments and product reviews
* Subscribe2 newsletter sign-ups

The integrations with Gravity Forms and Elementor Pro follow their documented hooks but have not been tested with the real, paid plugins.

= Good to know =

* Only forms with a message field are judged.
* If the AI model cannot be reached or the daily limit is reached, the entry goes through.
* With Contact Form 7, Forminator and Elementor Pro, services connected to the form still receive an entry that was judged as spam.
* File attachments are not kept with emails that are held back.
* The admin page is available in English and Dutch.

== External services ==

This plugin sends text to the AI provider that you choose on the settings page, to judge whether it is spam. Nothing is sent until you have saved the settings of this plugin and an API key is available: one you enter, one from Settings > Connectors, or one from the AI Translate plugin. You can switch off the AI check separately for forms, comments and the newsletter.

What is sent, each time a visitor submits something:

* Contact forms: the text, choice and URL fields. Email fields and fields recognized as a name are left out. Email addresses and phone numbers in the text are replaced.
* Comments: the text, the website of the visitor and the title of the post.
* Newsletter: the email address.
* With every request: the description of your site from the settings.

When you fetch the list of models on the settings page, only your API key is sent.

The providers and their terms:

* WordPress (Settings > Connectors), from WordPress 7.0: the request goes to the provider of the model you pick, such as OpenAI ([terms and privacy](https://openai.com/policies/)), Anthropic ([terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)) or Google ([terms](https://ai.google.dev/gemini-api/terms), [privacy](https://policies.google.com/privacy)).
* OpenRouter: [terms](https://openrouter.ai/terms), [privacy](https://openrouter.ai/privacy). Requests only go to endpoints with zero data retention.
* OpenAI: [terms and privacy](https://openai.com/policies/)
* DeepSeek: [terms](https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html), [privacy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
* Groq: [terms](https://groq.com/terms-of-use), [privacy](https://groq.com/privacy-policy)
* DeepInfra: [terms](https://deepinfra.com/terms), [privacy](https://deepinfra.com/privacy)
* Custom API: any address you enter yourself. The terms of that service apply.

== Installation ==

1. Upload the zip file under Plugins > Add New > Upload Plugin and activate the plugin.
2. Go to Settings > Spam filter.
3. Choose an API provider. With WordPress 7.0 or later you can use the keys under Settings > Connectors; for other providers, enter an API key.
4. Fetch the models, pick one and test it.
5. Save. The AI check starts only after you have saved.

== Frequently Asked Questions ==

= Does it cost anything? =

The plugin is free. You pay your AI provider for the requests. The number of AI checks per day is limited, by default to 200.

= What does the plugin store? =

A log with a reference to each entry, the verdict and the reason. It also contains the email address of newsletter sign-ups and the full text of emails that are held back. Log entries are removed after 90 days by default.

= What happens when I delete the plugin? =

The settings and the log are removed, including emails that are still held back.

== Changelog ==

= 1.5.0 =
* Adds the AI connectors of WordPress 7 as a provider, so no separate key is needed.
* Starts the AI check only after the settings have been saved.
* Gives the AI model its instructions in English and asks for reasons in the language of the site.

= 1.4.0 =
* Renames the plugin from NetCare Spamfilter to AI Spamfilter. Settings of the old plugin are not carried over.

= 1.3.1 =
* Passes the checks of the Plugin Check plugin.
* Adds this readme.

= 1.3.0 =
* Adds Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Formidable Forms, Forminator, Elementor Pro, Jetpack Forms and comments.

= 1.2.0 =
* Makes the admin page available in English and Dutch.

= 1.1.0 =
* Adds a choice of API provider and model.
