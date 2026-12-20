// Requires Playwright supplied by the development environment; no app dependency.
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium, webkit } = require('playwright');
const root = path.join(__dirname, '..');
const image = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400"><rect width="600" height="400" fill="#b77a20"/></svg>');
const second = image.replace('b77a20', '201d1b');
const photos = JSON.stringify([{ src: image, thumb: image, alt: 'First photo' }, { src: second, thumb: second, alt: 'Second photo' }]);
const fixture = `<html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="cms-cookie-consent-settings" content='{"cookieConsentEnabled":false}'></head>
<body class="theme-golden-bash theme-golden-bash-diagonal" data-cms-page-key="nase-prace"><main class="gb-main"><section class="gb-work-listing">
<a class="pt-card" id="gallery" href="/first-detail"><div class="pt-card__media"><img src="${image}" alt="First cover"></div><h3 class="pt-title">Touch gallery</h3><script type="application/json" class="pt-photos-data">${photos}</script></a>
<a class="pt-card" id="legacy" href="/legacy-detail"><div class="pt-card__media"><img src="${image}" alt="Legacy cover"></div><h3 class="pt-title">Legacy single cover</h3></a>
<a class="pt-card" id="invalid" href="/invalid-detail"><div class="pt-card__media"><img src="${image}" alt="Invalid data cover"></div><h3 class="pt-title">Invalid data</h3><script type="application/json" class="pt-photos-data">{bad</script></a>
<a class="pt-card" id="video" href="/video-detail" data-video-embed="https://www.youtube.com/embed/aaaaaaaaaaa"><div class="pt-card__media"><img src="/poster.svg" alt=""></div><h3 class="pt-title">Video fixture</h3></a>
</section></main></body></html>`;
const premium = `<html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="cms-cookie-consent-settings" content='{"cookieConsentEnabled":true}'></head>
<body><main><section class="pf-detail-hero"></section>
<div class="premium-video"><div class="cms-video-preview" data-cms-video="https://player.vimeo.com/video/123?h=test"
data-cms-video-title="Video fixture" data-cms-video-poster="/poster.svg"><img src="/poster.svg" alt="">
<button class="cms-video-preview__play">Play</button></div></div>
<div class="premium-article-body"><img src="${image}" alt="Photo"></div></main></body></html>`;

async function loadRuntime(page) {
  await page.addStyleTag({ path: path.join(root, 'public/assets/frontend-runtime.css') });
  await page.addScriptTag({ path: path.join(root, 'public/assets/cookie-consent-runtime.js') });
  await page.addScriptTag({ path: path.join(root, 'public/assets/frontend-runtime.js') });
}

