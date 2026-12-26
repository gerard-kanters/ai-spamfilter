<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Beheerpagina AI Spamfilter > Beoordelingen: het logboek, met de knop om een vergissing te herstellen. */
class AdminLog
{
    public static function release(): void
    {
        $id = absint(wp_unslash($_POST['id'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        Admin::guard('ai_spamfilter_release_' . $id);
        $row = Log::get($id);
        $released = $row && $row->verdict === 'spam' && Integrations::release($row);
        if ($released) {
            Log::set($id, ['verdict' => 'released']);
        }
        Admin::redirect(Admin::LOG_PAGE, $released ? 'vrijgegeven' : 'mislukt');
    }

    public static function render(): void
    {
        $verdicts = self::verdicts();
        $filter = sanitize_key($_GET['oordeel'] ?? 'spam'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        $filter = isset($verdicts[$filter]) ? $filter : '';
        $rows = Log::latest($filter);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Verdicts', 'ai-spamfilter'); ?></h1>
            <?php Admin::notices(); ?>
            <p>
                <?php foreach ($verdicts + ['alles' => __('All', 'ai-spamfilter')] as $key => $label) : ?>
                    <a class="button<?php echo ($filter ?: 'alles') === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url(Admin::url(Admin::LOG_PAGE, ['oordeel' => $key])); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Date', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Source', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Verdict', 'ai-spamfilter'); ?></th><th><?php esc_html_e('By', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Confidence', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Reason', 'ai-spamfilter'); ?></th><th></th></tr></thead>
                <tbody>
                <?php if (!$rows) : ?><tr><td colspan="7"><?php esc_html_e('Nothing yet.', 'ai-spamfilter'); ?></td></tr><?php endif; ?>
                <?php array_map([self::class, 'render_row'], $rows); ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_row(object $row): void
    {
        $url = Integrations::entry_url($row);
        ?>
        <tr>
            <td><?php echo esc_html($row->created_at); ?></td>
            <td>
                <?php if ($url !== '') : ?>
                    <a href="<?php echo esc_url($url); ?>"><?php echo esc_html(self::source_label($row)); ?></a>
                <?php else : ?>
                    <?php echo esc_html(self::source_label($row)); ?>
                <?php endif; ?>
            </td>
            <td><?php echo esc_html(self::verdicts()[$row->verdict] ?? $row->verdict); ?></td>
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
        <?php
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

    private static function method_label(string $method): string
    {
        return match ($method) {
            'ai'    => 'AI',
            'sfs'   => 'Stop Forum Spam',
            'bot'   => __('Bot check', 'ai-spamfilter'),
            default => __('Fixed rule', 'ai-spamfilter'),
        };
    }

    private static function source_label(object $row): string
    {
        return match ($row->source) {
            /* translators: %s: email address */
            'newsletter' => sprintf(__('Newsletter: %s', 'ai-spamfilter'), $row->email),
            /* translators: %s: email address */
            'account'    => sprintf(__('Registration: %s', 'ai-spamfilter'), $row->email),
            'login'      => __('Login page', 'ai-spamfilter'),
            /* translators: %d: comment number */
            'comment'    => $row->object_id ? sprintf(__('Comment %d', 'ai-spamfilter'), $row->object_id) : __('Comment', 'ai-spamfilter'),
            default      => self::form_label($row),
        };
    }

    private static function form_label(object $row): string
    {
        $class = Integrations::FORMS[$row->source] ?? null;
        $name = $class ? $class::NAME : $row->source;
        if ($row->object_id) {
            /* translators: %d: entry number */
            return $name . ': ' . sprintf(__('Entry %d', 'ai-spamfilter'), $row->object_id);
        }
        /* translators: %d: form number */
        return $row->form_id ? $name . ': ' . sprintf(__('Form %d', 'ai-spamfilter'), $row->form_id) : $name;
    }
}
