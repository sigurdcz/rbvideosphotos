-- The RB demo uses the team photograph weare5.jpg. Keep custom blocks intact.
INSERT INTO content_blocks (page_id, block_key, block_type, label, content, autofill_disabled, sort_order)
SELECT p.id, 'home_about_cards', 'html', 'Homepage – O nás', '
  <div class="container gb-home-about__layout">
    <div class="gb-home-about__intro">
      <p class="gb-home-about__label">Poznejte nás</p>
      <h2 id="gb-home-about-title">O nás</h2>
      <p>Jsme dvojice fotografů a filmařů, které spojuje cit pro přirozené světlo, opravdové emoce a poctivou práci.</p>
      <a class="gb-button" href="/o-nas">Více info o nás <span aria-hidden="true">→</span></a>
    </div>
    <ul class="gb-home-about__cards">
      <li><a href="/svatebni-foto-video">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="3.5"/></svg>
        <h3>Svatební den – foto + video</h3><p>Vše důležité zachycené v jednom propojeném příběhu.</p>
      </a></li>
      <li><a href="/nase-prace#videogalerie">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/></svg>
        <h3>Svatební klipy</h3><p>Krátká filmová vyprávění, která vystihnou emoce celého dne.</p>
      </a></li>
      <li><a href="/rande-a-zasnuby">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="15" r="5.5"/><path d="m9 6 3-3 3 3-3 3z"/></svg>
        <h3>Zásnuby &amp; páry</h3><p>Přirozené focení ve dvou, plné blízkosti a opravdových okamžiků.</p>
      </a></li>
      <li><a href="/sluzby">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="2"/><circle cx="5" cy="5" r="3"/><circle cx="19" cy="5" r="3"/><circle cx="5" cy="19" r="3"/><circle cx="19" cy="19" r="3"/><path d="m7 7 3.5 3.5m3 3L17 17m0-10-3.5 3.5m-3 3L7 17"/></svg>
        <h3>Letecké záběry dronem</h3><p>Výjimečná perspektiva, která dodá vašemu příběhu atmosféru.</p>
      </a></li>
    </ul>
  </div>', 1, 86
FROM pages p
WHERE TRIM(BOTH '/' FROM p.url_path) = ''
  AND (@about_cards_site_id IS NULL OR p.site_id = @about_cards_site_id)
  AND EXISTS (
    SELECT 1 FROM media m WHERE m.site_id = p.site_id AND m.original_filename = 'weare5.jpg'
  )
ON DUPLICATE KEY UPDATE content_blocks.id = content_blocks.id;
