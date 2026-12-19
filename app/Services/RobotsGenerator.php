<?php

namespace App\Services;

/**
 * Generates independent rules for search crawlers and supported training controls.
 */
class RobotsGenerator
{
    /**
     * Skupiny AI crawleru podle poskytovatele. User-agenty odpovidaji
     * oficialne zverejnenym identifikatorum jednotlivych AI spolecnosti.
     */
    private const AI_CRAWLER_GROUPS = [
        'OpenAI (ChatGPT)' => ['GPTBot', 'ChatGPT-User', 'OAI-SearchBot'],
        'Anthropic (Claude)' => ['ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'anthropic-ai'],
        'Perplexity' => ['PerplexityBot', 'Perplexity-User'],
        'Google Gemini (training and grounding outside Search)' => ['Google-Extended'],
        'Meta AI' => ['Meta-ExternalAgent', 'meta-externalfetcher'],
        'Amazon AI' => ['Amazonbot'],
        'Apple AI' => ['Applebot-Extended'],
        'Common Crawl (pouziva se k treninku vice LLM)' => ['CCBot'],
        'Cohere' => ['cohere-ai'],
    ];

    private const TRAINING_CONTROLS = ['GPTBot', 'ClaudeBot', 'Applebot-Extended'];

    public function __construct(private string $trainingPolicy = 'allow')
    {
        if (!in_array($trainingPolicy, ['allow', 'disallow'], true)) {
            throw new \InvalidArgumentException('SEO_AI_TRAINING must be allow or disallow.');
        }
    }

    public function generate(string $domain): string
    {
        $domain = rtrim($domain, '/');

        $lines = [
            '# Standardni crawlery',
            'User-agent: *',
            'Allow: /',
            '',
            '# AI search, user requests and provider-specific data controls',
        ];

        foreach (self::AI_CRAWLER_GROUPS as $label => $agents) {
            $lines[] = '';
            $lines[] = '# ' . $label;
            foreach ($agents as $agent) {
                $lines[] = 'User-agent: ' . $agent;
                $lines[] = $this->trainingPolicy === 'disallow' && in_array($agent, self::TRAINING_CONTROLS, true)
                    ? 'Disallow: /'
                    : 'Allow: /';
            }
        }

        $lines[] = '';
        $lines[] = '# Strojove citelny souhrn webu pro AI agenty';
        $lines[] = '# Llms: ' . $domain . '/llms.txt';
        $lines[] = '';
        $lines[] = 'Sitemap: ' . $domain . '/sitemap.xml';

        return implode("\n", $lines) . "\n";
    }
}
