<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Beheerpagina: Instellingen > Spamfilter. */
class Admin
{
    private const PAGE = 'netcare-spamfilter';

    public static function register(): void
    {
        add_action('admin_menu', function () {
            add_options_page(__('Spam filter', 'netcare-spamfilter'), __('Spam filter', 'netcare-spamfilter'), 'manage_options', self::PAGE, [self::class, 'render']);
        });
        add_action('admin_post_netcare_spamfilter_save', [self::class, 'save']);
        add_action('admin_post_netcare_spamfilter_release', [self::class, 'release']);
        add_action('wp_ajax_netcare_spamfilter_models', [self::class, 'ajax_models']);
        add_action('wp_ajax_netcare_spamfilter_test', [self::class, 'ajax_test']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/netcare-spamfilter.php'), function ($links) {
            array_unshift($links, '<a href="' . esc_url(self::url()) . '">' . esc_html__('Settings', 'netcare-spamfilter') . '</a>');
            return $links;
        });
    }

    /** @return array<string,string> */
    private static function verdicts(): array
    {
        return [
            'spam'     => __('Spam', 'netcare-spamfilter'),
            'ham'      => __('Good', 'netcare-spamfilter'),
            'error'    => __('Not checked', 'netcare-spamfilter'),
            'released' => __('Released', 'netcare-spamfilter'),
        ];
    }

    private static function source_label(object $row): string
    {
        if ($row->source === 'newsletter') {
            /* translators: %s: email address */
            return sprintf(__('Newsletter: %s', 'netcare-spamfilter'), $row->email);
        }
        if ($row->source === 'comment') {
            /* translators: %d: comment number */
            return $row->object_id ? sprintf(__('Comment %d', 'netcare-spamfilter'), $row->object_id) : __('Comment', 'netcare-spamfilter');
        }
        $class = Integrations::FORMS[$row->source] ?? null;
        $name = $class ? $class::NAME : $row->source;
        if ($row->object_id) {
            /* translators: %d: entry number */
            return $name . ': ' . sprintf(__('Entry %d', 'netcare-spamfilter'), $row->object_id);
        }
        /* translators: %d: form number */
        return $row->form_id ? $name . ': ' . sprintf(__('Form %d', 'netcare-spamfilter'), $row->form_id) : $name;
    }

    private static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('options-general.php'));
    }

    private static function guard(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'netcare-spamfilter'), 403);
        }
        check_admin_referer($action);
    }

    public static function enqueue(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::PAGE) {
            return;
        }
        wp_enqueue_script(self::PAGE, plugins_url('assets/admin.js', __DIR__), [], VERSION, true);
        wp_add_inline_script(self::PAGE, 'window.netcareSpamfilter = ' . wp_json_encode([
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('netcare_spamfilter_api'),
            'i18n'    => [
                /* translators: %s: HTTP status code */
                'failed'    => __('Request failed (HTTP %s).', 'netcare-spamfilter'),
                /* translators: %s: model name */
                'automatic' => __('Automatic: %s', 'netcare-spamfilter'),
                'choose'    => __('— Select a model —', 'netcare-spamfilter'),
                'own'       => __('Enter manually…', 'netcare-spamfilter'),
                'fetching'  => __('Fetching models…', 'netcare-spamfilter'),
                /* translators: %s: number of models */
                'fetched'   => __('%s models fetched.', 'netcare-spamfilter'),
                'testing'   => __('Testing model…', 'netcare-spamfilter'),
            ],
        ]) . ';', 'before');
    }

    /** Provider, adres, sleutel en model uit het formulier; een lege sleutel of model wordt aangevuld uit de instellingen. */
    private static function posted_config(): array
    {
        if (!current_user_can('manage_options') || !check_ajax_referer('netcare_spamfilter_api', false, false)) {
            wp_send_json_error(['message' => __('Access denied. Reload the page.', 'netcare-spamfilter')], 403);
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
        if ($config['url'] === '' || $config['key'] === '' || $config['model'] === '') {
            wp_send_json_error(['message' => __('Provider, key or model is missing.', 'netcare-spamfilter')]);
        }
        $start = microtime(true);
        $verdict = Ai::test($config);
        if ($verdict['verdict'] === 'error') {
            wp_send_json_error(['message' => __('Test failed.', 'netcare-spamfilter') . ' ' . Log::reason_label($verdict['reason'])]);
        }
        if ($verdict['verdict'] !== 'spam') {
            wp_send_json_error(['message' => __('The model responds, but does not recognize an obvious spam message. Choose another model.', 'netcare-spamfilter')]);
        }
        wp_send_json_success(['message' => sprintf(
            /* translators: 1: model name, 2: number of seconds */
            __('%1$s works: spam message recognized in %2$s seconds.', 'netcare-spamfilter'),
            $config['model'],
            number_format_i18n(microtime(true) - $start, 1)
        )]);
    }

    public static function save(): void
    {
        self::guard('netcare_spamfilter_save');
        $in = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() controleert de nonce.
        $old = settings();
        $key = trim(sanitize_text_field($in['api_key'] ?? ''));
        $provider = sanitize_key($in['provider'] ?? '');
        $provider = isset(Providers::LIST[$provider]) ? $provider : $old['provider'];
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
        self::guard('netcare_spamfilter_release_' . $id);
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
            'opgeslagen'  => ['success', __('Settings saved.', 'netcare-spamfilter')],
            'adres'       => ['error', __('Not saved: enter a valid https address for the API.', 'netcare-spamfilter')],
            'vrijgegeven' => ['success', __('Released. Emails that were held back have been sent; a comment is waiting for your approval.', 'netcare-spamfilter')],
            'mislukt'     => ['error', __('Release failed. The entry may have been deleted or changed.', 'netcare-spamfilter')],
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
            <h1><?php esc_html_e('Spam filter', 'netcare-spamfilter'); ?></h1>
            <?php if (isset($messages[$notice])) : ?>
                <div class="notice notice-<?php echo esc_attr($messages[$notice][0]); ?>"><p><?php echo esc_html($messages[$notice][1]); ?></p></div>
            <?php endif; ?>
            <?php if ($config['key'] === '' || $config['model'] === '') : ?>
                <div class="notice notice-warning"><p><?php
                    /* translators: %s: API provider */
                    echo esc_html(sprintf(__('There is no key or model for %s. Only the fixed rules work now.', 'netcare-spamfilter'), Providers::name($config['provider'])));
                ?></p></div>
            <?php endif; ?>

            <h2><?php esc_html_e('Verdicts', 'netcare-spamfilter'); ?></h2>
            <p>
                <?php foreach ($verdicts + ['alles' => __('All', 'netcare-spamfilter')] as $key => $label) : ?>
                    <a class="button<?php echo ($filter ?: 'alles') === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url(self::url(['oordeel' => $key])); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Date', 'netcare-spamfilter'); ?></th><th><?php esc_html_e('Source', 'netcare-spamfilter'); ?></th><th><?php esc_html_e('Verdict', 'netcare-spamfilter'); ?></th><th><?php esc_html_e('By', 'netcare-spamfilter'); ?></th><th><?php esc_html_e('Confidence', 'netcare-spamfilter'); ?></th><th><?php esc_html_e('Reason', 'netcare-spamfilter'); ?></th><th></th></tr></thead>
                <tbody>
                <?php $rows = Log::latest($filter); ?>
                <?php if (!$rows) : ?><tr><td colspan="7"><?php esc_html_e('Nothing yet.', 'netcare-spamfilter'); ?></td></tr><?php endif; ?>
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
                        <td><?php echo esc_html($row->method === 'ai' ? 'AI' : __('Fixed rule', 'netcare-spamfilter')); ?></td>
                        <td><?php echo $row->confidence ? (int) $row->confidence . '%' : '–'; ?></td>
                        <td><?php echo esc_html(Log::reason_label($row->reason)); ?></td>
                        <td>
                            <?php if ($row->verdict === 'spam') : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="netcare_spamfilter_release">
                                    <input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
                                    <?php wp_nonce_field('netcare_spamfilter_release_' . (int) $row->id); ?>
                                    <button class="button button-small"><?php esc_html_e('Not spam', 'netcare-spamfilter'); ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2><?php esc_html_e('Settings', 'netcare-spamfilter'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="netcare_spamfilter_save">
                <?php wp_nonce_field('netcare_spamfilter_save'); ?>
                <table class="form-table" role="presentation">
                    <tr><th><?php esc_html_e('Contact forms', 'netcare-spamfilter'); ?></th><td>
                        <?php $check('forms', __('Check', 'netcare-spamfilter')); ?>
                        <?php $check('ai_forms', __('Also with AI (subject and message, without name and email address)', 'netcare-spamfilter')); ?>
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
                                ? __('Only forms with a message field are checked.', 'netcare-spamfilter')
                                /* translators: %s: list of plugins */
                                : sprintf(__('No supported form plugin is active. Supported: %s.', 'netcare-spamfilter'), $supported));
                        ?></p>
                    </td></tr>
                    <tr><th><?php esc_html_e('Comments', 'netcare-spamfilter'); ?></th><td>
                        <?php $check('comments', __('Check', 'netcare-spamfilter')); ?>
                        <?php $check('ai_comments', __('Also with AI (comment and website, without name and email address)', 'netcare-spamfilter')); ?>
                        <p class="description"><?php esc_html_e('WordPress comments and product reviews. Comments by users who can write posts are not checked.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><?php esc_html_e('Newsletter', 'netcare-spamfilter'); ?></th><td>
                        <?php $check('newsletter', __('Check', 'netcare-spamfilter')); ?>
                        <?php $check('ai_newsletter', __('Also with AI (this sends the email address to the model)', 'netcare-spamfilter')); ?>
                        <?php if (!defined('S2VERSION')) : ?><p class="description"><?php esc_html_e('Subscribe2 is not active on this site.', 'netcare-spamfilter'); ?></p><?php endif; ?>
                    </td></tr>
                    <tr><th><label for="ncs-context"><?php esc_html_e('About this site', 'netcare-spamfilter'); ?></label></th><td>
                        <textarea id="ncs-context" name="context" rows="5" class="large-text" placeholder="<?php echo esc_attr(Ai::context()); ?>"><?php echo esc_textarea($s['context']); ?></textarea>
                        <p class="description"><?php esc_html_e('Helps the AI tell customer questions from advertising. Empty: the website context of AI Translate.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ncs-threshold"><?php esc_html_e('Threshold', 'netcare-spamfilter'); ?></label></th><td>
                        <input id="ncs-threshold" type="number" name="threshold" min="50" max="100" value="<?php echo (int) $s['threshold']; ?>"> %
                        <p class="description"><?php esc_html_e('How certain the AI must be at minimum. For the newsletter this is always at least 90%.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ncs-provider"><?php esc_html_e('API provider', 'netcare-spamfilter'); ?></label></th><td>
                        <select id="ncs-provider" name="provider">
                            <?php foreach (array_keys(Providers::LIST) as $id) : ?>
                                <option value="<?php echo esc_attr($id); ?>" <?php selected($config['provider'], $id); ?>><?php echo esc_html(Providers::name($id)); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p id="ncs-url-row" <?php echo $config['provider'] === 'custom' ? '' : 'hidden'; ?>>
                            <input id="ncs-url" type="url" name="custom_url" class="regular-text" value="<?php echo esc_attr($s['custom_url']); ?>" placeholder="https://api.mistral.ai/v1" aria-label="<?php esc_attr_e('API address', 'netcare-spamfilter'); ?>">
                        </p>
                        <p class="description" id="ncs-zdr" <?php echo $config['provider'] === 'openrouter' ? '' : 'hidden'; ?>><?php esc_html_e('Requests only go to providers that do not retain any data (ZDR).', 'netcare-spamfilter'); ?></p>
                        <p class="description" id="ncs-no-zdr" <?php echo $config['provider'] === 'openrouter' ? 'hidden' : ''; ?>><?php esc_html_e('Note: zero data retention is not enforced here. Check the terms; messages and newsletter addresses are sent to this provider.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ncs-key"><?php esc_html_e('API key', 'netcare-spamfilter'); ?></label></th><td>
                        <input id="ncs-key" type="password" name="api_key" class="regular-text" autocomplete="new-password">
                        <?php if ($ownKey) : ?><label><input id="ncs-clear" type="checkbox" name="clear_key" value="1"> <?php esc_html_e('Delete saved key', 'netcare-spamfilter'); ?></label><?php endif; ?>
                        <p class="description"><?php esc_html_e('Empty: the key saved earlier for this provider, or else the one from AI Translate.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ncs-model"><?php esc_html_e('Model', 'netcare-spamfilter'); ?></label></th><td>
                        <select id="ncs-model" name="model" style="max-width:100%">
                            <option value=""><?php echo esc_html($sharedModel !== '' ? sprintf(/* translators: %s: model name */ __('Automatic: %s', 'netcare-spamfilter'), $sharedModel) : __('— Select a model —', 'netcare-spamfilter')); ?></option>
                            <?php if ($ownModel !== '') : ?><option value="<?php echo esc_attr($ownModel); ?>" selected><?php echo esc_html($ownModel); ?></option><?php endif; ?>
                            <option value="__own"><?php esc_html_e('Enter manually…', 'netcare-spamfilter'); ?></option>
                        </select>
                        <button type="button" class="button" id="ncs-fetch"><?php esc_html_e('Fetch models', 'netcare-spamfilter'); ?></button>
                        <button type="button" class="button" id="ncs-test"><?php esc_html_e('Test model', 'netcare-spamfilter'); ?></button>
                        <p><input id="ncs-model-own" type="text" name="model_own" class="regular-text" placeholder="<?php esc_attr_e('Model name', 'netcare-spamfilter'); ?>" aria-label="<?php esc_attr_e('Model name', 'netcare-spamfilter'); ?>" hidden></p>
                        <p id="ncs-status" role="status"></p>
                        <p class="description"><?php esc_html_e('Automatic follows the model AI Translate uses for this provider. Prices are per million tokens.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ncs-limit"><?php esc_html_e('AI checks per day', 'netcare-spamfilter'); ?></label></th><td>
                        <input id="ncs-limit" type="number" name="daily_limit" min="0" value="<?php echo (int) $s['daily_limit']; ?>">
                        <p class="description"><?php esc_html_e('Beyond this number, entries are simply let through.', 'netcare-spamfilter'); ?></p>
                    </td></tr>
                    <tr><th><label for="ncs-days"><?php esc_html_e('Keep log', 'netcare-spamfilter'); ?></label></th><td>
                        <input id="ncs-days" type="number" name="retention_days" min="1" value="<?php echo (int) $s['retention_days']; ?>"> <?php esc_html_e('days', 'netcare-spamfilter'); ?>
                    </td></tr>
                </table>
                <?php submit_button(__('Save', 'netcare-spamfilter')); ?>
            </form>
        </div>
        <?php
    }
}
