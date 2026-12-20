<?php

declare(strict_types=1);

use App\View\ViewFactory;
use App\ViewModels\HomepageData;

require dirname(__DIR__) . '/vendor/autoload.php';

$entries = [
    ['slug' => 'svatebni-klip', 'title' => 'Klip & fotografie', 'content_type' => 'video', 'tags' => '["Svatba","Svatební klip","Focení v přírodě","Architektura"]'],
    ['slug' => 'foto', 'title' => 'Fotografie', 'content_type' => 'photo', 'tags' => '["Svatba","Páry","Focení v přírodě","Architektura"]'],
    ['slug' => 'ostatni', 'title' => 'Ostatní', 'content_type' => 'photo', 'tags' => '["Rodinné focení","Ateliéry"]'],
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

$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="svatba"])'), 'Svatby (1)'), 'Count only tagged wedding photos');
$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="svatební klip"])'), 'Svatební klipy (1)'), 'Count wedding clips separately');
$check(str_contains($xpath->evaluate('string(//*[@data-work-filter="rodinné focení"])'), 'Rodinné focení (1)'), 'Count family galleries');
$check($xpath->evaluate('count(//*[@data-work-filter="ateliéry"])') === 0.0, 'Hide the separate studio filter');
$check($stories[2]['badge'] === 'Rodinné focení' && in_array('ateliéry', $stories[2]['tags'], true), 'Keep the studio tag while presenting the family badge');
$check(str_contains($xpath->evaluate('string((//*[@data-work-item])[1]/@data-tags)'), '"svatba"'), 'Keep the original wedding tag on the video');
$check($xpath->evaluate('string((//*[@data-work-item])[1]/@data-filter-tags)') === '["svatební klip","focení v přírodě","architektura"]', 'Send the same restricted membership to the browser');
$check($xpath->evaluate('count(//*[@data-work-filter])') === 5.0, 'Show five filters with all stories');
$check($xpath->evaluate('count(//*[@data-work-filter="zásnuby" or @data-work-filter="architektura" or @data-work-filter="focení v přírodě"])') === 0.0, 'Keep secondary themes out of the public controls');
$check($xpath->evaluate('count(//*[@data-work-filter="dron"])') === 0.0, 'Keep the drone filter hidden');
$check($xpath->evaluate('string(//*[@data-work-badge])') === 'Svatební klip', 'Show the more specific tag first');
$check($xpath->evaluate('string(//*[@data-work-detail]/@href)') === '/svatebni-klip', 'Link to the slug');
$check($xpath->evaluate('string(//*[@data-work-description])') === 'Vybraný popis příběhu', 'Use curated description');
$check($xpath->evaluate('string(//*[@data-work-image]/@style)') === 'object-position:80% 30%', 'Preserve the Hero focal point');
$check($xpath->evaluate('string(//*[@data-work-image]/@data-responsive-profile)') === 'homepage-showcase', 'Use the dedicated large image profile');
$check($xpath->evaluate('string((//*[@data-work-item])[1]/@data-image)') === '/media/hero.webp', 'Use the local video poster in the carousel');
$check(!str_contains($html, 'youtube.com') && !str_contains($html, 'data-hd-poster'), 'No external video thumbnail or upgrade before consent');
$check($xpath->evaluate('count(//*[@data-work-item and not(@hidden)])') === 2.0, 'Initial sidebar omits the featured story');

$intro = HomepageData::portfolioStory([
    'slug' => 'uvodni-clanek', 'title' => 'Úvodní článek', 'description' => 'Příběh svatby',
    'is_intro_article' => 1, 'content_type' => 'video', 'tags' => '["Svatba","Svatební klip"]',
], '/media/clanek.webp', '/media/clanek.webp', true);
$html = ViewFactory::forTheme('golden-bash-diagonal')->render('partials/home-portfolio-showcase', [
    'stories' => array_merge([$intro], $stories),
]);
$dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$check($xpath->evaluate('string(//*[@data-work-layout]//*[@data-work-detail]/@href)') === '/uvodni-clanek', 'Show the introductory article in the main panel');
$check($xpath->evaluate('string(//*[@data-work-layout]//*[@data-work-detail-label])') === 'Přečíst příběh', 'Invite readers to open the article');
$check($xpath->evaluate('count(//*[contains(@class,"portfolio-intro-article")])') === 0.0, 'Do not render a second introductory card');
$check($intro['filterTags'] === ['svatba'] && $intro['badge'] === 'Článek', 'Show an introductory article without video labeling');
echo "PASS: showcase data, counts, thumbnail links, and introductory article in the featured panel.\n";
