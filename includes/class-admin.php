<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** De beheerpagina in de zijbalk, met twee tabbladen, en wat die delen. */
class Admin
{
    private const PAGE = 'ai-spamfilter';
    public const SETTINGS_TAB = 'settings';
    public const LOG_TAB = 'verdicts';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'add_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/ai-spamfilter.php'), [self::class, 'add_action_link']);
        add_action('admin_post_ai_spamfilter_release', [AdminLog::class, 'release']);
        add_action('admin_post_ai_spamfilter_delete', [AdminLog::class, 'delete']);
        add_action('admin_post_ai_spamfilter_mark', [AdminLog::class, 'mark']);
        add_action('admin_post_ai_spamfilter_save', [AdminSettings::class, 'save']);
        add_action('wp_ajax_ai_spamfilter_models', [AdminModels::class, 'fetch']);
        add_action('wp_ajax_ai_spamfilter_test', [AdminModels::class, 'test']);
    }

    public static function add_menu(): void
    {
        $name = __('AI Spamfilter', 'ai-spamfilter');
        add_menu_page($name, $name, 'manage_options', self::PAGE, [self::class, 'render'], 'dashicons-shield', 101);
    }

    private static function current_tab(): string
    {
        $tab = sanitize_key($_GET['tab'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        return $tab === self::LOG_TAB ? self::LOG_TAB : self::SETTINGS_TAB;
    }

    public static function render(): void
    {
        $current = self::current_tab();
        $tabs = [
            self::SETTINGS_TAB => __('Settings', 'ai-spamfilter'),
            self::LOG_TAB      => __('Verdicts', 'ai-spamfilter'),
        ];
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('AI Spamfilter', 'ai-spamfilter'); ?></h1>
            <nav class="nav-tab-wrapper">
                <?php foreach ($tabs as $tab => $label) : ?>
                    <a class="nav-tab<?php echo $tab === $current ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url(self::url($tab)); ?>"<?php echo $tab === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php self::notices(); ?>
            <?php $current === self::LOG_TAB ? AdminLog::render() : AdminSettings::render(); ?>
        </div>
        <?php
    }

    public static function enqueue(string $hook): void
    {
        if ($hook === 'toplevel_page_' . self::PAGE && self::current_tab() === self::SETTINGS_TAB) {
            AdminModels::enqueue();
        }
    }

    public static function add_action_link(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(self::url(self::SETTINGS_TAB)) . '">' . esc_html__('Settings', 'ai-spamfilter') . '</a>');
        return $links;
    }

    public static function url(string $tab, array $args = []): string
    {
        return add_query_arg(['page' => self::PAGE, 'tab' => $tab] + $args, admin_url('admin.php'));
    }

    /** Terug naar het tabblad, met een melding uit notices(). */
    public static function redirect(string $tab, string $notice, array $args = []): never
    {
        wp_safe_redirect(self::url($tab, ['melding' => $notice] + $args));
        exit;
    }

    /** Stop als de gebruiker dit niet mag of het formulier niet van deze site komt. */
    public static function guard(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ai-spamfilter'), 403);
        }
        check_admin_referer($action);
    }

    /** Resultaat van de vorige handeling, en een waarschuwing als de AI nog niet werkt. */
    private static function notices(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        $notice = sanitize_key($_GET['melding'] ?? '');
        $count = absint($_GET['aantal'] ?? 0);
        // phpcs:enable
        $messages = [
            'opgeslagen'  => ['success', __('Settings saved.', 'ai-spamfilter')],
            'adres'       => ['error', __('Not saved: enter a valid https address for the API.', 'ai-spamfilter')],
            'vrijgegeven' => ['success', __('Released. Emails that were held back have been sent; a comment is waiting for your approval, and a refused visitor can register again.', 'ai-spamfilter')],
            'mislukt'     => ['error', __('Release failed. The entry may have been deleted or changed.', 'ai-spamfilter')],
            'gemist'      => ['success', __('Marked as spam. The AI uses this message as an example from now on. An email about it may already have been sent.', 'ai-spamfilter')],
            'hersteld'    => ['success', __('No longer marked as spam.', 'ai-spamfilter')],
            /* translators: %s: number of verdicts */
            'verwijderd'  => ['success', sprintf(_n('%s verdict deleted.', '%s verdicts deleted.', $count, 'ai-spamfilter'), number_format_i18n($count))],
        ];
        if (isset($messages[$notice])) {
            self::notice(...$messages[$notice]);
        }
        $config = Providers::config();
        if (!is_configured()) {
            self::notice('info', __('The AI check and the check for known spammers start once you save the settings. From then on, submitted text goes to the provider you choose, and the IP address of the sender to Stop Forum Spam.', 'ai-spamfilter'));
        } elseif (!Providers::ready($config)) {
            /* translators: %s: API provider */
            self::notice('warning', sprintf(__('There is no key or model for %s. Only the fixed rules work now.', 'ai-spamfilter'), Providers::name($config['provider'])));
        }
    }

    private static function notice(string $type, string $message): void
    {
        printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($type), esc_html($message));
    }
}
