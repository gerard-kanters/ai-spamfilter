# AI Spamfilter

A WordPress plugin that judges contact form entries, comments and newsletter sign-ups with fixed rules and an AI model.

- Requires WordPress 6.2 and PHP 8.1 or later
- The admin page is available in English and Dutch, and follows the language of the WordPress user

## Supported plugins

| Source | What happens to spam |
| --- | --- |
| [Contact Form 7](https://wordpress.org/plugins/contact-form-7/) | Email held back; with [Flamingo](https://wordpress.org/plugins/flamingo/) the message is also in its spam folder |
| [WPForms](https://wordpress.org/plugins/wpforms-lite/) | Email held back, connected services skipped |
| [Fluent Forms](https://wordpress.org/plugins/fluentform/) | Entry gets the status "spam" |
| [Ninja Forms](https://wordpress.org/plugins/ninja-forms/) | Email held back, submission in the trash |
| [Formidable Forms](https://wordpress.org/plugins/formidable/) | Entry in its spam folder (version 7 or later), otherwise email held back |
| [Forminator](https://wordpress.org/plugins/forminator/) | Email held back, entry gets the status "spam" |
| [Jetpack Forms](https://wordpress.org/plugins/jetpack/) | Response in its spam folder |
| Gravity Forms | Entry in its spam folder |
| Elementor Pro forms | Email held back |
| WordPress comments and product reviews | Comment in the spam folder |
| [Subscribe2](https://wordpress.org/plugins/subscribe2/) newsletter | Sign-up refused |

The integrations with Gravity Forms and Elementor Pro follow their documented hooks but have not been tested with the real, paid plugins. WPForms was tested with the Lite version.

## How it works

1. The checks of the form plugin itself (reCAPTCHA, keywords, honeypot) run first.
2. Fixed rules catch random characters, Gmail addresses full of dots and, for the newsletter, series of unconfirmed sign-ups from one domain.
3. What is left goes to the AI model, which answers with a verdict, a confidence and a reason.

**Contact forms:** spam is not refused but set aside, and the visitor sees the normal confirmation. Where the form plugin has a spam folder, the entry goes there. Otherwise the emails are held back in the log of this plugin until you release them. Only forms with a message field (textarea) are judged.

With Contact Form 7, Forminator and Elementor Pro, services connected to the form (such as a CRM or mailing list) still receive an entry that was judged as spam. File attachments are not kept with emails that are held back.

**Comments:** spam goes to the normal spam folder of WordPress. Comments by users who can write posts are not checked.

**Newsletter:** a sign-up judged as spam is refused. Unsubscribing always works.

If the AI model cannot be reached, gives an unreadable answer, or the daily limit is reached, the entry goes through.

## Installation

1. Copy the plugin to `wp-content/plugins/ai-spamfilter` and activate it.
2. Go to **Settings > Spam filter**.
3. Choose an API provider. With WordPress 7.0 or later you can use the keys under **Settings > Connectors**; for other providers, enter an API key.
4. Fetch the models, pick one and test it.
5. Save. The AI check starts only after you have saved.

If [AI Translate](https://github.com/gerard-kanters/ai-translate) is installed, its API keys, models and website context are used for everything you leave empty.

## Settings

- **API provider:** the AI connectors of WordPress 7, OpenRouter, OpenAI, DeepSeek, Groq, DeepInfra, or any other API that is compatible with OpenAI's `/chat/completions`.
- **About this site:** a short description that helps the model tell customer questions from advertising.
- **Threshold:** how certain the model must be (default 80%; at least 90% for the newsletter).
- **AI checks per day:** limits the cost when a bot floods the form (default 200).
- **Log retention:** default 90 days.

The log on the same page shows every verdict with its reason. **Not spam** releases an entry: the emails are then sent after all. A released comment goes to the moderation queue.

## Languages

English is the source language; the Dutch translation is in `languages/`. The reasons given by the AI model are written in the language of the site and are stored as they are. To add a language, translate `languages/ai-spamfilter.pot` and add the `.po` and `.mo` files to that folder.

## Privacy

- For contact forms, the text, choice and URL fields are sent to the AI provider. Email fields and fields recognized as a name are not. Email addresses and phone numbers in the text are replaced; other personal details in the text are not.
- For comments, the text, the website of the visitor and the title of the post are sent. The name and email address are not.
- For the newsletter, the email address itself is sent. This can be switched off, which leaves only the fixed rules.
- Requests to OpenRouter only go to endpoints with zero data retention. For other providers, their own terms apply.
- The log contains a reference to the entry and the reason given by the model. It also contains the email address of newsletter sign-ups, and the full text of emails that are held back. Those are removed when you release them, or when the log entry expires.

Mention this processing in your privacy statement.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
