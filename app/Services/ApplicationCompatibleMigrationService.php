<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SiteRepository;
use App\Core\Database;
use App\Core\Env;

final class ApplicationCompatibleMigrationService
{
    private const STAGING_TAG_MIGRATION = '136_tag_existing_staging_content.sql';
    private const STAGING_COUPLE_MIGRATION = '137_tag_staging_wedding_couple_galleries.sql';
    private const STAGING_PHOTO_THEMES_MIGRATION = '138_tag_staging_photo_themes.sql';
    private const STAGING_STUDIO_MIGRATION = '139_tag_staging_studio_gallery.sql';
    private const RELEASE_TAG_MIGRATION = '140_release_rb_content_tags.sql';
    private const STAGING_URL = 'https://staging.rbvideosphotos.cz';
    private const PRODUCTION_URL = 'https://rbvideosphotos.cz';
    private const STAGING_TAG_MIGRATIONS = [
        self::STAGING_TAG_MIGRATION,
        self::STAGING_COUPLE_MIGRATION,
        self::STAGING_PHOTO_THEMES_MIGRATION,
        self::STAGING_STUDIO_MIGRATION,
    ];
    private const STUDIO_TAGS = ['rodina-vanocni-studio' => ['Ateliéry']];

    private const SUPPORTED_MIGRATIONS = [
        '048_restore_complete_pricing_content.sql',
        '050_restore_missing_production_seo_pages.sql',
        '051_restore_homepage_about_visual.sql',
        '052_restore_sixth_homepage_service.sql',
        '054_optimize_homepage_lcp_media.sql',
        '055_apply_content_seo_remediation.sql',
        '067_fix_mix_manifest_model_count_copy.sql',
        '085_replace_homepage_about_visual_with_weare4.sql',
        '086_replace_homepage_about_visual_with_weare5.sql',
        '087_apply_approved_site_defaults_and_about_profile.sql',
        '095_set_first_portfolio_cover_weare5.sql',
        '097_replace_first_service_visual_with_weare5.sql',
        '098_revert_first_portfolio_cover_weare5.sql',
        '101_replace_about_cameraman_video_fallback.sql',
        '102_replace_work_listing_hero.sql',
        '106_replace_approved_video_portfolio.sql',
    ];

    // These SQL updates depend on the row inserted by deferred migration 123.
    // Keep the whole chain in the deferred pass, after video replacement 106.
    private const PORTFOLIO_STORY_MIGRATIONS = [
        '123_add_natalie_david_wedding_portfolio.sql',
        '124_rewrite_natalie_david_story_narrative.sql',
        '125_add_internal_links_natalie_david_story.sql',
        '126_add_cameraman_voice_natalie_david_story.sql',
        '127_remove_photographer_claim_natalie_david_story.sql',
        '128_remove_unusual_venue_claim_natalie_david_story.sql',
        '129_move_venue_aside_natalie_david_story.sql',
        '130_describe_venue_as_event_area_natalie_david_story.sql',
        '131_use_cameraman_text_natalie_david_story.sql',
    ];

    private SiteRepository $sites;
    private DemoContentSeeder $seeder;

    public function __construct(?SiteRepository $sites = null, ?DemoContentSeeder $seeder = null)
    {
        $this->sites = $sites ?: new SiteRepository();
        $this->seeder = $seeder ?: new DemoContentSeeder();
    }

    public function supports(string $migrationName): bool
    {
        return in_array($migrationName, self::SUPPORTED_MIGRATIONS, true)
            || in_array($migrationName, self::PORTFOLIO_STORY_MIGRATIONS, true)
            || in_array($migrationName, self::STAGING_TAG_MIGRATIONS, true)
            || $migrationName === self::RELEASE_TAG_MIGRATION;
    }

    /**
     * Content-only upgrades need the complete demo dataset. During a clean
     * Armagedon reset the current DemoContentSeeder runs immediately after the
     * base seed, so the SQL marker is applied normally instead of dispatching
     * an upgrade against data that does not exist yet.
     */
    public function requiresExistingDemoContent(string $migrationName): bool
    {
        if (in_array($migrationName, self::STAGING_TAG_MIGRATIONS, true) || $migrationName === self::RELEASE_TAG_MIGRATION) {
            return true;
        }
        return in_array($migrationName, [
            '055_apply_content_seo_remediation.sql',
            '067_fix_mix_manifest_model_count_copy.sql',
            '095_set_first_portfolio_cover_weare5.sql',
            '097_replace_first_service_visual_with_weare5.sql',
            '098_revert_first_portfolio_cover_weare5.sql',
            '101_replace_about_cameraman_video_fallback.sql',
            '102_replace_work_listing_hero.sql',
        ], true);
    }

