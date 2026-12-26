<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Beheerpagina: Instellingen > Spamfilter. */
class Admin
{
    private const PAGE = 'ai-spamfilter';

    public static function register(): void
    {
        add_action('admin_menu', function () {
            add_options_page(__('Spam filter', 'ai-spamfilter'), __('Spam filter', 'ai-spamfilter'), 'manage_options', self::PAGE, [self::class, 'render']);
        });
        add_action('admin_post_ai_spamfilter_save', [self::class, 'save']);
        add_action('admin_post_ai_spamfilter_release', [self::class, 'release']);
        add_action('wp_ajax_ai_spamfilter_models', [self::class, 'ajax_models']);
        add_action('wp_ajax_ai_spamfilter_test', [self::class, 'ajax_test']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/ai-spamfilter.php'), function ($links) {
            array_unshift($links, '<a href="' . esc_url(self::url()) . '">' . esc_html__('Settings', 'ai-spamfilter') . '</a>');
            return $links;
        });
    }

    /** @return array<string,string> */
    private static function verdicts(): array
    {
        return [
            'spam'     => __('Spam', 'ai-spamfilter'),
            'ham'      => __('Good', 'ai-spamfilter'),
            'error'    => __('Not checked', 'ai-spamfilter'),
            'released' => __('Released', 'ai-spamfilter'),
            'refused'  => __('Refused', 'ai-spamfilter'),
        ];
    }

    private static function source_label(object $row): string
    {
        if ($row->source === 'newsletter') {
            /* translators: %s: email address */
            return sprintf(__('Newsletter: %s', 'ai-spamfilter'), $row->email);
        }
        if ($row->source === 'account') {
            /* translators: %s: email address */
            return sprintf(__('Registration: %s', 'ai-spamfilter'), $row->email);
        }
        if ($row->source === 'login') {
            return __('Login page', 'ai-spamfilter');
        }
        if ($row->source === 'comment') {
            /* translators: %d: comment number */
            return $row->object_id ? sprintf(__('Comment %d', 'ai-spamfilter'), $row->object_id) : __('Comment', 'ai-spamfilter');
        }
        $class = Integrations::FORMS[$row->source] ?? null;
        $name = $class ? $class::NAME : $row->source;
        if ($row->object_id) {
            /* translators: %d: entry number */
            return $name . ': ' . sprintf(__('Entry %d', 'ai-spamfilter'), $row->object_id);
        }
        /* translators: %d: form number */
        return $row->form_id ? $name . ': ' . sprintf(__('Form %d', 'ai-spamfilter'), $row->form_id) : $name;
    }

    private static function method_label(string $method): string
    {
        return ['ai' => 'AI', 'sfs' => 'Stop Forum Spam', 'bot' => __('Bot check', 'ai-spamfilter')][$method] ?? __('Fixed rule', 'ai-spamfilter');
    }

    private static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('options-general.php'));
    }

    private static function guard(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ai-spamfilter'), 403);
        }
        check_admin_referer($action);
    }

    public static function enqueue(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::PAGE) {
            return;
        }
        wp_enqueue_script(self::PAGE, plugins_url('assets/admin.js', __DIR__), [], VERSION, true);
        wp_add_inline_script(self::PAGE, 'window.aiSpamfilter = ' . wp_json_encode([
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ai_spamfilter_api'),
            'i18n'    => [
                /* translators: %s: HTTP status code */
                'failed'    => __('Request failed (HTTP %s).', 'ai-spamfilter'),
                /* translators: %s: model name */
                'automatic' => __('Automatic: %s', 'ai-spamfilter'),
                'choose'    => __('— Select a model —', 'ai-spamfilter'),
                'own'       => __('Enter manually…', 'ai-spamfilter'),
                'fetching'  => __('Fetching models…', 'ai-spamfilter'),
                /* translators: %s: number of models */
                'fetched'   => __('%s models fetched.', 'ai-spamfilter'),
                'testing'   => __('Testing model…', 'ai-spamfilter'),
            ],
        ]) . ';', 'before');
    }

    /** Provider, adres, sleutel en model uit het formulier; een lege sleutel of model wordt aangevuld uit de instellingen. */
    private static function posted_config(): array
    {
        if (!current_user_can('manage_options') || !check_ajax_referer('ai_spamfilter_api', false, false)) {
            wp_send_json_error(['message' => __('Access denied. Reload the page.', 'ai-spamfilter')], 403);
        }
        $in = array_map(fn($v) => is_string($v) ? trim($v) : '', wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return Providers::resolve(
            sanitize_key($in['provider'] ?? ''),
            $in['custom_url'] ?? '',
            sanitize_text_field($in['api_key'] ?? ''),
            sanitize_text_field($in['model'] ?? '')
        );
    }

    public static function ajax_models(): void
    {
        $config = self::posted_config();
        $slot = Providers::slot($config['provider'], $config['url']);
        $models = Providers::models($config);
        wp_send_json_success([
            'models'    => is_wp_error($models) ? [] : $models,
            'error'     => is_wp_error($models) ? $models->get_error_message() : '',
            'selected'  => (string) (settings()['models'][$slot] ?? ''),
            'automatic' => Providers::shared_model($config['provider'], $slot),
        ]);
    }

    public static function ajax_test(): void
    {
        $config = self::posted_config();
        if (!Providers::ready($config)) {
            wp_send_json_error(['message' => __('Provider, key or model is missing.', 'ai-spamfilter')]);
        }
        $start = microtime(true);
        $verdict = Ai::test($config);
        if ($verdict['verdict'] === 'error') {
            wp_send_json_error(['message' => __('Test failed.', 'ai-spamfilter') . ' ' . Log::reason_label($verdict['reason'])]);
        }
        if ($verdict['verdict'] !== 'spam') {
            wp_send_json_error(['message' => __('The model responds, but does not recognize an obvious spam message. Choose another model.', 'ai-spamfilter')]);
        }
        wp_send_json_success(['message' => sprintf(
            /* translators: 1: model name, 2: number of seconds */
            __('%1$s works: spam message recognized in %2$s seconds.', 'ai-spamfilter'),
            $config['model'],
            number_format_i18n(microtime(true) - $start, 1)
        )]);
    }

    public static function save(): void
    {
        self::guard('ai_spamfilter_save');
        $in = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() controleert de nonce.
        $old = settings();
        $key = trim(sanitize_text_field($in['api_key'] ?? ''));
        $provider = sanitize_key($in['provider'] ?? '');
        $provider = in_array($provider, Providers::available(), true) ? $provider : $old['provider'];
        $url = $provider === 'custom' ? Providers::clean_url($in['custom_url'] ?? '') : $old['custom_url'];
        if ($provider === 'custom' && $url === '') {
            wp_safe_redirect(self::url(['melding' => 'adres']));
            exit;
        }
        $slot = Providers::slot($provider, $url);
        $keys = $old['api_keys'];
        if (!empty($in['clear_key'])) {
            unset($keys[$slot]);
        } elseif ($key !== '') {
            $keys[$slot] = $key;
        }
        $model = sanitize_text_field($in['model'] ?? '');
        $model = $model === '__own' ? sanitize_text_field($in['model_own'] ?? '') : $model;
        // Alleen getoonde formulieren wijzigen; keuzes voor een plugin die nu uit staat blijven bewaard.
        $shown = array_map('sanitize_text_field', array_filter((array) ($in['form_ids'] ?? []), 'is_string'));
        $checked = array_map('sanitize_text_field', array_filter((array) ($in['check_forms'] ?? []), 'is_string'));
        update_option(OPTION, [
            'forms'          => !empty($in['forms']),
            'comments'       => !empty($in['comments']),
            'newsletter'     => !empty($in['newsletter']),
            'registrations'  => !empty($in['registrations']),
            'bot_check'      => !empty($in['bot_check']),
            'reputation'     => !empty($in['reputation']),
            'trusted_ips'    => sanitize_textarea_field($in['trusted_ips'] ?? ''),
            'login'          => !empty($in['login']),
            'xmlrpc'         => !empty($in['xmlrpc']),
            'ai_registrations' => !empty($in['ai_registrations']),
            'skip_forms'     => array_values(array_unique(array_merge(array_diff($old['skip_forms'], $shown), array_diff($shown, $checked)))),
            'ai_forms'       => !empty($in['ai_forms']),
            'ai_comments'    => !empty($in['ai_comments']),
            'ai_newsletter'  => !empty($in['ai_newsletter']),
            'provider'       => $provider,
            'custom_url'     => $url,
            'api_keys'       => $keys,
            'models'         => array_filter([$slot => $model] + $old['models']),
            'context'        => sanitize_textarea_field($in['context'] ?? ''),
            'threshold'      => max(50, min(100, (int) ($in['threshold'] ?? 80))),
            'daily_limit'    => max(0, (int) ($in['daily_limit'] ?? 200)),
            'retention_days' => max(1, (int) ($in['retention_days'] ?? 90)),
        ], false);
        wp_safe_redirect(self::url(['melding' => 'opgeslagen']));
        exit;
    }

    public static function release(): void
    {
        $id = absint(wp_unslash($_POST['id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        self::guard('ai_spamfilter_release_' . $id);
        $row = Log::get($id);
        $ok = false;
        if ($row && $row->verdict === 'spam') {
            $ok = Integrations::release($row);
            if ($ok) {
                Log::set($id, ['verdict' => 'released']);
            }
        }
        wp_safe_redirect(self::url(['melding' => $ok ? 'vrijgegeven' : 'mislukt']));
        exit;
    }

    public static function render(): void
    {
        $s = settings();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        $notice = sanitize_key($_GET['melding'] ?? '');
        $filter = sanitize_key($_GET['oordeel'] ?? 'spam');
        // phpcs:enable
        $verdicts = self::verdicts();
        $filter = isset($verdicts[$filter]) ? $filter : '';
        $messages = [
            'opgeslagen'  => ['success', __('Settings saved.', 'ai-spamfilter')],
            'adres'       => ['error', __('Not saved: enter a valid https address for the API.', 'ai-spamfilter')],
            'vrijgegeven' => ['success', __('Released. Emails that were held back have been sent; a comment is waiting for your approval, and a refused visitor can register again.', 'ai-spamfilter')],
            'mislukt'     => ['error', __('Release failed. The entry may have been deleted or changed.', 'ai-spamfilter')],
        ];
        $config = Providers::config();
        $slot = Providers::slot($config['provider'], $config['url']);
        $ownModel = (string) ($s['models'][$slot] ?? '');
        $sharedModel = Providers::shared_model($config['provider'], $slot);
        $ownKey = !empty($s['api_keys'][$slot]);
        $plugins = Integrations::active_forms();
        $supported = implode(', ', array_map(fn($class) => $class::NAME, Integrations::FORMS));
        $check = function (string $name, string $label) use ($s) {
            printf(
                '<label><input type="checkbox" name="%s" value="1" %s> %s</label><br>',
                esc_attr($name),
                checked(!empty($s[$name]), true, false),
                esc_html($label)
            );
        };
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Spam filter', 'ai-spamfilter'); ?></h1>
            <?php if (isset($messages[$notice])) : ?>
                <div class="notice notice-<?php echo esc_attr($messages[$notice][0]); ?>"><p><?php echo esc_html($messages[$notice][1]); ?></p></div>
            <?php endif; ?>
            <?php if (get_option(OPTION) === false) : ?>
                <div class="notice notice-info"><p><?php esc_html_e('Only the fixed rules work now. The AI check starts once you save the settings below; from then on, submitted text is sent to the provider you choose.', 'ai-spamfilter'); ?></p></div>
            <?php elseif (!Providers::ready($config)) : ?>
                <div class="notice notice-warning"><p><?php
                    /* translators: %s: API provider */
                    echo esc_html(sprintf(__('There is no key or model for %s. Only the fixed rules work now.', 'ai-spamfilter'), Providers::name($config['provider'])));
                ?></p></div>
            <?php endif; ?>

            <h2><?php esc_html_e('Verdicts', 'ai-spamfilter'); ?></h2>
            <p>
                <?php foreach ($verdicts + ['alles' => __('All', 'ai-spamfilter')] as $key => $label) : ?>
                    <a class="button<?php echo ($filter ?: 'alles') === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url(self::url(['oordeel' => $key])); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Date', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Source', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Verdict', 'ai-spamfilter'); ?></th><th><?php esc_html_e('By', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Confidence', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Reason', 'ai-spamfilter'); ?></th><th></th></tr></thead>
                <tbody>
                <?php $rows = Log::latest($filter); ?>
                <?php if (!$rows) : ?><tr><td colspan="7"><?php esc_html_e('Nothing yet.', 'ai-spamfilter'); ?></td></tr><?php endif; ?>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td><?php echo esc_html($row->created_at); ?></td>
                        <td>
                            <?php $url = Integrations::entry_url($row); ?>
                            <?php if ($url !== '') : ?>
                                <a href="<?php echo esc_url($url); ?>"><?php echo esc_html(self::source_label($row)); ?></a>
                            <?php else : ?>
                                <?php echo esc_html(self::source_label($row)); ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($verdicts[$row->verdict] ?? $row->verdict); ?></td>
                        <td><?php echo esc_html(self::method_label($row->method)); ?></td>
                        <td><?php echo $row->confidence ? (int) $row->confidence . '%' : '–'; ?></td>
                        <td><?php echo esc_html(Log::reason_label($row->reason)); ?></td>
                        <td>
                            <?php if ($row->verdict === 'spam') : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="ai_spamfilter_release">
                                    <input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
                                    <?php wp_nonce_field('ai_spamfilter_release_' . (int) $row->id); ?>
                                    <button class="button button-small"><?php esc_html_e('Not spam', 'ai-spamfilter'); ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2><?php esc_html_e('Settings', 'ai-spamfilter'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ai_spamfilter_save">
                <?php wp_nonce_field('ai_spamfilter_save'); ?>
                <table class="form-table" role="presentation">
                    <tr><th><?php esc_html_e('Contact forms', 'ai-spamfilter'); ?></th><td>
                        <?php $check('forms', __('Check', 'ai-spamfilter')); ?>
                        <?php $check('ai_forms', __('Also with AI (subject and message, without name and email address)', 'ai-spamfilter')); ?>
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
                    <tr><th><?php esc_html_e('Comments', 'ai-spamfilter'); ?></th><td>
                        <?php $check('comments', __('Check', 'ai-spamfilter')); ?>
                        <?php $check('ai_comments', __('Also with AI (comment and website, without name and email address)', 'ai-spamfilter')); ?>
                        <p class="description"><?php esc_html_e('WordPress comments and product reviews. Comments by users who can write posts are not checked.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><?php esc_html_e('Newsletter', 'ai-spamfilter'); ?></th><td>
                        <?php $check('newsletter', __('Check', 'ai-spamfilter')); ?>
                        <?php $check('ai_newsletter', __('Also with AI (this sends the email address to the model)', 'ai-spamfilter')); ?>
                        <?php if (!defined('S2VERSION')) : ?><p class="description"><?php esc_html_e('Subscribe2 is not active on this site.', 'ai-spamfilter'); ?></p><?php endif; ?>
                    </td></tr>
                    <tr><th><?php esc_html_e('Registrations', 'ai-spamfilter'); ?></th><td>
                        <?php $check('registrations', __('Check', 'ai-spamfilter')); ?>
                        <?php $check('ai_registrations', __('Also with AI (this sends the username and email address to the model)', 'ai-spamfilter')); ?>
                        <p class="description"><?php esc_html_e('New accounts in WordPress and on the account page of WooCommerce. Accounts created at the checkout are not checked.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><?php esc_html_e('Known spammers', 'ai-spamfilter'); ?></th><td>
                        <?php $check('reputation', __('Refuse addresses that are known at Stop Forum Spam', 'ai-spamfilter')); ?>
                        <p class="description"><?php esc_html_e('Saves AI checks. When a visitor sends something, the IP address goes to stopforumspam.com, and for registrations also a hash of the email address. Ordinary visits are not checked.', 'ai-spamfilter'); ?></p>
                        <p><label for="ais-trusted"><?php esc_html_e('IP addresses that are never refused, one per line', 'ai-spamfilter'); ?></label><br>
                        <textarea id="ais-trusted" name="trusted_ips" rows="3" class="regular-text code" placeholder="192.0.2.10&#10;192.0.2.0/24"><?php echo esc_textarea($s['trusted_ips']); ?></textarea></p>
                    </td></tr>
                    <tr><th><?php esc_html_e('Bots', 'ai-spamfilter'); ?></th><td>
                        <?php $check('bot_check', __('Invisible check on the comment and registration forms', 'ai-spamfilter')); ?>
                        <?php $check('login', __('Refuse bots and known spammers on the login page', 'ai-spamfilter')); ?>
                        <?php $check('xmlrpc', __('Block XML-RPC, which bots use to guess passwords', 'ai-spamfilter')); ?>
                        <p class="description"><?php esc_html_e('Visitors notice nothing, but need JavaScript. Empty your page cache after turning this on. Without XML-RPC, Jetpack keeps working, but the WordPress app and some other services may not.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ais-context"><?php esc_html_e('About this site', 'ai-spamfilter'); ?></label></th><td>
                        <textarea id="ais-context" name="context" rows="5" class="large-text" placeholder="<?php echo esc_attr(Ai::context()); ?>"><?php echo esc_textarea($s['context']); ?></textarea>
                        <p class="description"><?php esc_html_e('Helps the AI tell customer questions from advertising. Empty: the website context of AI Translate.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ais-threshold"><?php esc_html_e('Threshold', 'ai-spamfilter'); ?></label></th><td>
                        <input id="ais-threshold" type="number" name="threshold" min="50" max="100" value="<?php echo (int) $s['threshold']; ?>"> %
                        <p class="description"><?php esc_html_e('How certain the AI must be at minimum. For the newsletter this is always at least 90%.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ais-provider"><?php esc_html_e('API provider', 'ai-spamfilter'); ?></label></th><td>
                        <select id="ais-provider" name="provider">
                            <?php foreach (Providers::available() as $id) : ?>
                                <option value="<?php echo esc_attr($id); ?>" <?php selected($config['provider'], $id); ?>><?php echo esc_html(Providers::name($id)); ?></option>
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
                        <?php if ($ownKey) : ?><label><input id="ais-clear" type="checkbox" name="clear_key" value="1"> <?php esc_html_e('Delete saved key', 'ai-spamfilter'); ?></label><?php endif; ?>
                        <p class="description"><?php esc_html_e('Empty: the key saved earlier for this provider, or else the one from AI Translate.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ais-model"><?php esc_html_e('Model', 'ai-spamfilter'); ?></label></th><td>
                        <select id="ais-model" name="model" style="max-width:100%">
                            <option value=""><?php echo esc_html($sharedModel !== '' ? sprintf(/* translators: %s: model name */ __('Automatic: %s', 'ai-spamfilter'), $sharedModel) : __('— Select a model —', 'ai-spamfilter')); ?></option>
                            <?php if ($ownModel !== '') : ?><option value="<?php echo esc_attr($ownModel); ?>" selected><?php echo esc_html($ownModel); ?></option><?php endif; ?>
                            <option value="__own"><?php esc_html_e('Enter manually…', 'ai-spamfilter'); ?></option>
                        </select>
                        <button type="button" class="button" id="ais-fetch"><?php esc_html_e('Fetch models', 'ai-spamfilter'); ?></button>
                        <button type="button" class="button" id="ais-test"><?php esc_html_e('Test model', 'ai-spamfilter'); ?></button>
                        <p><input id="ais-model-own" type="text" name="model_own" class="regular-text" placeholder="<?php esc_attr_e('Model name', 'ai-spamfilter'); ?>" aria-label="<?php esc_attr_e('Model name', 'ai-spamfilter'); ?>" hidden></p>
                        <p id="ais-status" role="status"></p>
                        <p class="description"><?php esc_html_e('Automatic follows the model AI Translate uses for this provider. Prices are per million tokens.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ais-limit"><?php esc_html_e('AI checks per day', 'ai-spamfilter'); ?></label></th><td>
                        <input id="ais-limit" type="number" name="daily_limit" min="0" value="<?php echo (int) $s['daily_limit']; ?>">
                        <p class="description"><?php esc_html_e('Beyond this number, entries are simply let through.', 'ai-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ais-days"><?php esc_html_e('Keep log', 'ai-spamfilter'); ?></label></th><td>
                        <input id="ais-days" type="number" name="retention_days" min="1" value="<?php echo (int) $s['retention_days']; ?>"> <?php esc_html_e('days', 'ai-spamfilter'); ?>
                    </td></tr>
                </table>
                <?php submit_button(__('Save', 'ai-spamfilter')); ?>
            </form>
        </div>
        <?php
    }
}
