<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

const OPTION = 'ai_spamfilter';

/** Kwamen later bij en stonden toen standaard uit. */
const LATER_ADDED = ['reputation', 'login', 'xmlrpc'];

/** Of de beheerder de instellingen heeft opgeslagen. Tot dat moment gaat er niets naar buiten. */
function is_configured(): bool
{
    return get_option(OPTION) !== false;
}

/**
 * Alle controles staan standaard aan, op die van registraties met AI na. Alleen een site die al eerder is ingesteld, krijgt er bij een update niet ongevraagd iets
 * bij dat gegevens verstuurt of iemand buitensluit.
 */
function with_defaults(mixed $saved, array $defaults): array
{
    if (!is_array($saved)) {
        return $defaults;
    }
    return $saved + array_fill_keys(LATER_ADDED, false) + $defaults;
}

/** Instellingen, aangevuld met de standaardwaarden. */
function settings(): array
{
    $settings = with_defaults(get_option(OPTION), [
        'forms'            => true,
        'comments'         => true,
        'newsletter'       => true,
        'registrations'    => true,
        'bot_check'        => true,
        'reputation'       => true,
        'trusted_ips'      => '',
        'trusted_senders'  => '',
        'login'            => true,
        'xmlrpc'           => true,
        // Voegt weinig toe: de AI krijgt alleen een gebruikersnaam en een e-mailadres.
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
        'report'           => false,
        'report_email'     => '',
    ]);
    // Tot versie 1.3 stonden hier alleen nummers van Fluent Forms.
    $settings['skip_forms'] = array_map(fn($id) => is_numeric($id) ? 'fluentform:' . $id : (string) $id, $settings['skip_forms']);
    return $settings;
}
