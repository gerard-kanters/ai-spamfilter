# No More Spam

- Author: [Gerard Kanters](https://github.com/gerard-kanters)
- Contributors: gkanters
- Tags: spam, contact form, comments, anti-spam, artificial intelligence
- Requires at least: 6.2
- Tested up to: 7.2
- Requires PHP: 8.1
- Stable tag: 1.8.2
- License: GPLv2 or later
- License URI: https://www.gnu.org/licenses/gpl-2.0.html

Judges form entries, comments, registrations and newsletter sign-ups with fixed rules and AI, and keeps bots off the login page.

## Description

No More Spam catches the spam that gets past reCAPTCHA and keyword lists, such as sales pitches written by people. What is certain without AI, such as a known spam address, is stopped first and costs nothing.

1. The checks of the form plugin itself (reCAPTCHA, keywords, honeypot) run first.
2. Fixed rules catch random characters, Gmail addresses full of dots and, for the newsletter, series of unconfirmed sign-ups from one domain. For registrations and the newsletter, they also catch disposable email addresses.
3. Visitors whose IP address is almost certainly that of a spammer according to Stop Forum Spam are stopped. In doubt, the AI decides.
4. What is left goes to an AI model, which answers with a verdict, a confidence and a reason.

Spam from forms is not refused but set aside. The visitor sees the normal confirmation, and you can release an entry with one click. The emails are then sent after all.

Visitors with a known spam address are refused with a message by Fluent Forms, Contact Form 7, WPForms, Formidable Forms, Forminator and comments. With the other form plugins, their entry is set aside like other spam.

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

### Registrations, login page and XML-RPC

* **Registrations** in WordPress and on the account page of WooCommerce are checked. Refused addresses are in the log; release one and that person can register. Accounts created at the checkout are not checked.
* **Invisible check:** a script and a hidden field on the comment and registration forms of WordPress stop simple bots. Form plugins have their own.
* **Login page:** refuses bots and known spam addresses before the password is checked. Locked out? Add `define('AI_SPAMFILTER_NO_LOGIN_CHECK', true);` to wp-config.php.
* **XML-RPC:** blocks `xmlrpc.php`, except for Jetpack. Turn this off if you use the WordPress app or another service that needs it.

### Learning from your corrections

On the Verdicts tab you can choose "Not spam" for a mistake and "This is spam" for spam that came through. Marking or unmarking a checked comment as spam under Comments counts as well. The AI gets your most recent corrections as examples with every later check: at most 5 good and 5 spam messages for the forms, and the same for comments. A missed entry also moves to the spam folder with Fluent Forms and the comments of WordPress; with other form plugins only the AI learns from it. You can erase the examples in the settings.

### Cleaning up

On the Verdicts tab you can delete the selected verdicts or all spam at once. A spam entry or comment is then also permanently deleted from the form plugin or the comments, unless it is no longer marked as spam there.

### Good to know

* Only forms with a message field are judged.
* Comments by users who can write posts are not checked. A released comment goes to the moderation queue.
* Comments that were already waiting for approval without a verdict are checked every hour, so spam from before the installation or from while the AI model was unreachable also moves to the spam folder.
* Visitors without JavaScript end up in the spam folder with a comment, and cannot register or log in while those checks are on.
* If your site is behind a proxy or CDN, the address of the visitor is not known for certain and is not checked. Return it with the filter `ai_spamfilter_visitor_ip` to use the check.
* If Stop Forum Spam cannot be reached, everybody goes through to the next check.
* If the AI model cannot be reached, gives an unreadable answer, or the daily limit is reached, the entry goes through.
* With Contact Form 7, Forminator and Elementor Pro, services connected to the form (such as a CRM or mailing list) still receive an entry that was judged as spam.
* File attachments are not kept with emails that are held back.

### Settings

* **API provider:** the AI connectors of WordPress 7, OpenRouter, OpenAI, DeepSeek, Groq, DeepInfra, or any other API that is compatible with OpenAI's `/chat/completions`.
* **About this site:** a short description that helps the model tell customer questions from advertising.
* **Known spammers:** turns on the check with Stop Forum Spam, with a list of IP addresses that are never refused.
* **Trusted senders:** email addresses or domains that are always let through. The address in a form can be made up, so do not enter an address that is on your website.
* **Threshold:** how certain the model must be (default 80%; at least 90% for the newsletter).
* **AI checks per day:** limits the cost when a bot floods the form (default 200).
* **Overview by email:** a weekly summary, and a message when the AI check stops working. Off by default.
* **Keep log:** how long verdicts are kept (default 90 days).

If [AI Translate](https://wordpress.org/plugins/ai-translate/) is installed, its API keys, models and website context are used for everything you leave empty.

## External services

### AI provider

This plugin sends text to the AI provider that you choose on the settings page, to judge whether it is spam. Nothing is sent until you have saved the settings of this plugin and an API key is available: one you enter, one from Settings > Connectors, or one from the AI Translate plugin. You can switch off the AI check separately for forms, comments and the newsletter. For registrations it is off by default, because a username and an email address give the AI little to go on.

What is sent, each time a visitor submits something:

* Contact forms: the text, choice and URL fields. Email fields and fields recognized as a name are left out. Email addresses and phone numbers in the text are replaced; other personal details in the text are not.
* Comments: the text, the website of the visitor and the title of the post. The name and email address are left out.
* Newsletter: the email address.
* Registrations, if turned on: the username and the email address.
* With every request: the description of your site from the settings.
* Contact forms and comments: the first 400 characters of messages whose verdict you corrected, as examples. Email addresses and phone numbers in them are replaced.

When you fetch the list of models on the settings page, only your API key is sent.

The providers and their terms:

* WordPress (Settings > Connectors), from WordPress 7.0: the request goes to the provider of the model you pick, such as OpenAI ([terms and privacy](https://openai.com/policies/)), Anthropic ([terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)) or Google ([terms](https://ai.google.dev/gemini-api/terms), [privacy](https://policies.google.com/privacy)).
* OpenRouter: [terms](https://openrouter.ai/terms), [privacy](https://openrouter.ai/privacy). Requests only go to endpoints with zero data retention.
* OpenAI: [terms and privacy](https://openai.com/policies/)
* DeepSeek: [terms](https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html), [privacy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
* Groq: [terms](https://groq.com/terms-of-use), [privacy](https://groq.com/privacy-policy)
* DeepInfra: [terms](https://deepinfra.com/terms), [privacy](https://deepinfra.com/privacy)
* Custom API: any address you enter yourself. The terms of that service apply.

### Stop Forum Spam

With the check for known spammers, this plugin asks [Stop Forum Spam](https://www.stopforumspam.com/) whether an address is known for spam. Nothing is sent until you have saved the settings of this plugin, and you can turn this check off there. The request goes to its server in the EU, and only when somebody sends a form, comment, newsletter sign-up, registration or login, never for an ordinary visit. What is sent:

* The IP address of the visitor.
* For registrations, also an MD5 hash of the email address.

Answers are kept for up to one day, without the address itself. Nothing is reported to Stop Forum Spam. Its [terms](https://www.stopforumspam.com/legal) limit the number of requests per day and describe the use as non-commercial; ask them if you are unsure whether your site qualifies.

Mention the processing by both services in your privacy statement.

## Installation

1. Download the zip file of the [latest release](https://github.com/gerard-kanters/ai-spamfilter/releases/latest).
2. Upload the zip file under Plugins > Add New > Upload Plugin and activate the plugin.
3. Go to No More Spam in the sidebar.
4. Choose an API provider. With WordPress 7.0 or later you can use the keys under Settings > Connectors; for other providers, enter an API key. The link next to the key field takes you to the page where you request one.
5. Fetch the models, pick one and test it.
6. Save. The AI check and the check for known spammers start only after you have saved.

## Frequently Asked Questions

### Does it cost anything?

The plugin is free. You pay your AI provider for the requests. The number of AI checks per day is limited, by default to 200.

### What does the plugin store?

A log with a reference to each entry, the verdict and the reason. For messages judged by the AI it also contains the first 400 characters, without email addresses and phone numbers, so that you can correct the verdict. Messages you corrected are kept as examples until newer ones replace them or you erase them. The log also contains the email address of newsletter sign-ups and registrations and the full text of emails that are held back. That text is removed when you release the email or when the log entry expires, after 90 days by default.

### In which languages is it available?

The plugin is available in English, Dutch, French, Spanish, German, Simplified Chinese, Hindi and Japanese. The admin page follows the language of the WordPress user. The reasons given by the AI model are written in the language of the site. Visitors can write in any language.

### Where does the list of disposable email addresses come from?

From [disposable-email-domains](https://github.com/disposable-email-domains/disposable-email-domains) (CC0). It is part of the plugin and is not downloaded by your site.

### What happens when I delete the plugin?

The settings, the examples and the log are removed, including emails that are still held back.

## Changelog

### 1.8.2

* Changes the plugin name from AI Spamfilter to No More Spam. Settings and log are kept if you replace the folder `ai-spamfilter` by hand; deleting the old plugin in WordPress erases them.
* Learns from your corrections: messages you mark as "Not spam" or "This is spam" go to the AI as examples.
* Adds a "This is spam" button for spam that came through.
* Adds a list of trusted senders that are always let through.
* Can send a weekly overview by email, and a message when the AI check stops working. Off by default.
* Shows a link to request an API key next to the key field, unless AI Translate already has a key for that provider.
* Adds translations in French, Spanish, German, Simplified Chinese, Hindi and Japanese.

### 1.8.1

* Leaves the AI check of registrations off by default. The other checks of registrations stay on.

### 1.8.0

* Turns on every check by default for new sites. The AI check and the check for known spammers still wait until you have saved the settings. Sites that were set up before keep their own settings.

### 1.7.1

* Puts the settings in order of importance, starting with the API provider.

### 1.7.0

* Deletes selected verdicts or all spam at once, including the spam entries themselves.
* Shows the settings and the verdicts as two tabs on one page.

### 1.6.1

* Moves the verdicts and the settings to a menu of their own in the sidebar.

### 1.6.0

* Adds a check of the IP address with Stop Forum Spam before the AI, which saves AI checks. Off by default.
* Checks new registrations in WordPress and WooCommerce.
* Refuses disposable email addresses for registrations and the newsletter.
* Adds an invisible check against bots on the comment and registration forms.
* Can keep bots off the login page and block XML-RPC. Off by default.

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
