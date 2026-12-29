<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Tabblad Instellingen. */
class AdminSettings
{
    private const CHECKBOXES = [
        'forms', 'comments', 'newsletter', 'registrations', 'bot_check', 'reputation', 'login', 'xmlrpc',
        'ai_forms', 'ai_comments', 'ai_newsletter', 'ai_registrations', 'report',
    ];

    public static function save(): void
    {
        Admin::guard('ai_spamfilter_save');
        $new = self::from_post(wp_unslash($_POST), settings()); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() controleert de nonce.
        if ($new === null) {
            Admin::redirect(Admin::SETTINGS_TAB, 'adres');
        }
        update_option(OPTION, $new, false);
        if (!empty($_POST['forget_examples'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() controleert de nonce.
            Corrections::forget();
        }
        Admin::redirect(Admin::SETTINGS_TAB, 'opgeslagen');
    }

    /** @return array|null De nieuwe instellingen, of null als het adres van de eigen API niet klopt. */
    private static function from_post(array $in, array $old): ?array
    {
        $provider = sanitize_key($in['provider'] ?? '');
        $provider = in_array($provider, Providers::available(), true) ? $provider : $old['provider'];
        $url = $provider === 'custom' ? Providers::clean_url($in['custom_url'] ?? '') : $old['custom_url'];
        if ($provider === 'custom' && $url === '') {
            return null;
        }
        $slot = Providers::slot($provider, $url);
        $model = sanitize_text_field($in['model'] ?? '');
        $model = $model === '__own' ? sanitize_text_field($in['model_own'] ?? '') : $model;
        $new = [
            'trusted_ips'     => sanitize_textarea_field($in['trusted_ips'] ?? ''),
            'trusted_senders' => sanitize_textarea_field($in['trusted_senders'] ?? ''),
            'report_email'    => sanitize_email($in['report_email'] ?? ''),
            'skip_forms'      => self::skipped_forms($in, $old['skip_forms']),
            'provider'        => $provider,
            'custom_url'      => $url,
            'api_keys'        => self::keys($in, $old['api_keys'], $slot),
            'models'          => array_filter([$slot => $model] + $old['models']),
            'context'         => sanitize_textarea_field($in['context'] ?? ''),
            'threshold'       => max(50, min(100, (int) ($in['threshold'] ?? 80))),
            'daily_limit'     => max(0, (int) ($in['daily_limit'] ?? 200)),
            'retention_days'  => max(1, (int) ($in['retention_days'] ?? 90)),
        ];
        foreach (self::CHECKBOXES as $name) {
            $new[$name] = !empty($in[$name]);
        }
        return $new;
    }

    /** Alleen getoonde formulieren wijzigen; keuzes voor een plugin die nu uit staat blijven bewaard. */
    private static function skipped_forms(array $in, array $old): array
    {
        $ids = fn($name) => array_map('sanitize_text_field', array_filter((array) ($in[$name] ?? []), 'is_string'));
        $shown = $ids('form_ids');
        return array_values(array_unique(array_merge(array_diff($old, $shown), array_diff($shown, $ids('check_forms')))));
    }

    private static function keys(array $in, array $keys, string $slot): array
    {
        $key = trim(sanitize_text_field($in['api_key'] ?? ''));
        if (!empty($in['clear_key'])) {
            unset($keys[$slot]);
        } elseif ($key !== '') {
            $keys[$slot] = $key;
        }
        return $keys;
    }

    /** Op volgorde van belang: eerst de aanbieder, zonder die werkt de AI-controle niet. */
    public static function render(): void
    {
        $s = settings();
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ai_spamfilter_save">
            <?php wp_nonce_field('ai_spamfilter_save'); ?>
            <h2><?php esc_html_e('AI', 'ai-spamfilter'); ?></h2>
            <table class="form-table" role="presentation">
                <?php self::render_provider($s, Providers::config()); ?>
                <?php self::render_model($s, Providers::config()); ?>
                <?php self::render_context($s); ?>
            </table>
            <h2><?php esc_html_e('What is checked', 'ai-spamfilter'); ?></h2>
            <table class="form-table" role="presentation">
                <?php self::render_forms($s); ?>
                <?php self::render_sources($s); ?>
                <?php self::render_visitors($s); ?>
            </table>
            <h2><?php esc_html_e('Limits and log', 'ai-spamfilter'); ?></h2>
            <table class="form-table" role="presentation">
                <?php self::render_limits($s); ?>
                <tr><th><?php esc_html_e('Overview by email', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'report', __('Send a weekly overview, and a message when the AI check stops working', 'ai-spamfilter')); ?>
            <p><input type="email" name="report_email" class="regular-text" value="<?php echo esc_attr($s['report_email']); ?>" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" aria-label="<?php esc_attr_e('Email address for the overview', 'ai-spamfilter'); ?>"></p>
            <p class="description"><?php esc_html_e('The first overview comes within about an hour, after that every Monday morning. Empty: the email address of the site administrator.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr><th><label for="ais-days"><?php esc_html_e('Keep log', 'ai-spamfilter'); ?></label></th><td>
                    <input id="ais-days" type="number" name="retention_days" min="1" value="<?php echo (int) $s['retention_days']; ?>"> <?php esc_html_e('days', 'ai-spamfilter'); ?>
                </td></tr>
            </table>
            <?php submit_button(__('Save', 'ai-spamfilter')); ?>
        </form>
        <?php
    }

    private static function checkbox(array $s, string $name, string $label): void
    {
        printf(
            '<label><input type="checkbox" name="%s" value="1" %s> %s</label><br>',
            esc_attr($name),
            checked(!empty($s[$name]), true, false),
            esc_html($label)
        );
    }

    private static function render_forms(array $s): void
    {
        $plugins = Integrations::active_forms();
        $supported = implode(', ', array_map(fn($class) => $class::NAME, Integrations::FORMS));
        ?>
        <tr><th><?php esc_html_e('Contact forms', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'forms', __('Check', 'ai-spamfilter')); ?>
            <?php self::checkbox($s, 'ai_forms', __('Also with AI (subject and message, without name and email address)', 'ai-spamfilter')); ?>
            <?php foreach ($plugins as $source => $class) : ?>
                <p style="margin-left:24px"><strong><?php echo esc_html($class::NAME); ?></strong></p>
                <?php foreach ($class::forms() as $formId => $title) : ?>
                    <?php $value = $source . ':' . $formId; ?>
                    <input type="hidden" name="form_ids[]" value="<?php echo esc_attr($value); ?>">
                    <label style="margin-left:24px"><input type="checkbox" name="check_forms[]" value="<?php echo esc_attr($value); ?>" <?php checked(!in_array($value, $s['skip_forms'], true)); ?>> <?php echo esc_html($title !== '' ? $title : $value); ?></label><br>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <p class="description"><?php
                echo esc_html($plugins
                    ? __('Only forms with a message field are checked.', 'ai-spamfilter')
                    /* translators: %s: list of plugins */
                    : sprintf(__('No supported form plugin is active. Supported: %s.', 'ai-spamfilter'), $supported));
            ?></p>
        </td></tr>
        <?php
    }

    private static function render_sources(array $s): void
    {
        ?>
        <tr><th><?php esc_html_e('Comments', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'comments', __('Check', 'ai-spamfilter')); ?>
            <?php self::checkbox($s, 'ai_comments', __('Also with AI (comment and website, without name and email address)', 'ai-spamfilter')); ?>
            <p class="description"><?php esc_html_e('WordPress comments and product reviews. Comments by users who can write posts are not checked.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr><th><?php esc_html_e('Registrations', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'registrations', __('Check', 'ai-spamfilter')); ?>
            <?php self::checkbox($s, 'ai_registrations', __('Also with AI (this sends the username and email address to the model)', 'ai-spamfilter')); ?>
            <p class="description"><?php esc_html_e('New accounts in WordPress and on the account page of WooCommerce. Accounts created at the checkout are not checked.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr><th><?php esc_html_e('Newsletter', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'newsletter', __('Check', 'ai-spamfilter')); ?>
            <?php self::checkbox($s, 'ai_newsletter', __('Also with AI (this sends the email address to the model)', 'ai-spamfilter')); ?>
            <?php if (!defined('S2VERSION')) : ?><p class="description"><?php esc_html_e('Subscribe2 is not active on this site.', 'ai-spamfilter'); ?></p><?php endif; ?>
        </td></tr>
        <?php
    }

    private static function render_visitors(array $s): void
    {
        ?>
        <tr><th><label for="ais-senders"><?php esc_html_e('Trusted senders', 'ai-spamfilter'); ?></label></th><td>
            <textarea id="ais-senders" name="trusted_senders" rows="3" class="regular-text code" placeholder="jan@example.com&#10;example.org"><?php echo esc_textarea($s['trusted_senders']); ?></textarea>
            <p class="description"><?php esc_html_e('Email addresses or whole domains that are always let through, one per line. Do not enter general providers such as gmail.com.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr><th><?php esc_html_e('Known spammers', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'reputation', __('Refuse addresses that are known at Stop Forum Spam', 'ai-spamfilter')); ?>
            <p class="description"><?php esc_html_e('Saves AI checks. When a visitor sends something, the IP address goes to stopforumspam.com, and for registrations also a hash of the email address. Ordinary visits are not checked.', 'ai-spamfilter'); ?></p>
            <p><label for="ais-trusted"><?php esc_html_e('IP addresses that are never refused, one per line', 'ai-spamfilter'); ?></label><br>
            <textarea id="ais-trusted" name="trusted_ips" rows="3" class="regular-text code" placeholder="192.0.2.10&#10;192.0.2.0/24"><?php echo esc_textarea($s['trusted_ips']); ?></textarea></p>
        </td></tr>
        <tr><th><?php esc_html_e('Bots', 'ai-spamfilter'); ?></th><td>
            <?php self::checkbox($s, 'bot_check', __('Invisible check on the comment and registration forms', 'ai-spamfilter')); ?>
            <?php self::checkbox($s, 'login', __('Refuse bots and known spammers on the login page', 'ai-spamfilter')); ?>
            <?php self::checkbox($s, 'xmlrpc', __('Block XML-RPC, which bots use to guess passwords', 'ai-spamfilter')); ?>
            <p class="description"><?php esc_html_e('Visitors notice nothing, but need JavaScript. Empty your page cache after turning this on. Without XML-RPC, Jetpack keeps working, but the WordPress app and some other services may not.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <?php
    }

    private static function render_provider(array $s, array $config): void
    {
        $slot = Providers::slot($config['provider'], $config['url']);
        ?>
        <tr><th><label for="ais-provider"><?php esc_html_e('API provider', 'ai-spamfilter'); ?></label></th><td>
            <select id="ais-provider" name="provider">
                <?php foreach (Providers::available() as $id) : ?>
                    <option value="<?php echo esc_attr($id); ?>" data-key-page="<?php echo esc_url(Providers::key_page($id)); ?>" <?php selected($config['provider'], $id); ?>><?php echo esc_html(Providers::name($id)); ?></option>
                <?php endforeach; ?>
            </select>
            <p id="ais-url-row" <?php echo $config['provider'] === 'custom' ? '' : 'hidden'; ?>>
                <input id="ais-url" type="url" name="custom_url" class="regular-text" value="<?php echo esc_attr($s['custom_url']); ?>" placeholder="https://api.mistral.ai/v1" aria-label="<?php esc_attr_e('API address', 'ai-spamfilter'); ?>">
            </p>
            <p class="description" id="ais-zdr" <?php echo $config['provider'] === 'openrouter' ? '' : 'hidden'; ?>><?php esc_html_e('Requests only go to providers that do not retain any data (ZDR).', 'ai-spamfilter'); ?></p>
            <p class="description" id="ais-no-zdr" <?php echo $config['provider'] === 'openrouter' ? 'hidden' : ''; ?>><?php esc_html_e('Note: zero data retention is not enforced here. Check the terms; messages and newsletter addresses are sent to this provider.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr id="ais-key-row" <?php echo $config['provider'] === 'wordpress' ? 'hidden' : ''; ?>><th><label for="ais-key"><?php esc_html_e('API key', 'ai-spamfilter'); ?></label></th><td>
            <input id="ais-key" type="password" name="api_key" class="regular-text" autocomplete="new-password">
            <?php $keyPage = Providers::key_page($config['provider']); ?>
            <a id="ais-key-page" href="<?php echo esc_url($keyPage); ?>" target="_blank" rel="noopener" <?php echo $keyPage === '' ? 'hidden' : ''; ?>><?php esc_html_e('Request key', 'ai-spamfilter'); ?></a>
            <?php if (!empty($s['api_keys'][$slot])) : ?><label><input id="ais-clear" type="checkbox" name="clear_key" value="1"> <?php esc_html_e('Delete saved key', 'ai-spamfilter'); ?></label><?php endif; ?>
            <p class="description"><?php esc_html_e('Empty: the key saved earlier for this provider, or else the one from AI Translate.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <?php
    }

    private static function render_model(array $s, array $config): void
    {
        $slot = Providers::slot($config['provider'], $config['url']);
        $own = (string) ($s['models'][$slot] ?? '');
        $shared = Providers::shared_model($config['provider'], $slot);
        ?>
        <tr><th><label for="ais-model"><?php esc_html_e('Model', 'ai-spamfilter'); ?></label></th><td>
            <select id="ais-model" name="model" style="max-width:100%">
                <option value=""><?php echo esc_html($shared !== '' ? sprintf(/* translators: %s: model name */ __('Automatic: %s', 'ai-spamfilter'), $shared) : __('— Select a model —', 'ai-spamfilter')); ?></option>
                <?php if ($own !== '') : ?><option value="<?php echo esc_attr($own); ?>" selected><?php echo esc_html($own); ?></option><?php endif; ?>
                <option value="__own"><?php esc_html_e('Enter manually…', 'ai-spamfilter'); ?></option>
            </select>
            <button type="button" class="button" id="ais-fetch"><?php esc_html_e('Fetch models', 'ai-spamfilter'); ?></button>
            <button type="button" class="button" id="ais-test"><?php esc_html_e('Test model', 'ai-spamfilter'); ?></button>
            <p><input id="ais-model-own" type="text" name="model_own" class="regular-text" placeholder="<?php esc_attr_e('Model name', 'ai-spamfilter'); ?>" aria-label="<?php esc_attr_e('Model name', 'ai-spamfilter'); ?>" hidden></p>
            <p id="ais-status" role="status"></p>
            <p class="description"><?php esc_html_e('Automatic follows the model AI Translate uses for this provider. Prices are per million tokens.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <?php
    }

    private static function render_context(array $s): void
    {
        ?>
        <tr><th><label for="ais-context"><?php esc_html_e('About this site', 'ai-spamfilter'); ?></label></th><td>
            <textarea id="ais-context" name="context" rows="5" class="large-text" placeholder="<?php echo esc_attr(Ai::context()); ?>"><?php echo esc_textarea($s['context']); ?></textarea>
            <p class="description"><?php esc_html_e('Helps the AI tell customer questions from advertising. Empty: the website context of AI Translate.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr><th><?php esc_html_e('Your corrections', 'ai-spamfilter'); ?></th><td>
            <?php $count = count(Corrections::all()); ?>
            <?php
            /* translators: %s: number of examples */
            echo esc_html(sprintf(_n('%s example', '%s examples', $count, 'ai-spamfilter'), number_format_i18n($count)));
            ?>
            <?php if ($count) : ?><label><input type="checkbox" name="forget_examples" value="1"> <?php esc_html_e('Forget all examples', 'ai-spamfilter'); ?></label><?php endif; ?>
            <p class="description"><?php esc_html_e('When you choose "Not spam" or "This is spam" under Verdicts, that message goes to the AI as an example with later checks, without email addresses and phone numbers. The most recent ones are kept.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <?php
    }

    private static function render_limits(array $s): void
    {
        ?>
        <tr><th><label for="ais-threshold"><?php esc_html_e('Threshold', 'ai-spamfilter'); ?></label></th><td>
            <input id="ais-threshold" type="number" name="threshold" min="50" max="100" value="<?php echo (int) $s['threshold']; ?>"> %
            <p class="description"><?php esc_html_e('How certain the AI must be at minimum. For the newsletter this is always at least 90%.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <tr><th><label for="ais-limit"><?php esc_html_e('AI checks per day', 'ai-spamfilter'); ?></label></th><td>
            <input id="ais-limit" type="number" name="daily_limit" min="0" value="<?php echo (int) $s['daily_limit']; ?>">
            <p class="description"><?php esc_html_e('Beyond this number, entries are simply let through.', 'ai-spamfilter'); ?></p>
        </td></tr>
        <?php
    }
}
