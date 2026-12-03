<?php

declare(strict_types=1);

use App\View\ViewFactory;
use App\ViewModels\HomepageData;

require dirname(__DIR__) . '/vendor/autoload.php';

$entries = [
    ['slug' => 'svatebni-klip', 'title' => 'Klip & fotografie', 'tags' => '["Svatba","Svatební klip","Focení v přírodě","Architektura"]'],
    ['slug' => 'foto', 'title' => 'Fotografie', 'tags' => '["Svatba","Focení v přírodě","Architektura","Zlatá hodina","Zásnuby"]'],
    ['slug' => 'ostatni', 'title' => 'Ostatní', 'tags' => '["Focení v přírodě","Svatební detaily","Svatební přípravy"]'],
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
    true,
    $entry['slug'] === 'svatebni-klip' ? 'https://img.youtube.com/vi/E29Cz-B2UdA/maxresdefault.jpg' : ''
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
$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="focení v přírodě"])'), 'Focení v přírodě (3)'), 'Show the highest count');
$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="architektura"])'), 'Architektura (2)'), 'Show the second-highest count');
$check($xpath->evaluate('count(//*[@data-work-filter])') === 6.0, 'Limit filters to six with all stories');
$check($xpath->evaluate('count(//*[@data-work-filter="zásnuby" or @data-work-filter="zlatá hodina" or @data-work-filter="svatební detaily" or @data-work-filter="svatební přípravy"])') === 0.0, 'Hide engagement and the three lower-ranked themes');
$check($xpath->evaluate('count(//*[@data-work-filter="dron"])') === 0.0, 'Keep the drone filter hidden');
$check($xpath->evaluate('string(//*[@data-work-badge])') === 'Svatební klip', 'Show the more specific tag first');
$check($xpath->evaluate('string(//*[@data-work-detail]/@href)') === '/svatebni-klip', 'Link to the slug');
$check($xpath->evaluate('string(//*[@data-work-description])') === 'Vybraný popis příběhu', 'Use curated description');
$check($xpath->evaluate('string(//*[@data-work-image]/@style)') === 'object-position:80% 30%', 'Preserve the Hero focal point');
$check($xpath->evaluate('string(//*[@data-work-image]/@data-responsive-profile)') === 'homepage-showcase', 'Use the dedicated large image profile');
$check(str_ends_with($xpath->evaluate('string((//*[@data-work-item])[1]/@data-hd-poster)'), '/maxresdefault.jpg'), 'Pass the optional video upgrade to the carousel');
$check($xpath->evaluate('count(//*[@data-work-item and not(@hidden)])') === 2.0, 'Initial sidebar omits the featured story');
echo "PASS: showcase data, counts, thumbnail links, and featured story markup.\n";
