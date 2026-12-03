-- Run after migration 134 with @tag_site_id set to the intended sites.id.
-- Only NULL is eligible. Empty arrays are intentional editorial choices.
SET NAMES utf8mb4;
START TRANSACTION;

UPDATE blog_posts
SET tags = CASE
  WHEN slug = 'proc-mit-svatebni-video' THEN JSON_ARRAY('Svatba', 'Svatební video', 'Tipy')
  WHEN slug = 'jak-vybrat-misto-na-foceni' THEN JSON_ARRAY('Focení', 'Tipy')
  WHEN slug LIKE 'rodinne-%' THEN JSON_ARRAY('Rodinné focení')
  WHEN slug LIKE 'reklamni-%' THEN JSON_ARRAY('Reklama', 'Foto a video')
  WHEN slug LIKE 'svatba-%' OR slug LIKE '%-svatba-%' THEN JSON_ARRAY('Svatba', 'Svatební příběh')
  WHEN slug LIKE 'svatebni-%' THEN JSON_ARRAY('Svatba', 'Tipy')
  ELSE JSON_ARRAY('Blog')
END
WHERE site_id = @tag_site_id AND tags IS NULL;
SET @tag_blog_count = ROW_COUNT();

UPDATE portfolio_entries
SET tags = CASE
  WHEN (slug LIKE 'svatba-%' OR slug LIKE 'svatebni-%') AND content_type = 'video'
    THEN JSON_ARRAY('Svatba', 'Svatební klip')
  WHEN slug IN ('kamila-a-matej', 'aneta-a-martin', 'lenka-a-lukas', 'marie-a-miroslav',
                'martina-a-jaroslav', 'simona-a-michal', 'lubos-a-iva', 'lucie-a-jarek')
    OR slug LIKE 'svatba-%' OR slug LIKE 'svatebni-%'
    THEN JSON_ARRAY('Svatba', 'Fotografie')
  WHEN slug LIKE 'rodina-%' OR slug LIKE 'rodinne-%' THEN JSON_ARRAY('Rodinné focení', 'Fotografie')
  WHEN slug LIKE 'tehotenske-%' THEN JSON_ARRAY('Těhotenské focení', 'Fotografie')
  WHEN slug LIKE 'modelka-%' OR slug LIKE 'portretni-%' OR slug = 'lea-foceni-pro-ritualni-saty'
    THEN JSON_ARRAY('Portrét', 'Fotografie')
  WHEN slug = 'firemni-portret' THEN JSON_ARRAY('Portrét', 'Firmy', 'Fotografie')
  WHEN slug LIKE 'reklamni-%' THEN JSON_ARRAY('Reklama', 'Foto a video')
  WHEN content_type = 'video' THEN JSON_ARRAY('Video')
  ELSE JSON_ARRAY('Fotografie')
END
WHERE site_id = @tag_site_id AND tags IS NULL;
SET @tag_portfolio_count = ROW_COUNT();

UPDATE media m
SET m.tags = CASE
  WHEN m.mime_type LIKE 'video/%' THEN JSON_ARRAY('Video')
  WHEN m.original_filename LIKE 'wedding-blog-%' OR m.original_filename LIKE 'svatba-%'
    OR m.original_filename LIKE 'snubni-prsteny-%' OR m.original_filename LIKE 'portfolio-svatba-%'
    THEN JSON_ARRAY('Fotografie', 'Svatba')
  WHEN m.original_filename LIKE 'rodin%-%' OR m.original_filename LIKE 'portfolio-rodina-%'
    THEN JSON_ARRAY('Fotografie', 'Rodinné focení')
  WHEN m.original_filename LIKE 'tehotenske-%' OR m.original_filename LIKE 'portfolio-tehotenske-%'
    THEN JSON_ARRAY('Fotografie', 'Těhotenské focení')
  WHEN m.original_filename LIKE 'portfolio-modelka-%' OR m.original_filename LIKE 'portret-%'
    THEN JSON_ARRAY('Fotografie', 'Portrét')
  WHEN m.original_filename LIKE 'favicon%' OR m.original_filename LIKE 'rb-logo-%'
    OR m.original_filename LIKE 'android-chrome-%' OR m.original_filename = 'apple-touch-icon.png'
    THEN JSON_ARRAY('Identita webu')
  WHEN m.original_filename IN ('weare2.png', 'weare4.jpg', 'weare5.jpg', 'aboutuszdenek.jpg',
       'zdenek-cernohlavek-fotograf.png', 'tomas-sincl-kameraman.png', 'fallback tomáš.png')
    THEN JSON_ARRAY('O nás', 'Tým')
  WHEN m.original_filename LIKE 'hero-%' OR m.original_filename LIKE 'og-share-%'
    THEN JSON_ARRAY('Obrázek webu')
  WHEN m.mime_type LIKE 'image/%' AND (
    EXISTS (
      SELECT 1 FROM blog_media bm JOIN blog_posts b ON b.id = bm.blog_post_id
      WHERE bm.media_id = m.id AND b.site_id = m.site_id AND JSON_CONTAINS(b.tags, JSON_QUOTE('Svatba'))
    ) OR EXISTS (
      SELECT 1 FROM portfolio_media pm JOIN portfolio_entries p ON p.id = pm.portfolio_id
      WHERE pm.media_id = m.id AND p.site_id = m.site_id AND JSON_CONTAINS(p.tags, JSON_QUOTE('Svatba'))
    )
  ) THEN JSON_ARRAY('Fotografie', 'Svatba')
  WHEN m.mime_type LIKE 'image/%' THEN JSON_ARRAY('Obrázek')
  WHEN m.mime_type LIKE 'audio/%' THEN JSON_ARRAY('Zvuk')
  ELSE JSON_ARRAY('Soubor')
END
WHERE m.site_id = @tag_site_id AND m.tags IS NULL;
SET @tag_media_count = ROW_COUNT();

COMMIT;
SELECT @tag_site_id AS site_id, EXISTS(SELECT 1 FROM sites WHERE id = @tag_site_id) AS site_found,
       @tag_blog_count AS blog_posts_tagged, @tag_portfolio_count AS portfolio_entries_tagged,
       @tag_media_count AS media_tagged;
