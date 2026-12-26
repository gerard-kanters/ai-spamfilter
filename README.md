# AI Spamfilter

- Author: [Gerard Kanters](https://github.com/gerard-kanters)
- Contributors: gkanters
- Tags: spam, contact form, comments, anti-spam, artificial intelligence
- Requires at least: 6.2
- Tested up to: 7.2
- Requires PHP: 8.1
- Stable tag: 1.5.1
- License: GPLv2 or later
- License URI: https://www.gnu.org/licenses/gpl-2.0.html

Judges contact form entries, comments and newsletter sign-ups with fixed rules and the AI model of your choice.

## Description

AI Spamfilter catches the spam that gets past reCAPTCHA and keyword lists, such as sales pitches written by people.

1. The checks of the form plugin itself (reCAPTCHA, keywords, honeypot) run first.
2. Fixed rules catch random characters, Gmail addresses full of dots and, for the newsletter, series of unconfirmed sign-ups from one domain.
3. What is left goes to an AI model, which answers with a verdict, a confidence and a reason.

Spam from forms is not refused but set aside. The visitor sees the normal confirmation, and you can release an entry with one click. The emails are then sent after all.

### Supported plugins

* [Contact Form 7](https://wordpress.org/plugins/contact-form-7/): email held back; with [Flamingo](https://wordpress.org/plugins/flamingo/) the message is also in its spam folder
* [WPForms](https://wordpress.org/plugins/wpforms-lite/): email held back, connected services skipped
* [Fluent Forms](https://wordpress.org/plugins/fluentform/): entry gets the status "spam"
* [Ninja Forms](https://wordpress.org/plugins/ninja-forms/): email held back, submission in the trash
* [Formidable Forms](https://wordpress.org/plugins/formidable/): entry in its spam folder (version 7 or later), otherwise email held back
* [Forminator](https://wordpress.org/plugins/forminator/): email held back, entry gets the status "spam"
* [Jetpack Forms](https://wordpress.org/plugins/jetpack/): response in its spam folder
* Gravity Forms: entry in its spam folder
* Elementor Pro forms: email held back
* WordPress comments and product reviews: comment in the spam folder
* [Subscribe2](https://wordpress.org/plugins/subscribe2/) newsletter: sign-up refused; unsubscribing always works

The integrations with Gravity Forms and Elementor Pro follow their documented hooks but have not been tested with the real, paid plugins. WPForms was tested with the Lite version.

### Good to know

* Only forms with a message field are judged.
* Comments by users who can write posts are not checked. A released comment goes to the moderation queue.
* Comments that were already waiting for approval without a verdict are checked every hour, so spam from before the installation or from while the AI model was unreachable also moves to the spam folder.
* If the AI model cannot be reached, gives an unreadable answer, or the daily limit is reached, the entry goes through.
* With Contact Form 7, Forminator and Elementor Pro, services connected to the form (such as a CRM or mailing list) still receive an entry that was judged as spam.
* File attachments are not kept with emails that are held back.

### Settings

* **API provider:** the AI connectors of WordPress 7, OpenRouter, OpenAI, DeepSeek, Groq, DeepInfra, or any other API that is compatible with OpenAI's `/chat/completions`.
* **About this site:** a short description that helps the model tell customer questions from advertising.
* **Threshold:** how certain the model must be (default 80%; at least 90% for the newsletter).
* **AI checks per day:** limits the cost when a bot floods the form (default 200).
* **Keep log:** how long verdicts are kept (default 90 days).

If [AI Translate](https://wordpress.org/plugins/ai-translate/) is installed, its API keys, models and website context are used for everything you leave empty.

## External services

This plugin sends text to the AI provider that you choose on the settings page, to judge whether it is spam. Nothing is sent until you have saved the settings of this plugin and an API key is available: one you enter, one from Settings > Connectors, or one from the AI Translate plugin. You can switch off the AI check separately for forms, comments and the newsletter.

What is sent, each time a visitor submits something:

* Contact forms: the text, choice and URL fields. Email fields and fields recognized as a name are left out. Email addresses and phone numbers in the text are replaced; other personal details in the text are not.
* Comments: the text, the website of the visitor and the title of the post. The name and email address are left out.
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

Mention this processing in your privacy statement.

## Installation

1. Upload the zip file under Plugins > Add New > Upload Plugin and activate the plugin.
2. Go to Settings > Spam filter.
3. Choose an API provider. With WordPress 7.0 or later you can use the keys under Settings > Connectors; for other providers, enter an API key.
4. Fetch the models, pick one and test it.
5. Save. The AI check starts only after you have saved.

## Frequently Asked Questions

### Does it cost anything?

The plugin is free. You pay your AI provider for the requests. The number of AI checks per day is limited, by default to 200.

### What does the plugin store?

A log with a reference to each entry, the verdict and the reason. It also contains the email address of newsletter sign-ups and the full text of emails that are held back. That text is removed when you release the email or when the log entry expires, after 90 days by default.

### In which languages is it available?

The admin page is available in English and Dutch and follows the language of the WordPress user. The reasons given by the AI model are written in the language of the site. Visitors can write in any language.

### What happens when I delete the plugin?

The settings and the log are removed, including emails that are still held back.

## Changelog

### 1.5.1

* Also checks comments that are already waiting for approval and moves spam among them to the spam folder.
* Leaves spam out of the All list of entries in Fluent Forms; it is still listed under Spam.

### 1.5.0

* Adds the AI connectors of WordPress 7 as a provider, so no separate key is needed.
* Starts the AI check only after the settings have been saved.
* Gives the AI model its instructions in English and asks for reasons in the language of the site.

### 1.4.0

* Changes the plugin name to AI Spamfilter. Settings of earlier versions are not carried over.

### 1.3.1

* Passes the checks of the Plugin Check plugin.

### 1.3.0

* Adds Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Formidable Forms, Forminator, Elementor Pro, Jetpack Forms and comments.

### 1.2.0

* Makes the admin page available in English and Dutch.

### 1.1.0

* Adds a choice of API provider and model.
