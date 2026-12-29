<?php

namespace AiSpamfilter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * API-providers en hun modellen. 'wordpress' gebruikt de AI Client van WordPress 7 met de sleutels uit Instellingen >
 * Connectors; alle andere spreken het OpenAI-formaat (/chat/completions en /models).
 * Een eigen sleutel en model gaan voor; anders gelden die van AI Translate voor dezelfde provider.
 */
class Providers
{
    // phpcs:disable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- De AI Client van WordPress is de eerste keus; deze providers zijn er voor oudere versies en voor providers zonder connector.
    public const LIST = [
        'wordpress'  => ['name' => 'WordPress', 'url' => ''],
        'openrouter' => ['name' => 'OpenRouter', 'url' => 'https://openrouter.ai/api/v1', 'key_page' => 'https://openrouter.ai/settings/keys'],
        'openai'     => ['name' => 'OpenAI/ChatGPT', 'url' => 'https://api.openai.com/v1', 'key_page' => 'https://platform.openai.com/api-keys'],
        'deepseek'   => ['name' => 'DeepSeek', 'url' => 'https://api.deepseek.com/v1', 'key_page' => 'https://platform.deepseek.com/api_keys'],
        'groq'       => ['name' => 'Groq', 'url' => 'https://api.groq.com/openai/v1', 'key_page' => 'https://console.groq.com/keys'],
        'deepinfra'  => ['name' => 'DeepInfra', 'url' => 'https://api.deepinfra.com/v1/openai', 'key_page' => 'https://deepinfra.com/dash/keys'],
        'custom'     => ['name' => 'Custom API', 'url' => ''],
    ];
    // phpcs:enable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
    private const DEFAULT_MODELS = ['openrouter' => 'openai/gpt-6-luna'];
    /** Modellen die geen tekstgesprek voeren. */
    private const NO_CHAT = '/dall-e|whisper|audio|image|realtime|transcribe|tts|embed|moderation|codex|sora|computer-use|deep-research'
        . '|orpheus|rerank|prompt-guard|search-preview|search-api|^babbage|^davinci|:batch$|(?:^|\/)(?:bge|e5|gte)-/i';

    public static function name(string $provider): string
    {
        return match ($provider) {
            'wordpress' => __('WordPress (Settings > Connectors)', 'ai-spamfilter'),
            'custom'    => __('Custom API', 'ai-spamfilter'),
            default     => self::LIST[$provider]['name'],
        };
    }

    /** @return string[] De providers die op deze site te kiezen zijn. */
    public static function available(): array
    {
        $ids = array_keys(self::LIST);
        return self::has_ai_client() ? $ids : array_values(array_diff($ids, ['wordpress']));
    }

    /** Zonder keuze: de sleutel van AI Translate als die er is, anders de connectors van WordPress. */
    public static function default_provider(): string
    {
        return self::has_ai_client() && self::shared_key('openrouter') === '' ? 'wordpress' : 'openrouter';
    }

    private static function has_ai_client(): bool
    {
        return function_exists('wp_ai_client_prompt') && function_exists('wp_supports_ai') && wp_supports_ai();
    }

    /** Is alles ingevuld wat voor een verzoek nodig is? */
    public static function ready(array $config): bool
    {
        return $config['model'] !== '' && ($config['provider'] === 'wordpress' || ($config['url'] !== '' && $config['key'] !== ''));
    }

    /**
     * Alles wat nodig is voor een verzoek.
     *
     * @return array{provider:string,url:string,key:string,model:string}
     */
    public static function config(): array
    {
        $s = settings();
        return self::resolve((string) $s['provider'], (string) $s['custom_url']);
    }

