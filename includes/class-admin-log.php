<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/** Tabblad Beoordelingen: het logboek, om vergissingen te herstellen en spam op te ruimen. */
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
        Admin::redirect(Admin::LOG_TAB, $released ? 'vrijgegeven' : 'mislukt');
    }

    /** De aangevinkte oordelen, of alle spam. Een heel lange lijst gaat in delen, zodat het verzoek niet vastloopt. */
    public static function delete(): void
    {
        Admin::guard('ai_spamfilter_delete');
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() controleert de nonce.
        $ids = array_map('absint', (array) wp_unslash($_POST['ids'] ?? []));
        $rows = isset($_POST['all_spam']) ? Log::latest('spam', 1000) : array_filter(array_map([Log::class, 'get'], $ids));
        $filter = sanitize_key($_POST['oordeel'] ?? '');
        // phpcs:enable
        $stop = time() + 20;
        $count = 0;
        foreach ($rows as $row) {
            if (time() >= $stop) {
                break;
            }
            Integrations::delete($row);
            ++$count;
        }
        Admin::redirect(Admin::LOG_TAB, 'verwijderd', ['aantal' => $count, 'oordeel' => $filter]);
    }

    public static function render(): void
    {
        $verdicts = self::verdicts();
        $filter = sanitize_key($_GET['oordeel'] ?? 'spam'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- alleen weergave.
        $filter = isset($verdicts[$filter]) ? $filter : '';
        $rows = Log::latest($filter);
        ?>
        <p>
            <?php foreach ($verdicts + ['alles' => __('All', 'ai-spamfilter')] as $key => $label) : ?>
                <a class="button<?php echo ($filter ?: 'alles') === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url(Admin::url(Admin::LOG_TAB, ['oordeel' => $key])); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </p>
        <?php self::render_delete($filter, (bool) $rows); ?>
        <table class="widefat striped">
            <thead><tr>
                <td class="check-column"><input type="checkbox" aria-label="<?php esc_attr_e('Select all', 'ai-spamfilter'); ?>"></td>
                <th><?php esc_html_e('Date', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Source', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Verdict', 'ai-spamfilter'); ?></th><th><?php esc_html_e('By', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Confidence', 'ai-spamfilter'); ?></th><th><?php esc_html_e('Reason', 'ai-spamfilter'); ?></th><th></th>
            </tr></thead>
            <tbody>
            <?php if (!$rows) : ?><tr><td colspan="8"><?php esc_html_e('Nothing yet.', 'ai-spamfilter'); ?></td></tr><?php endif; ?>
            <?php array_map([self::class, 'render_row'], $rows); ?>
            </tbody>
        </table>
        <?php
    }

    /** De selectievakjes in de tabel horen via hun form-attribuut bij dit formulier; elke rij heeft zelf al een formulier. */
    private static function render_delete(string $filter, bool $hasRows): void
    {
        if (!$hasRows) {
            return;
        }
        $spam = $filter === 'spam' ? Log::count('spam') : 0;
        $warning = __('This cannot be undone. Spam is also permanently deleted from the form plugin or the comments.', 'ai-spamfilter');
        ?>
        <form id="ais-delete" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm(<?php echo esc_attr(wp_json_encode($warning)); ?>)">
            <input type="hidden" name="action" value="ai_spamfilter_delete">
            <input type="hidden" name="oordeel" value="<?php echo esc_attr($filter ?: 'alles'); ?>">
            <?php wp_nonce_field('ai_spamfilter_delete'); ?>
            <p>
                <button class="button"><?php esc_html_e('Delete selected', 'ai-spamfilter'); ?></button>
                <?php if ($spam) : ?>
                    <button class="button" name="all_spam" value="1"><?php
                        /* translators: %s: number of entries */
                        echo esc_html(sprintf(__('Delete all spam (%s)', 'ai-spamfilter'), number_format_i18n($spam)));
                    ?></button>
                <?php endif; ?>
            </p>
        </form>
        <?php
    }

    private static function render_row(object $row): void
    {
        $url = Integrations::entry_url($row);
        ?>
        <tr>
            <th scope="row" class="check-column"><input type="checkbox" form="ais-delete" name="ids[]" value="<?php echo (int) $row->id; ?>" aria-label="<?php echo esc_attr(self::source_label($row)); ?>"></th>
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
