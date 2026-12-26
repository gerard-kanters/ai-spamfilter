<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const OPTION = 'ai_spamfilter';

/** Instellingen, aangevuld met de standaardwaarden. */
function settings(): array
{
    $saved = get_option(OPTION, []);
    $settings = array_merge([
        'forms'            => true,
        'comments'         => true,
        'newsletter'       => true,
        'registrations'    => true,
        'bot_check'        => true,
        // Wat iets naar buiten stuurt of je kan buitensluiten, zet de beheerder zelf aan.
        'reputation'       => false,
        'trusted_ips'      => '',
        'login'            => false,
        'xmlrpc'           => false,
        'ai_registrations' => false,
        'skip_forms'       => [],
        'ai_forms'         => true,
        'ai_comments'      => true,
        'ai_newsletter'    => true,
        'provider'         => Providers::default_provider(),
        'custom_url'       => '',
        'api_keys'         => [],
        'models'           => [],
        'context'          => '',
        'threshold'        => 80,
        'daily_limit'      => 200,
        'retention_days'   => 90,
    ], is_array($saved) ? $saved : []);
    // Tot versie 1.3 stonden hier alleen nummers van Fluent Forms.
    $settings['skip_forms'] = array_map(fn($id) => is_numeric($id) ? 'fluentform:' . $id : (string) $id, $settings['skip_forms']);
    return $settings;
}
