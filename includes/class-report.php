<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Weekoverzicht per mail, en een bericht als de AI niet meer werkt. Staat standaard uit. */
class Report
{
    public const STATE = 'ai_spamfilter_report';

    public static function register(): void
    {
        // Vóór de wachtrij met reacties: die kan lang duren.
        add_action(QUEUE_HOOK, [self::class, 'run'], 5);
    }

    /** Elk uur; stuurt alleen iets als het tijd is of als er iets mis is. */
    public static function run(): void
    {
        if (!settings()['report']) {
            return;
        }
        $state = get_option(self::STATE, []);
        $state = (is_array($state) ? $state : []) + ['week' => '', 'alerted' => false];
        $new = $state;
        $results = Log::latest_ai(2);
        if (!self::is_failing($results)) {
            $new['alerted'] = false;
        } elseif (!$state['alerted']) {
            $new['alerted'] = self::send_alert($results[0]);
        }
        $week = self::due_week(current_datetime());
        if ($week !== $state['week'] && self::send_overview()) {
            $new['week'] = $week;
        }
        if ($new !== $state) {
            update_option(self::STATE, $new, false);
        }
    }

    /** Eén mislukte controle kan toeval zijn, twee achter elkaar niet. */
    public static function is_failing(array $results): bool
    {
        return count($results) >= 2 && !array_filter($results, fn($row) => $row->verdict !== 'error');
    }

    /** De week waarvan het overzicht verstuurd moet zijn; een nieuwe begint maandag om 8 uur. */
    public static function due_week(\DateTimeImmutable $now): string
    {
        return $now->modify('-8 hours')->format('o-W');
    }

    private static function send_alert(object $row): bool
    {
        return self::send(
            __('The AI check does not work', 'ai-spamfilter'),
            [
                __('The last AI checks failed. Messages are now only checked with the fixed rules, so more spam may come through.', 'ai-spamfilter'),
                /* translators: %s: error message */
                sprintf(__('Error: %s', 'ai-spamfilter'), Log::reason_label($row->reason)),
                __('Check the key, the credit and the model:', 'ai-spamfilter') . "\n" . self::url('settings'),
            ]
        );
    }

    private static function send_overview(): bool
    {
        $counts = Log::week_counts();
        $lines = [];
        foreach (Log::verdict_labels() as $verdict => $label) {
            $lines[] = $label . ': ' . number_format_i18n($counts[$verdict] ?? 0);
        }
        $body = [__('The past 7 days:', 'ai-spamfilter') . "\n" . implode("\n", $lines)];
        $doubtful = array_map(
            fn($row) => '- ' . Integrations::label($row) . ' (' . (int) $row->confidence . '%): ' . Log::reason_label($row->reason),
            Log::week_doubtful(10)
        );
        if ($doubtful) {
            $body[] = __('Marked as spam with the least certainty. Is there a real message among them?', 'ai-spamfilter') . "\n" . implode("\n", $doubtful);
        }
        $body[] = __('View and correct:', 'ai-spamfilter') . "\n" . self::url('verdicts');
        return self::send(__('Spam overview of the past week', 'ai-spamfilter'), $body);
    }

    /** @param string[] $paragraphs */
    private static function send(string $subject, array $paragraphs): bool
    {
        $site = wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES);
        return (bool) wp_mail(settings()['report_email'] ?: get_option('admin_email'), "[$site] $subject", implode("\n\n", $paragraphs) . "\n");
    }

    private static function url(string $tab): string
    {
        return admin_url('admin.php?page=ai-spamfilter&tab=' . $tab);
    }
}