(async () => {
  for (const [name, engine, options] of [
    ['chromium', chromium, { channel: 'chrome' }],
    ['webkit', webkit, process.env.TEST_WEBKIT_EXECUTABLE ? { executablePath: process.env.TEST_WEBKIT_EXECUTABLE } : {}],
  ]) {
    const browser = await engine.launch({ headless: true, ...options });
    try {
      const context = await browser.newContext({ viewport: { width: 393, height: 852 }, isMobile: true, hasTouch: true, deviceScaleFactor: 1 });
      // Serve every request in memory, including the mock provider player.
      const external = [];
      await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.host !== 'gallery.test') {
          external.push(url.hostname);
          return route.fulfill({ contentType: 'text/html', body: '<body></body>' });
        }
        if (url.pathname === '/poster.svg') {
          return route.fulfill({ contentType: 'image/svg+xml', body: decodeURIComponent(image.split(',')[1]) });
        }
        if (url.pathname === '/premium') return route.fulfill({ contentType: 'text/html', body: premium });
        if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: fixture });
        return route.fulfill({ status: 404, body: '' });
      });
      const page = await context.newPage();
      page.setDefaultTimeout(5000);
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.goto('https://gallery.test/');
      await page.addStyleTag({ path: path.join(root, 'Templates/golden-bash-diagonal/assets/theme.css') });
      await page.addScriptTag({ path: path.join(root, 'Templates/golden-bash-diagonal/assets/theme.js') });
      await loadRuntime(page);
      await page.locator('#gallery').tap();
      await page.locator('.gb-work-lightbox.is-open').waitFor({ state: 'visible' });
      const bounds = await page.locator('.gb-work-lightbox__dialog').boundingBox();
      assert.deepEqual(bounds, { x: 0, y: 0, width: 393, height: 852 }, 'Photo viewer must fill the viewport without a framed margin.');
      assert.equal(await page.locator('.gb-work-lightbox__dialog').evaluate(e => getComputedStyle(e).borderRadius), '0px');
      assert.equal(await page.locator('.gb-work-lightbox__thumb').count(), 2);
      assert.equal(await page.locator('.gb-work-lightbox__caption a').getAttribute('href'), '/first-detail');
      await page.locator('.gb-work-lightbox__arrow--next').tap();
      assert.equal(await page.locator('.gb-work-lightbox__image-button img').getAttribute('alt'), 'Second photo');
      await page.locator('.gb-work-lightbox__close').tap();
      await page.locator('.gb-work-lightbox').waitFor({ state: 'hidden' });
      await page.locator('#legacy').tap();
      await page.locator('.gb-work-lightbox.is-open').waitFor({ state: 'visible' });
      assert.equal(await page.locator('.gb-work-lightbox__thumb').count(), 1, 'Old listing must recognize its .pt-card__media cover.');
      // A fast reopen before the close animation finishes must cancel its stale timer.
      await page.locator('.gb-work-lightbox__close').dispatchEvent('click');
      await page.locator('#gallery').dispatchEvent('click');
      await page.waitForTimeout(350);
      assert(await page.locator('.gb-work-lightbox').isVisible());
      await page.locator('.gb-work-lightbox__close').tap();
      await page.locator('.gb-work-lightbox').waitFor({ state: 'hidden' });
      await page.locator('#invalid').tap();
      assert.equal(await page.locator('#invalid').getAttribute('data-gallery-error'), 'invalid-data');
      assert(!(await page.locator('.gb-work-lightbox').isVisible()), 'Invalid primary data must not silently use its cover.');
      await page.locator('#video').tap();
      await page.locator('.gb-work-lightbox.is-video.is-open').waitFor({ state: 'visible' });
      assert.deepEqual(await page.locator('.gb-work-lightbox__dialog').boundingBox(), bounds, 'Video viewer must use the same edge-to-edge dialog.');
      const player = page.locator('.gb-work-lightbox__video iframe');
      const play = page.locator('.gb-work-lightbox__video .cms-video-preview__play');
      assert.equal(await player.count(), 0);
      assert.equal(await page.locator('.gb-work-lightbox__video img').evaluate(img => img.src), 'https://gallery.test/poster.svg');
      await play.tap();
      await page.locator('dialog.cms-video-dialog[open]').waitFor();
      await page.keyboard.press('Escape');
      await page.locator('dialog.cms-video-dialog').waitFor({ state: 'detached' });
      assert(await page.locator('.gb-work-lightbox.is-open').isVisible(), 'Escape must close only the nested consent dialog.');
      await play.tap();
      assert.deepEqual(external, [], 'Opening a gallery or asking for consent must not contact a player.');
      await Promise.all([
        page.waitForResponse('https://www.youtube-nocookie.com/embed/**'),
        page.locator('[data-cms-video-once]').tap(),
      ]);
      assert.deepEqual(external, ['www.youtube-nocookie.com']);
      assert.equal(await page.evaluate(() => window.cmsCookieConsent.canLoadExternalVideos()), false);
      const frame = await player.boundingBox();
      assert.equal(frame.width, 393);
      assert(frame.height > 600, 'The mock player must use available height.');
      await page.locator('.gb-work-lightbox__close').tap();
      assert.equal(await player.count(), 0, 'Closing must remove the player before the animation finishes.');
      await page.locator('.gb-work-lightbox').waitFor({ state: 'hidden' });
      await page.locator('#video').tap();
      await play.waitFor();
      assert.equal(await player.count(), 0, 'A one-time permission must not survive reopening.');
      await page.locator('.gb-work-lightbox__close').tap();
      await page.locator('.gb-work-lightbox').waitFor({ state: 'hidden' });
      await page.setViewportSize({width:1280,height:800});
      await page.locator('#gallery').tap();
      await page.locator('.gb-work-lightbox.is-open').waitFor({state:'visible'});
      assert.deepEqual(await page.locator('.gb-work-lightbox__dialog').boundingBox(), {x:0,y:0,width:1280,height:800});
      assert((await page.locator('.gb-work-lightbox__close i').boundingBox()).width > 0, 'Desktop close icon must remain visible.');

      await page.goto('https://gallery.test/');
      await page.addStyleTag({ path: path.join(root, 'Templates/golden-bash/assets/theme.css') });
      await page.addScriptTag({ path: path.join(root, 'Templates/golden-bash/assets/theme.js') });
      await page.locator('#video').tap();
      assert.match(await page.locator('.gb-work-lightbox__video').innerText(), /nepodařilo načíst/);
      assert.equal(await player.count(), 0, 'Missing runtime must not create an unguarded player.');
      await page.locator('.gb-work-lightbox__close').tap();
      await page.locator('.gb-work-lightbox').waitFor({ state: 'hidden' });
      await loadRuntime(page);
      await page.locator('#video').tap();
      await play.waitFor();
      assert.equal(await player.count(), 0);

      await page.goto('https://gallery.test/premium');
      await page.addStyleTag({ path: path.join(root, 'Templates/premium-photo/assets/cms.css') });
      await loadRuntime(page);
      await page.addScriptTag({ path: path.join(root, 'Templates/premium-photo/assets/theme.js') });
      const slides = page.locator('.detail-media-gallery__slide');
      assert.equal(await slides.count(), 2);
      assert.equal(await slides.locator('iframe').count(), 0);
      assert.deepEqual(external, ['www.youtube-nocookie.com']);
      const allowVideos = externalVideos => page.evaluate(enabled => window.cmsCookieConsent.savePreferences({ externalVideos: enabled }), externalVideos);
      await Promise.all([page.waitForResponse('https://player.vimeo.com/video/**'), allowVideos(true)]);
      assert.deepEqual(external, ['www.youtube-nocookie.com', 'player.vimeo.com']);
      const src = new URL(await slides.locator('iframe').getAttribute('src'));
      assert.equal(src.searchParams.get('h'), 'test');
      assert.equal(src.searchParams.get('dnt'), '1');
      await page.locator('.detail-media-gallery__arrow--next').click();
      assert.equal(await slides.locator('iframe').count(), 0, 'Leaving a video slide must stop the player.');
      await page.locator('.detail-media-gallery__arrow--previous').click();
      await slides.locator('iframe').waitFor({ state: 'attached' });
      await allowVideos(false);
      assert.equal(await slides.locator('iframe').count(), 0, 'Withdrawal must detach the active player.');
      assert(await slides.locator('.cms-video-preview__play').isVisible());
      assert.deepEqual(errors, []);
      console.log(`PASS ${name} photo and video galleries, one-time permission, withdrawal and player cleanup.`);
      await context.close();
    } finally { await browser.close(); }
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
