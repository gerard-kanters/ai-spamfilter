<?php
/**
 * Plugin Name: AI Spamfilter
 * Description: Checks contact forms (Contact Form 7, WPForms, Fluent Forms and others), comments, registrations and newsletter sign-ups with fixed rules, known spam addresses and AI. Keeps bots off the login page. Spam from forms is set aside instead of refused.
 * Version: 1.9.0
 * Plugin URI: https://github.com/gerard-kanters/ai-spamfilter
 * Author: NetCare
 * Author URI: https://netcare.nl/
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ai-spamfilter
 * Domain Path: /languages
 */

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const VERSION = '1.9.0';

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/setup.php';
require_once __DIR__ . '/includes/class-log.php';
require_once __DIR__ . '/includes/class-rules.php';
require_once __DIR__ . '/includes/class-providers.php';
require_once __DIR__ . '/includes/class-corrections.php';
require_once __DIR__ . '/includes/class-ai.php';
require_once __DIR__ . '/includes/class-mail.php';
require_once __DIR__ . '/includes/class-reputation.php';
require_once __DIR__ . '/includes/class-guard.php';
require_once __DIR__ . '/includes/class-login.php';
require_once __DIR__ . '/includes/class-integration.php';
require_once __DIR__ . '/includes/integrations/class-fluentforms.php';
require_once __DIR__ . '/includes/integrations/class-contactform7.php';
require_once __DIR__ . '/includes/integrations/class-wpforms.php';
require_once __DIR__ . '/includes/integrations/class-gravityforms.php';
require_once __DIR__ . '/includes/integrations/class-ninjaforms.php';
require_once __DIR__ . '/includes/integrations/class-formidable.php';
require_once __DIR__ . '/includes/integrations/class-forminator.php';
require_once __DIR__ . '/includes/integrations/class-elementorforms.php';
require_once __DIR__ . '/includes/integrations/class-jetpackforms.php';
require_once __DIR__ . '/includes/integrations/class-comments.php';
require_once __DIR__ . '/includes/integrations/class-subscribe2.php';
require_once __DIR__ . '/includes/integrations/class-registrations.php';
require_once __DIR__ . '/includes/class-integrations.php';
require_once __DIR__ . '/includes/class-report.php';
if (is_admin()) {
    require_once __DIR__ . '/includes/class-admin.php';
    require_once __DIR__ . '/includes/class-admin-log.php';
    require_once __DIR__ . '/includes/class-admin-models.php';
    require_once __DIR__ . '/includes/class-admin-settings.php';
}

register_activation_hook(__FILE__, __NAMESPACE__ . '\\activate');
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\\deactivate');

start();