    /** Vul de opgeslagen sleutel en het model aan waar geen eigen waarde is meegegeven. */
    public static function resolve(string $provider, string $customUrl = '', string $key = '', string $model = ''): array
    {
        $provider = in_array($provider, self::available(), true) ? $provider : 'openrouter';
        $url = $provider === 'custom' ? self::clean_url($customUrl) : self::LIST[$provider]['url'];
        $slot = self::slot($provider, $url);
        $s = settings();
        return [
            'provider' => $provider,
            'url'      => $url,
            'key'      => $key ?: (string) ($s['api_keys'][$slot] ?? '') ?: self::shared_key($slot),
            'model'    => $model ?: (string) ($s['models'][$slot] ?? '') ?: self::shared_model($provider, $slot),
        ];
    }

    /** Waar sleutel en model staan. Een eigen API krijgt ze per host, zodat een sleutel nooit naar een andere host gaat. */
    public static function slot(string $provider, string $url): string
    {
        return $provider === 'custom' ? 'custom@' . strtolower((string) wp_parse_url($url, PHP_URL_HOST)) : $provider;
    }

    public static function clean_url(string $url): string
    {
        $url = (string) preg_replace('#/(chat/completions|models)?/*$#', '', esc_url_raw(trim($url), ['https']));
        return wp_parse_url($url, PHP_URL_HOST) ? $url : '';
    }

    public static function shared_key(string $slot): string
    {
        return (string) (Ai::ai_translate()['api_keys'][$slot] ?? '');
    }

    /** Waar je bij deze provider een sleutel aanvraagt; leeg als dat niet kan of als AI Translate er al een heeft. */
    public static function key_page(string $provider): string
    {
        return self::shared_key($provider) === '' ? (self::LIST[$provider]['key_page'] ?? '') : '';
    }

    public static function shared_model(string $provider, string $slot): string
    {
        $shared = Ai::ai_translate();
        if ($provider === 'custom' && self::slot('custom', (string) ($shared['custom_api_url'] ?? '')) !== $slot) {
            return '';
        }
        return (string) ($shared['models'][$provider] ?? '') ?: (self::DEFAULT_MODELS[$provider] ?? '');
    }

    public static function is_host(array $config, string $domain): bool
    {
        $host = strtolower((string) wp_parse_url($config['url'], PHP_URL_HOST));
        return $host === $domain || str_ends_with($host, '.' . $domain);
    }

    public static function headers(array $config): array
    {
        $headers = ['Authorization' => 'Bearer ' . $config['key'], 'Content-Type' => 'application/json'];
        if (self::is_host($config, 'anthropic.com')) {
            $headers += ['x-api-key' => $config['key'], 'anthropic-version' => '2023-06-01'];
        }
        return $headers;
    }

    /** Extra velden per provider: zo min mogelijk nadenken en, waar dat kan, geen dataretentie. */
    public static function options(array $config): array
    {
        if (self::is_host($config, 'openrouter.ai')) {
            return ['max_tokens' => 1000, 'reasoning' => ['effort' => 'low']];
        }
        if (self::is_host($config, 'openai.com')) {
            return ['max_completion_tokens' => 1000, 'reasoning_effort' => 'low'];
        }
        if (self::is_host($config, 'deepseek.com') || self::is_host($config, 'anthropic.com')) {
            return ['max_tokens' => 1000, 'thinking' => ['type' => 'disabled']];
        }
        if (self::is_host($config, 'groq.com') || self::is_host($config, 'deepinfra.com')) {
            return ['max_tokens' => 1000, 'reasoning_effort' => 'low'];
        }
        return ['max_tokens' => 1000];
    }

    /** Velden die nooit mogen wegvallen, ook niet bij een tweede poging. */
    public static function required(array $config): array
    {
        return self::is_host($config, 'openrouter.ai') ? ['provider' => ['zdr' => true, 'data_collection' => 'deny']] : [];
    }

