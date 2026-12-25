# NetCare Spamfilter

A WordPress plugin that judges contact form entries ([Fluent Forms](https://wordpress.org/plugins/fluentform/)) and newsletter sign-ups ([Subscribe2](https://wordpress.org/plugins/subscribe2/)) with fixed rules and an AI model.

- Requires WordPress 6.2 and PHP 8.1 or later
- The admin page, the prompts and the reasons in the log are in Dutch

## How it works

1. The checks of Fluent Forms itself (reCAPTCHA, keywords, honeypot) run first.
2. Fixed rules catch random characters, Gmail addresses full of dots and, for the newsletter, series of unconfirmed sign-ups from one domain.
3. What is left goes to the AI model, which answers with a verdict, a confidence and a reason.

**Contact forms:** spam is not refused but set aside. The entry gets the status "spam" in Fluent Forms, no notifications are sent, and the visitor sees the normal confirmation. Only forms with a textarea are judged.

**Newsletter:** a sign-up judged as spam is refused. Unsubscribing always works.

If the AI model cannot be reached, gives an unreadable answer, or the daily limit is reached, the entry goes through.

## Installation

1. Copy the plugin to `wp-content/plugins/netcare-spamfilter` and activate it.
2. Go to **Settings > Spamfilter**.
3. Choose an API provider, enter an API key, fetch the models and pick one.
4. Test the model and save.

If [AI Translate](https://github.com/gerard-kanters/ai-translate) is installed, its API keys, models and website context are used for everything you leave empty.

## Settings

- **API provider:** OpenRouter, OpenAI, DeepSeek, Groq, DeepInfra, or any other API that is compatible with OpenAI's `/chat/completions`.
- **About this site:** a short description that helps the model tell customer questions from advertising.
- **Threshold:** how certain the model must be (default 80%; at least 90% for the newsletter).
- **AI checks per day:** limits the cost when a bot floods the form (default 200).
- **Log retention:** default 90 days.

The log on the same page shows every verdict with its reason. **Geen spam** ("not spam") releases an entry: the notification or confirmation email is then sent after all.

## Privacy

- For contact forms, the text, choice and URL fields are sent to the AI provider. The name and email fields are not. Email addresses and phone numbers in the text are replaced; other personal details in the text are not.
- For the newsletter, the email address itself is sent. This can be switched off, which leaves only the fixed rules.
- Requests to OpenRouter only go to endpoints with zero data retention. For other providers, their own terms apply.
- The log does not contain form text, only a reference to the entry and the reason given by the model. For newsletter sign-ups it contains the email address.

Mention this processing in your privacy statement.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