    public function apply(string $migrationName): string
    {
        if (!$this->supports($migrationName)) {
            throw new \InvalidArgumentException('Migrace nema application-compatible handler: ' . $migrationName);
        }

        $site = $this->sites->findFirst();
        if (!$site) {
            throw new \RuntimeException('Application-compatible migrace vyzaduje existujici web: ' . $migrationName);
        }

        if (in_array($migrationName, self::PORTFOLIO_STORY_MIGRATIONS, true)) {
            $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $migrationName);
            if ($sql === false) {
                throw new \RuntimeException('Obsahovou migraci nelze načíst: ' . $migrationName);
            }
            Database::getInstance()->exec($sql);
            return 'application-compatible';
        }

        $siteId = (int)$site['id'];
        $seeder = $this->seeder;
        $appUrl = rtrim(Env::get('APP_URL', ''), '/');
        if (in_array($migrationName, self::STAGING_TAG_MIGRATIONS, true) && $appUrl !== self::STAGING_URL) {
            return 'skipped-outside-staging';
        }

        return match ($migrationName) {
            self::STAGING_TAG_MIGRATION => $this->tagExistingContent($siteId),
            self::STAGING_COUPLE_MIGRATION => $this->tagWeddingCouples($siteId),
            self::STAGING_PHOTO_THEMES_MIGRATION => $this->tagPhotoThemes($siteId),
            self::STAGING_STUDIO_MIGRATION => $this->appendPortfolioTags($siteId, self::STUDIO_TAGS),
            self::RELEASE_TAG_MIGRATION => $this->applyReleaseTags($siteId, $appUrl),
            '048_restore_complete_pricing_content.sql' => $this->applyWithoutResult(
                static fn() => $seeder->restoreRealPricingContent($siteId)
            ),
            '050_restore_missing_production_seo_pages.sql' => $this->applyWithoutResult(
                static fn() => $seeder->restoreProductionSeoContent($siteId)
            ),
            '051_restore_homepage_about_visual.sql' => $this->applyWithoutResult(
                static fn() => $seeder->restoreHomepageAboutVisual($siteId)
            ),
            '052_restore_sixth_homepage_service.sql' => $this->applyWithoutResult(
                static fn() => $seeder->restoreSixthService($siteId)
            ),
            '054_optimize_homepage_lcp_media.sql' => 'application-compatible:'
                . $seeder->optimizeHomepageLcpMedia($siteId)
                . '-variants',
            '055_apply_content_seo_remediation.sql' => $this->applyWithoutResult(
                static fn() => $seeder->restoreContentSeoRemediation($siteId)
            ),
            '067_fix_mix_manifest_model_count_copy.sql' => $this->applyWithoutResult(
                static fn() => (new PortfolioDemoContentImporter())->refreshMixManifestModelCopy($siteId)
            ),
            '085_replace_homepage_about_visual_with_weare4.sql' => $this->applyWithoutResult(
                static fn() => $seeder->restoreHomepageAboutVisual($siteId)
            ),
            '086_replace_homepage_about_visual_with_weare5.sql' => $this->applyWithoutResult(
                static fn() => $seeder->replaceHomepageAboutVisualWithWeare5($siteId)
            ),
            '087_apply_approved_site_defaults_and_about_profile.sql' => $this->applyWithoutResult(
                static fn() => $seeder->applyApprovedSiteDefaultsAndAboutProfile($siteId)
            ),
            // 095 dala weare5.jpg omylem do galerie prace kamila-a-matej a je uz nasazena
            // (append-only). Handler zustava jako zamerny no-op, aby 095 na ciste DB i pri
            // replayi porad prosla a SQL marker zustal netknuty; omyl na DB, kde 095 bezela,
            // vraci migrace 098.
            '095_set_first_portfolio_cover_weare5.sql' => $this->applyWithoutResult(
                static fn() => null
            ),
            '097_replace_first_service_visual_with_weare5.sql' => $this->applyWithoutResult(
                static fn() => $seeder->replaceFirstServiceVisualWithWeare5($siteId)
            ),
            '098_revert_first_portfolio_cover_weare5.sql' => $this->applyWithoutResult(
                static fn() => (new PortfolioDemoContentImporter())->revertMistakenWeare5Cover($siteId)
            ),
            '101_replace_about_cameraman_video_fallback.sql' => $this->applyWithoutResult(
                static fn() => $seeder->replaceAboutCameramanFallback($siteId)
            ),
            '102_replace_work_listing_hero.sql' => $this->applyWithoutResult(
                static fn() => $seeder->replaceWorkListingHero($siteId)
            ),
            '106_replace_approved_video_portfolio.sql' => $this->applyWithoutResult(
                static fn() => (new ApprovedVideoPortfolioService())->replace($siteId)
            ),
        };
    }

    private function applyWithoutResult(callable $handler): string
    {
        $handler();
        return 'application-compatible';
    }

    private function applyReleaseTags(int $siteId, string $appUrl): string
    {
        if (!in_array($appUrl, [self::STAGING_URL, self::PRODUCTION_URL], true)) {
            return 'skipped-outside-rb-environments';
        }

        return json_encode([
            'initial' => json_decode($this->tagExistingContent($siteId), true, flags: JSON_THROW_ON_ERROR),
            'couples' => json_decode($this->tagWeddingCouples($siteId), true, flags: JSON_THROW_ON_ERROR),
            'themes' => json_decode($this->tagPhotoThemes($siteId), true, flags: JSON_THROW_ON_ERROR),
            'studio' => json_decode($this->appendPortfolioTags($siteId, self::STUDIO_TAGS), true, flags: JSON_THROW_ON_ERROR),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function tagExistingContent(int $siteId): string
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/database/seeds/tag_existing_content.sql');
        if ($sql === false) {
            throw new \RuntimeException('Nelze načíst SQL pro doplnění štítků.');
        }
        $db = Database::getInstance();
        $db->prepare('SET @tag_site_id = ?')->execute([$siteId]);
        $emulation = $db->getAttribute(\PDO::ATTR_EMULATE_PREPARES);
        $db->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);
        try {
            $batch = $db->query($sql);
            $batch->closeCursor();
        } finally {
            $db->setAttribute(\PDO::ATTR_EMULATE_PREPARES, (bool)$emulation);
        }
        $changed = $db->query('SELECT @tag_blog_count, @tag_portfolio_count, @tag_media_count')
            ->fetch(\PDO::FETCH_NUM);
        $results = [];
        $samples = [
            'blog_posts' => ['slug', 'jak-vybrat-misto-na-foceni'],
            'portfolio_entries' => ['slug', 'kamila-a-matej'],
            'media' => ['original_filename', 'weare5.jpg'],
        ];
        foreach (array_keys($samples) as $index => $table) {
            [$key, $value] = $samples[$table];
            $counts = $db->prepare("SELECT COUNT(*) AS total,
                COUNT(CASE WHEN JSON_LENGTH(tags) > 0 THEN 1 END) AS tagged,
                COUNT(CASE WHEN JSON_LENGTH(tags) = 0 THEN 1 END) AS cleared
                FROM {$table} WHERE site_id = ?");
            $counts->execute([$siteId]);
            $summary = array_map('intval', $counts->fetch());
            if ($summary['total'] === 0 || $summary['total'] !== $summary['tagged'] + $summary['cleared']) {
                throw new \RuntimeException('Kontrola doplnění štítků selhala pro ' . $table);
            }
            $example = $db->prepare("SELECT tags FROM {$table} WHERE site_id = ? AND {$key} = ? ORDER BY id LIMIT 1");
            $example->execute([$siteId, $value]);
            $tags = $example->fetchColumn();
            $results[$table] = $summary + [
                'changed' => (int)$changed[$index],
                'sample_key' => $value,
                'sample_tags' => is_string($tags) ? json_decode($tags, true, 512, JSON_THROW_ON_ERROR) : null,
            ];
        }
        return json_encode(['site_id' => $siteId, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function tagWeddingCouples(int $siteId): string
    {
        // Published photo galleries whose descriptions document a couple portrait session.
        $slugs = [
            'kamila-a-matej', 'aneta-a-martin', 'lenka-a-lukas', 'marie-a-miroslav',
            'martina-a-jaroslav', 'simona-a-michal', 'lubos-a-iva', 'lucie-a-jarek',
            'svatba-obilne-pole', 'svatba-cihlova-zed', 'svatba-lesni-kour',
            'svatba-auta-doprovod', 'svatba-priprava-a-detail',
        ];
        return $this->appendPortfolioTags($siteId, array_fill_keys($slugs, ['Páry']));
    }

    private function tagPhotoThemes(int $siteId): string
    {
        return $this->appendPortfolioTags($siteId, [
            'kamila-a-matej' => ['Focení v přírodě', 'Architektura'],
            'aneta-a-martin' => ['Focení v přírodě', 'Architektura'],
            'lenka-a-lukas' => ['Focení v přírodě', 'Architektura', 'Svatební přípravy'],
            'marie-a-miroslav' => ['Focení v přírodě', 'Svatební detaily'],
            'martina-a-jaroslav' => ['Focení v přírodě', 'Svatební detaily'],
            'simona-a-michal' => ['Focení v přírodě'],
            'lubos-a-iva' => ['Focení v přírodě', 'Svatební přípravy'],
            'lucie-a-jarek' => ['Focení v přírodě', 'Svatební detaily'],
            'lea-foceni-pro-ritualni-saty' => ['Focení v přírodě'],
            'rodina-levandulove-pole' => ['Focení v přírodě'],
            'rodina-na-louce' => ['Focení v přírodě'],
            'tehotenske-ocekavani' => ['Focení v přírodě'],
            'svatba-obilne-pole' => ['Focení v přírodě', 'Zlatá hodina'],
            'svatba-cihlova-zed' => ['Architektura'],
            'svatba-lesni-kour' => ['Focení v přírodě'],
            'svatba-auta-doprovod' => ['Focení v přírodě'],
            'svatba-priprava-a-detail' => ['Focení v přírodě', 'Zlatá hodina', 'Svatební detaily', 'Svatební přípravy'],
            'modelka-boho-a-kvetiny' => ['Focení v přírodě', 'Zlatá hodina'],
            'modelka-mestska-editorialni' => ['Architektura'],
            'modelka-cafe-a-cervene-saty' => ['Focení v přírodě'],
            'modelka-alternativni-gothic' => ['Focení v přírodě'],
            'modelka-boudoir-interier' => ['Focení v přírodě', 'Architektura'],
        ]);
    }

    private function appendPortfolioTags(int $siteId, array $tagsBySlug): string
    {
        $slugs = array_keys($tagsBySlug);
        $db = Database::getInstance();
        $placeholders = implode(', ', array_fill(0, count($slugs), '?'));
        $db->beginTransaction();
        try {
            $select = $db->prepare("SELECT id, slug, tags FROM portfolio_entries
                WHERE site_id = ? AND content_type = 'photo' AND status = 'published'
                  AND slug IN ({$placeholders}) ORDER BY id FOR UPDATE");
            $select->execute([$siteId, ...$slugs]);
            $entries = $select->fetchAll();
            $missing = array_diff($slugs, array_column($entries, 'slug'));
            if ($missing !== []) {
                throw new \RuntimeException('Chybí očekávané publikované galerie: ' . implode(', ', $missing));
            }

            $append = $db->prepare("UPDATE portfolio_entries SET tags = JSON_ARRAY_APPEND(COALESCE(tags, JSON_ARRAY()), '$', ?) WHERE id = ?");
            $changed = [];
            foreach ($entries as $entry) {
                $tags = $entry['tags'] === null ? [] : json_decode($entry['tags'], true, 32, JSON_THROW_ON_ERROR);
                $keys = array_map(static fn(string $tag): string => mb_strtolower($tag, 'UTF-8'), $tags);
                $additions = array_filter(
                    $tagsBySlug[$entry['slug']],
                    static fn(string $tag): bool => !in_array(mb_strtolower($tag, 'UTF-8'), $keys, true)
                );
                foreach ($additions as $label) {
                    $append->execute([$label, $entry['id']]);
                }
                if ($additions !== []) {
                    $changed[] = $entry['slug'];
                }
            }

            $db->commit();
            return json_encode(['reviewed_galleries' => count($entries), 'updated_slugs' => $changed], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
