<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Het menu in de zijbalk en wat beide beheerpagina's delen. */
class Admin
{
    public const LOG_PAGE = 'ai-spamfilter';
    public const SETTINGS_PAGE = 'ai-spamfilter-settings';

    private static string $settingsHook = '';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'add_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/ai-spamfilter.php'), [self::class, 'add_action_link']);
        add_action('admin_post_ai_spamfilter_release', [AdminLog::class, 'release']);
        add_action('admin_post_ai_spamfilter_save', [AdminSettings::class, 'save']);
        add_action('wp_ajax_ai_spamfilter_models', [AdminModels::class, 'fetch']);
        add_action('wp_ajax_ai_spamfilter_test', [AdminModels::class, 'test']);
    }

    public static function add_menu(): void
    {
        $name = __('AI Spamfilter', 'ai-spamfilter');
        $log = __('Verdicts', 'ai-spamfilter');
        $settings = __('Settings', 'ai-spamfilter');
        add_menu_page($name, $name, 'manage_options', self::LOG_PAGE, [AdminLog::class, 'render'], 'dashicons-shield', 101);
        add_submenu_page(self::LOG_PAGE, $name . ': ' . $log, $log, 'manage_options', self::LOG_PAGE, [AdminLog::class, 'render']);
        self::$settingsHook = (string) add_submenu_page(
            self::LOG_PAGE,
            $name . ': ' . $settings,
            $settings,
            'manage_options',
            self::SETTINGS_PAGE,
            [AdminSettings::class, 'render']
        );
    }

    public static function enqueue(string $hook): void
    {
        if ($hook === self::$settingsHook) {
            AdminModels::enqueue();
        }
    }

    public static function add_action_link(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(self::url(self::SETTINGS_PAGE)) . '">' . esc_html__('Settings', 'ai-spamfilter') . '</a>');
        return $links;
    }

    public static function url(string $page, array $args = []): string
    {
        return add_query_arg(['page' => $page] + $args, admin_url('admin.php'));
    }

    /** Terug naar de pagina, met een melding uit notices(). */
    public static function redirect(string $page, string $notice): never
    {
        wp_safe_redirect(self::url($page, ['melding' => $notice]));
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
    public static function notices(): void
    {
        $messages = [
            'opgeslagen'  => ['success', __('Settings saved.', 'ai-spamfilter')],
            'adres'       => ['error', __('Not saved: enter a valid https address for the API.', 'ai-spamfilter')],
            'vrijgegeven' => ['success', __('Released. Emails that were held back have been sent; a comment is waiting for your approval, and a refused visitor can register again.', 'ai-spamfilter')],
            'mislukt'     => ['error', __('Release failed. The entry may have been deleted or changed.', 'ai-spamfilter')],
        ];
        $notice = sanitize_key($_GET['melding'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        if (isset($messages[$notice])) {
            self::notice(...$messages[$notice]);
        }
        $config = Providers::config();
        if (get_option(OPTION) === false) {
            self::notice('info', __('Only the fixed rules work now. The AI check starts once you save the settings; from then on, submitted text is sent to the provider you choose.', 'ai-spamfilter'));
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
