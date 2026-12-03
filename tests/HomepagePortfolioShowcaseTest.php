<?php

declare(strict_types=1);

use App\View\ViewFactory;
use App\ViewModels\HomepageData;

require dirname(__DIR__) . '/vendor/autoload.php';

$entries = [
    ['slug' => 'svatebni-klip', 'title' => 'Klip & fotografie', 'tags' => '["Svatba","Svatební klip"]'],
    ['slug' => 'foto', 'title' => 'Fotografie', 'tags' => '["Svatba"]'],
    ['slug' => 'ostatni', 'title' => 'Ostatní', 'tags' => null],
];
$stories = array_map(static fn(array $entry): array => HomepageData::portfolioStory(
    $entry + [
        'description' => '<p>Obsah příběhu</p>',
        'meta_description' => 'Vybraný popis příběhu',
        'published_at' => '2025-08-03 14:00:00',
        'hero_focus_x' => 80,
        'hero_focus_y' => 30,
    ],
    '/media/thumb.webp',
    '/media/hero.webp',
    true
), $entries);

$html = ViewFactory::forTheme('golden-bash-diagonal')->render('partials/home-portfolio-showcase', ['stories' => $stories]);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$check = static function (bool $result, string $test): void {
    if (!$result) {
        throw new RuntimeException($test);
    }
};

$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="svatba"])'), 'Svatby (2)'), 'Count actual matching tags');
$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="zásnuby"])'), 'Zásnuby (0)'), 'Show the exact count for visible tags');
$check($xpath->evaluate('count(//*[@data-work-filter="dron"])') === 0.0, 'Keep the drone filter hidden');
$check($xpath->evaluate('string(//*[@data-work-badge])') === 'Svatební klip', 'Show the more specific tag first');
$check($xpath->evaluate('string(//*[@data-work-detail]/@href)') === '/svatebni-klip', 'Link to the slug');
$check($xpath->evaluate('string(//*[@data-work-description])') === 'Vybraný popis příběhu', 'Use curated description');
$check($xpath->evaluate('string(//*[@data-work-image]/@style)') === 'object-position:80% 30%', 'Preserve the Hero focal point');
$check($xpath->evaluate('count(//*[@data-work-item and not(@hidden)])') === 2.0, 'Initial sidebar omits the featured story');
echo "PASS: showcase data, counts, thumbnail links, and featured story markup.\n";
