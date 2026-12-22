<?php

declare(strict_types=1);

namespace App\Services\Render;

use App\Core\Logger;
use App\Repositories\PortfolioRepository;
use App\View\ViewFactory;
use App\ViewModels\CenikPageData;

/**
 * Cenik "packages + CTA" section splice - phase 4 of the templating refactor.
 *
 * Replaces the pair of live-only global functions in public/index.php
 * (injectCenikPageLayout() / buildCenikPackageCardsHtml()). Those functions
 * were only reachable from the live request (public/index.php's global
 * scope), so App\Services\PublishService - which boots from a different
 * entry point - could never call them; publish instead fell back to whatever
 * static HTML happened to be baked into the page's content_blocks (a stale,
 * non-accented snapshot, see UKOL.md phase 4 notes). Moving the logic to
 * CenikPageData + archetypes/cenik.phtml, both autoloadable from anywhere,
 * lets PageComposer::composePublish call the exact same splice as
 * composeLive, so live and publish share one source of truth for /cenik.
 *
 * The splice mechanism itself (regex-replacing the page-hero…footer span) is
 * unchanged: /cenik is a generic content_blocks/html_source page, not a
 * dedicated tryServe*Page() route like faq/sluzby, so its hero/breadcrumb/SEO
 * still come from the shared page pipeline - only the package cards + CTA
 * (previously assembled by string concatenation) are now ViewModel + PHTML.
 */
final class CenikPageRenderer
{
    public static function injectServiceOffer(string $html, array $blocks, int $siteId, ?string $themeKey): string
    {
        $id = HomepageSectionRenderer::blockContent($blocks, 'service_package_id');
        if ($id === '') {
            return $html;
        }
        $package = CenikPageData::packageForSite($siteId, $id);
        $contactUrl = '/kontakt?balicek=' . rawurlencode($id) . '#kontakt-form';
        if ($package === null) {
            Logger::warning('pricing', 'The service package is unavailable in the published price list.', ['site_id' => $siteId, 'package_id' => $id]);
            $offer = '<p>Balíček momentálně nemá zveřejněnou cenu. <a href="/cenik">Zobrazit aktuální ceník</a></p>';
        } else {
            $offer = ViewFactory::forTheme($themeKey)->render('partials/service-package-offer', [
                'package' => $package,
                'contactUrl' => $contactUrl,
                'introArticle' => $id === \App\Domain\PricingPackageCatalog::PHOTO_VIDEO_COMPLETE
                    ? (new PortfolioRepository())->firstPublishedIntroArticle($siteId) : null,
            ]);
        }
        $updated = preg_replace_callback(
            '~<div\b[^>]*\bclass="[^"]*\bsvc-detail\b[^"]*"[^>]*>~i',
            static fn(array $match): string => $match[0] . $offer,
            $html,
            1,
            $count
        );
        if ($count === 0 || $updated === null) {
            Logger::warning('pricing', 'No service detail container was found for the configured offer.', ['site_id' => $siteId, 'package_id' => $id]);
            return $html;
        }
        if ($package === null) {
            return $updated;
        }

        return preg_replace_callback(
            '~(<div class="svc-actions">\s*<a href=")/kontakt(")~i',
            static fn(array $match): string => $match[1] . $contactUrl . $match[2],
            $updated
        ) ?? $updated;
    }

    /**
     * $editMode is threaded in explicitly: unlike the routes that build their own
     * ViewFactory (blog/portfolio listings), /cenik is rendered from inside the
     * post-render cascade, so nothing here knows about the admin session unless
     * PageComposer::composeLive passes it. Without it the archetype's
     * inlineAttr() calls stay empty and inline editing cannot work on /cenik at
     * all. The publish cascade deliberately leaves it false - published pages are
     * static, logged-out snapshots.
     */
    public static function inject(string $html, array $blocks, string $pageKey, ?string $themeKey = null, bool $editMode = false): string
    {
        if ($pageKey !== 'cenik') {
            return $html;
        }

        $data = CenikPageData::fromBlocks($blocks);
        if ($data['packages'] === []) {
            return $html;
        }

        $content = ViewFactory::forTheme($themeKey, ['editMode' => $editMode])->render('archetypes/cenik', $data);

        $updated = preg_replace(
            '~(<section\b[^>]*\bclass=(["\'])[^"\']*\bpage-hero\b[^"\']*\2[^>]*>.*?</section>)\s*.*?(<footer\b)~is',
            '$1' . $content . '$3',
            $html,
            1,
            $count
        );

        if ($count > 0 && is_string($updated)) {
            return $updated;
        }

        return preg_replace('~(<footer\b)~i', $content . '$1', $html, 1) ?? $html;
    }
}