    /**
     * Haal de tekstmodellen van de provider op.
     *
     * @return array<int,array{id:string,label:string}>|\WP_Error
     */
    public static function models(array $config)
    {
        if ($config['provider'] === 'wordpress') {
            return self::connector_models();
        }
        if ($config['url'] === '') {
            return new \WP_Error('ais', __('Enter a valid https address for the API first.', 'ai-spamfilter'));
        }
        if ($config['key'] === '') {
            return new \WP_Error('ais', __('There is no key for this provider.', 'ai-spamfilter'));
        }
        $response = wp_remote_get($config['url'] . '/models', ['timeout' => 20, 'headers' => self::headers($config)]);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code === 401 || $code === 403) {
            return new \WP_Error('ais', sprintf(/* translators: %d: HTTP status code */ __('The provider rejects the key (HTTP %d).', 'ai-spamfilter'), $code));
        }
        // De meeste providers zetten de lijst in 'data', een enkele geeft hem kaal terug.
        $rows = is_array($data) ? ($data['data'] ?? $data) : null;
        if ($code !== 200 || !is_array($rows) || array_values($rows) !== $rows) {
            return new \WP_Error('ais', sprintf(/* translators: %d: HTTP status code */ __('This provider does not return a list of models (HTTP %d). Enter the model manually.', 'ai-spamfilter'), $code));
        }
        $models = [];
        foreach ($rows as $row) {
            $id = is_array($row) ? (string) ($row['id'] ?? '') : '';
            if ($id === '' || preg_match(self::NO_CHAT, $id) || !self::is_text_model($row)) {
                continue;
            }
            $models[$id] = ['id' => $id, 'label' => $id . self::price($row)];
        }
        ksort($models, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values($models);
    }

    /**
     * De tekstmodellen van alle providers die onder Instellingen > Connectors een sleutel hebben.
     *
     * @return array<int,array{id:string,label:string}>|\WP_Error
     */
    private static function connector_models()
    {
        $models = [];
        $error = '';
        $registry = \WordPress\AiClient\AiClient::defaultRegistry();
        $needs = new \WordPress\AiClient\Providers\Models\DTO\ModelRequirements(
            [\WordPress\AiClient\Providers\Models\Enums\CapabilityEnum::textGeneration()],
            []
        );
        foreach ($registry->getRegisteredProviderIds() as $provider) {
            try {
                foreach ($registry->findProviderModelsMetadataForSupport($provider, $needs) as $model) {
                    if (!preg_match(self::NO_CHAT, $model->getId())) {
                        $id = $provider . '/' . $model->getId();
                        $models[$id] = ['id' => $id, 'label' => $id];
                    }
                }
            } catch (\Throwable $e) {
                $error = $provider . ': ' . $e->getMessage(); // Een andere connector kan het nog wel doen.
            }
        }
        if (!$models) {
            return new \WP_Error('ais', $error ?: __('No AI provider is connected yet. Add a key under Settings > Connectors.', 'ai-spamfilter'));
        }
        ksort($models, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values($models);
    }

    private static function is_text_model(array $row): bool
    {
        foreach (['input_modalities', 'output_modalities'] as $side) {
            $modes = $row['architecture'][$side] ?? null;
            if (is_array($modes) && !in_array('text', $modes, true)) {
                return false;
            }
        }
        // DeepInfra geeft alleen tekstmodellen een contextlengte.
        return !array_key_exists('metadata', $row) || !empty($row['metadata']['context_length']);
    }

    /** Prijs per miljoen tokens, als de provider die meldt. */
    private static function price(array $row): string
    {
        $in = $row['metadata']['pricing']['input_tokens'] ?? null;
        $out = $row['metadata']['pricing']['output_tokens'] ?? null;
        if (!is_numeric($in) && is_numeric($row['pricing']['prompt'] ?? null) && is_numeric($row['pricing']['completion'] ?? null)) {
            $in = $row['pricing']['prompt'] * 1000000;
            $out = $row['pricing']['completion'] * 1000000;
        }
        if (!is_numeric($in) || !is_numeric($out) || $in < 0 || $out < 0) {
            return '';
        }
        $format = fn($n) => preg_replace('/[.,]?0+$/', '', number_format_i18n((float) $n, 3));
        /* translators: 1: input price, 2: output price, in dollars per million tokens */
        return ' ' . sprintf(__('($%1$s in / $%2$s out)', 'ai-spamfilter'), $format($in), $format($out));
    }
}
