<?php

namespace NetCare\Spamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Beheerpagina: Instellingen > Spamfilter. */
class Admin
{
    private const PAGE = 'netcare-spamfilter';
    private const VERDICTS = ['spam' => 'Spam', 'ham' => 'Goed', 'error' => 'Niet gecontroleerd', 'released' => 'Vrijgegeven'];

    public static function register(): void
    {
        add_action('admin_menu', function () {
            add_options_page('Spamfilter', 'Spamfilter', 'manage_options', self::PAGE, [self::class, 'render']);
        });
        add_action('admin_post_netcare_spamfilter_save', [self::class, 'save']);
        add_action('admin_post_netcare_spamfilter_release', [self::class, 'release']);
        add_action('wp_ajax_netcare_spamfilter_models', [self::class, 'ajax_models']);
        add_action('wp_ajax_netcare_spamfilter_test', [self::class, 'ajax_test']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/netcare-spamfilter.php'), function ($links) {
            array_unshift($links, '<a href="' . esc_url(self::url()) . '">Instellingen</a>');
            return $links;
        });
    }

    private static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('options-general.php'));
    }

    private static function guard(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Geen toegang.', 403);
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
        ]) . ';', 'before');
    }

    /** Provider, adres, sleutel en model uit het formulier; een lege sleutel of model wordt aangevuld uit de instellingen. */
    private static function posted_config(): array
    {
        if (!current_user_can('manage_options') || !check_ajax_referer('netcare_spamfilter_api', false, false)) {
            wp_send_json_error(['message' => 'Geen toegang. Laad de pagina opnieuw.'], 403);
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
            wp_send_json_error(['message' => 'Provider, sleutel of model ontbreekt.']);
        }
        $start = microtime(true);
        $verdict = Ai::test($config);
        if ($verdict['verdict'] === 'error') {
            wp_send_json_error(['message' => 'Test mislukt. ' . $verdict['reason']]);
        }
        if ($verdict['verdict'] !== 'spam') {
            wp_send_json_error(['message' => 'Het model antwoordt, maar herkent een duidelijk spambericht niet. Kies een ander model.']);
        }
        wp_send_json_success(['message' => sprintf(
            '%s werkt: spambericht herkend in %s seconden.',
            $config['model'],
            number_format(microtime(true) - $start, 1, ',', '')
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
        $shown = array_map('intval', (array) ($in['form_ids'] ?? []));
        $checked = array_map('intval', (array) ($in['check_forms'] ?? []));
        update_option(OPTION, [
            'forms'          => !empty($in['forms']),
            'newsletter'     => !empty($in['newsletter']),
            'skip_forms'     => array_values(array_diff($shown, $checked)),
            'ai_forms'       => !empty($in['ai_forms']),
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
        $id = (int) ($_POST['id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        self::guard('netcare_spamfilter_release_' . $id);
        $row = Log::get($id);
        $ok = false;
        if ($row && $row->verdict === 'spam') {
            $ok = $row->source === 'form' ? FluentForms::release($row) : Subscribe2::release($row);
            if ($ok) {
                Log::set($id, ['verdict' => 'released']);
            }
        }
        wp_safe_redirect(self::url(['melding' => $ok ? 'vrijgegeven' : 'mislukt']));
        exit;
    }

    public static function render(): void
    {
        global $wpdb;
        $s = settings();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        $notice = sanitize_key($_GET['melding'] ?? '');
        $filter = sanitize_key($_GET['oordeel'] ?? 'spam');
        // phpcs:enable
        $filter = isset(self::VERDICTS[$filter]) ? $filter : '';
        $messages = [
            'opgeslagen'  => ['success', 'Instellingen opgeslagen.'],
            'adres'       => ['error', 'Niet opgeslagen: vul een geldig https-adres van de API in.'],
            'vrijgegeven' => ['success', 'Vrijgegeven. De melding of bevestigingsmail wordt alsnog verstuurd.'],
            'mislukt'     => ['error', 'Vrijgeven is niet gelukt. Mogelijk is de inzending al verwijderd of aangepast.'],
        ];
        $config = Providers::config();
        $slot = Providers::slot($config['provider'], $config['url']);
        $ownModel = (string) ($s['models'][$slot] ?? '');
        $sharedModel = Providers::shared_model($config['provider'], $slot);
        $ownKey = !empty($s['api_keys'][$slot]);
        $hasForms = defined('FLUENTFORM');
        $forms = $hasForms ? $wpdb->get_results("SELECT id, title FROM {$wpdb->prefix}fluentform_forms ORDER BY id") : [];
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
            <h1>Spamfilter</h1>
            <?php if (isset($messages[$notice])) : ?>
                <div class="notice notice-<?php echo esc_attr($messages[$notice][0]); ?>"><p><?php echo esc_html($messages[$notice][1]); ?></p></div>
            <?php endif; ?>
            <?php if ($config['key'] === '' || $config['model'] === '') : ?>
                <div class="notice notice-warning"><p>Er is geen sleutel of model voor <?php echo esc_html(Providers::LIST[$config['provider']]['name']); ?>. Alleen de vaste regels werken nu.</p></div>
            <?php endif; ?>

            <h2>Beoordelingen</h2>
            <p>
                <?php foreach (self::VERDICTS + ['alles' => 'Alles'] as $key => $label) : ?>
                    <a class="button<?php echo ($filter ?: 'alles') === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url(self::url(['oordeel' => $key])); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <table class="widefat striped">
                <thead><tr><th>Datum</th><th>Bron</th><th>Oordeel</th><th>Door</th><th>Zekerheid</th><th>Reden</th><th></th></tr></thead>
                <tbody>
                <?php $rows = Log::latest($filter); ?>
                <?php if (!$rows) : ?><tr><td colspan="7">Nog niets.</td></tr><?php endif; ?>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td><?php echo esc_html($row->created_at); ?></td>
                        <td>
                            <?php if ($row->source === 'form' && $row->object_id) : ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=fluent_forms&route=entries&form_id=' . (int) $row->form_id . '#/entries/' . (int) $row->object_id)); ?>">Inzending <?php echo (int) $row->object_id; ?></a>
                            <?php else : ?>
                                <?php echo esc_html($row->source === 'form' ? 'Formulier ' . (int) $row->form_id : 'Nieuwsbrief: ' . $row->email); ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html(self::VERDICTS[$row->verdict] ?? $row->verdict); ?></td>
                        <td><?php echo esc_html($row->method === 'ai' ? 'AI' : 'Vaste regel'); ?></td>
                        <td><?php echo $row->confidence ? (int) $row->confidence . '%' : '–'; ?></td>
                        <td><?php echo esc_html($row->reason); ?></td>
                        <td>
                            <?php if ($row->verdict === 'spam') : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="netcare_spamfilter_release">
                                    <input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
                                    <?php wp_nonce_field('netcare_spamfilter_release_' . (int) $row->id); ?>
                                    <button class="button button-small">Geen spam</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2>Instellingen</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="netcare_spamfilter_save">
                <?php wp_nonce_field('netcare_spamfilter_save'); ?>
                <table class="form-table" role="presentation">
                    <tr><th>Contactformulieren</th><td>
                        <?php $check('forms', 'Controleren'); ?>
                        <?php $check('ai_forms', 'Ook met AI (onderwerp en bericht, zonder naam en e-mailadres)'); ?>
                        <?php foreach ($forms as $form) : ?>
                            <input type="hidden" name="form_ids[]" value="<?php echo (int) $form->id; ?>">
                            <label style="margin-left:24px"><input type="checkbox" name="check_forms[]" value="<?php echo (int) $form->id; ?>" <?php checked(!in_array((int) $form->id, array_map('intval', $s['skip_forms']), true)); ?>> <?php echo esc_html($form->title); ?></label><br>
                        <?php endforeach; ?>
                        <p class="description"><?php echo $hasForms ? 'Alleen formulieren met een berichtveld worden beoordeeld.' : 'Fluent Forms is niet actief op deze site.'; ?></p>
                    </td></tr>
                    <tr><th>Nieuwsbrief</th><td>
                        <?php $check('newsletter', 'Controleren'); ?>
                        <?php $check('ai_newsletter', 'Ook met AI (hierbij gaat het e-mailadres naar het model)'); ?>
                        <?php if (!defined('S2VERSION')) : ?><p class="description">Subscribe2 is niet actief op deze site.</p><?php endif; ?>
                    </td></tr>
                    <tr><th><label for="ncs-context">Over deze site</label></th><td>
                        <textarea id="ncs-context" name="context" rows="5" class="large-text" placeholder="<?php echo esc_attr(Ai::context()); ?>"><?php echo esc_textarea($s['context']); ?></textarea>
                        <p class="description">Helpt de AI om klantvragen van reclame te onderscheiden. Leeg: de websitecontext van AI Translate.</p>
                    </td></tr>
                    <tr><th><label for="ncs-threshold">Drempel</label></th><td>
                        <input id="ncs-threshold" type="number" name="threshold" min="50" max="100" value="<?php echo (int) $s['threshold']; ?>"> %
                        <p class="description">Zo zeker moet de AI minimaal zijn. Voor de nieuwsbrief geldt altijd minstens 90%.</p>
                    </td></tr>
                    <tr><th><label for="ncs-provider">API-provider</label></th><td>
                        <select id="ncs-provider" name="provider">
                            <?php foreach (Providers::LIST as $id => $item) : ?>
                                <option value="<?php echo esc_attr($id); ?>" <?php selected($config['provider'], $id); ?>><?php echo esc_html($item['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p id="ncs-url-row" <?php echo $config['provider'] === 'custom' ? '' : 'hidden'; ?>>
                            <input id="ncs-url" type="url" name="custom_url" class="regular-text" value="<?php echo esc_attr($s['custom_url']); ?>" placeholder="https://api.mistral.ai/v1" aria-label="Adres van de API">
                        </p>
                        <p class="description" id="ncs-zdr" <?php echo $config['provider'] === 'openrouter' ? '' : 'hidden'; ?>>Verzoeken gaan alleen naar aanbieders die niets bewaren (ZDR).</p>
                        <p class="description" id="ncs-no-zdr" <?php echo $config['provider'] === 'openrouter' ? 'hidden' : ''; ?>>Let op: hier is niet afgedwongen dat de provider niets bewaart. Controleer de voorwaarden; berichten en nieuwsbriefadressen gaan naar deze provider.</p>
                    </td></tr>
                    <tr><th><label for="ncs-key">API-sleutel</label></th><td>
                        <input id="ncs-key" type="password" name="api_key" class="regular-text" autocomplete="new-password">
                        <?php if ($ownKey) : ?><label><input id="ncs-clear" type="checkbox" name="clear_key" value="1"> Opgeslagen sleutel verwijderen</label><?php endif; ?>
                        <p class="description">Leeg: de eerder opgeslagen sleutel van deze provider, en anders die van AI Translate.</p>
                    </td></tr>
                    <tr><th><label for="ncs-model">Model</label></th><td>
                        <select id="ncs-model" name="model" style="max-width:100%">
                            <option value=""><?php echo esc_html($sharedModel !== '' ? 'Automatisch: ' . $sharedModel : '— Kies een model —'); ?></option>
                            <?php if ($ownModel !== '') : ?><option value="<?php echo esc_attr($ownModel); ?>" selected><?php echo esc_html($ownModel); ?></option><?php endif; ?>
                            <option value="__own">Zelf invullen…</option>
                        </select>
                        <button type="button" class="button" id="ncs-fetch">Modellen ophalen</button>
                        <button type="button" class="button" id="ncs-test">Model testen</button>
                        <p><input id="ncs-model-own" type="text" name="model_own" class="regular-text" placeholder="Naam van het model" aria-label="Naam van het model" hidden></p>
                        <p id="ncs-status" role="status"></p>
                        <p class="description">Automatisch volgt het model dat AI Translate voor deze provider gebruikt. Prijzen zijn per miljoen tokens.</p>
                    </td></tr>
                    <tr><th><label for="ncs-limit">AI-controles per dag</label></th><td>
                        <input id="ncs-limit" type="number" name="daily_limit" min="0" value="<?php echo (int) $s['daily_limit']; ?>">
                        <p class="description">Daarboven worden inzendingen gewoon doorgelaten.</p>
                    </td></tr>
                    <tr><th><label for="ncs-days">Logboek bewaren</label></th><td>
                        <input id="ncs-days" type="number" name="retention_days" min="1" value="<?php echo (int) $s['retention_days']; ?>"> dagen
                    </td></tr>
                </table>
                <?php submit_button('Opslaan'); ?>
            </form>
        </div>
        <?php
    }
}
