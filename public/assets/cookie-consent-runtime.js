(function(){
  var storageKey = 'cookie_consent_preferences';
  var failedSaveKey = 'cookie_consent_save_failed';
  var settingsMeta = document.querySelector('meta[name="cms-cookie-consent-settings"]');
  var settings = {};
  if (settingsMeta && settingsMeta.content) {
    try {
      settings = JSON.parse(settingsMeta.content) || {};
    } catch (e) {
      console.error('[cookie-consent] Neplatné nastavení webu.', e);
    }
  } else if (window.cmsCookieConsentSettings) {
    settings = window.cmsCookieConsentSettings;
  }
  var configured = typeof settings.cookieConsentEnabled === 'boolean';
  var consentEnabled = settings.cookieConsentEnabled === true;
  var analyticsCategoryEnabled = consentEnabled && settings.analyticsCategoryEnabled !== false;
  var marketingCategoryEnabled = consentEnabled && settings.marketingCategoryEnabled !== false;
  var enableGtmTrackingLogs = settings.enableGtmTrackingLogs === true;
  var trackingLoaderMode = settings.trackingLoaderMode || 'none';
  var version = '1.0';
  var storageFailed = false;
  try {
    // Keep a failed withdrawal visible even if stopping a tag requires a reload.
    storageFailed = !!(window.sessionStorage && window.sessionStorage.getItem(failedSaveKey));
  } catch (e) {
    storageFailed = true;
    console.error('[cookie-consent] Nedostupné úložiště relace.', e);
  }

  function normalizePreferences(data, timestamp){
    data = data || {};
    return {
      necessary:true,
      analytics:analyticsCategoryEnabled && data.analytics === true,
      marketing:marketingCategoryEnabled && data.marketing === true,
      // Older 1.0 records retain their original scope, never an implicit video grant.
      externalVideos:configured && data.externalVideos === true,
      timestamp:timestamp || new Date().toISOString(),
      version:version
    };
  }

  function defaultPreferences(){
    return normalizePreferences(null);
  }

  function getPreferences(){
    if (!configured || storageFailed) return null;
    try {
      var raw = window.localStorage.getItem(storageKey);
      if (!raw) return null;
      var parsed = JSON.parse(raw);
      if (!parsed || parsed.version !== version) return null;
      return normalizePreferences(parsed, parsed.timestamp);
    } catch(e) {
      storageFailed = true;
      console.error('[cookie-consent] Nelze přečíst uložené volby.', e);
      return null;
    }
  }

  function notify(preferences){
    window.cmsCookieConsentPreferences = preferences;
    var normalized = preferences || defaultPreferences();
    document.dispatchEvent(new CustomEvent('cms-cookie-consent:updated', {detail:normalized}));
    if (normalized.analytics) document.dispatchEvent(new CustomEvent('cms-cookie-consent:analytics'));
    if (normalized.marketing) document.dispatchEvent(new CustomEvent('cms-cookie-consent:marketing'));
  }

  function savePreferences(preferences){
    if (!configured) return null;
    var normalized = normalizePreferences(preferences);
    try {
      var serialized = JSON.stringify(normalized);
      window.localStorage.setItem(storageKey, serialized);
      if (window.localStorage.getItem(storageKey) !== serialized) {
        throw new Error('Uložená volba neodpovídá zadané volbě.');
      }
      if (storageFailed && window.sessionStorage) window.sessionStorage.removeItem(failedSaveKey);
      storageFailed = false;
    } catch (e) {
      storageFailed = true;
      console.error('[cookie-consent] Nelze uložit volby. Nepovinné služby vypínáme.', e);
      // A quota error can leave the old positive consent in place.
      try { window.localStorage.removeItem(storageKey); }
      catch (removeError) { console.error('[cookie-consent] Nelze odebrat starou volbu.', removeError); }
      try { window.sessionStorage.setItem(failedSaveKey, '1'); }
      catch (sessionError) { console.error('[cookie-consent] Nelze uložit informaci o chybě.', sessionError); }
      notify(null);
      return null;
    }
    notify(normalized);
    return normalized;
  }

  function canLoadAnalytics(){
    if (!analyticsCategoryEnabled) return false;
    var preferences = getPreferences();
    return !!(preferences && preferences.analytics === true);
  }

  function canLoadMarketing(){
    if (!marketingCategoryEnabled) return false;
    var preferences = getPreferences();
    return !!(preferences && preferences.marketing === true);
  }

  function canLoadExternalVideos(){
    var preferences = getPreferences();
    return !!(preferences && preferences.externalVideos);
  }

  function appendHtml(html, targetName, key){
    if (!html || window[key]) return;
    var target = targetName === 'head' ? document.head : document.body;
    if (!target) {
      document.addEventListener('DOMContentLoaded', function(){ appendHtml(html, targetName, key); }, {once:true});
      return;
    }
    window[key] = true;
    var template = document.createElement('template');
    template.innerHTML = html;
    Array.prototype.slice.call(template.content.childNodes).forEach(function(node){
      if (node.nodeName && node.nodeName.toLowerCase() === 'script') {
        var script = document.createElement('script');
        Array.prototype.slice.call(node.attributes || []).forEach(function(attr){ script.setAttribute(attr.name, attr.value); });
        script.text = node.textContent || '';
        target.appendChild(script);
        return;
      }
      target.appendChild(node.cloneNode(true));
    });
  }

  function loadGoogleAnalytics(){
    var id = (settings.googleAnalyticsId || '').trim();
    if (!id || window.__analyticsLoaded || !canLoadAnalytics()) return;
    window.__analyticsLoaded = true;
    window['ga-disable-' + id] = false;
    var script = document.createElement('script');
    script.async = true;
    script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
    document.head.appendChild(script);
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function(){ dataLayer.push(arguments); };
    gtag('js', new Date());
    gtag('config', id);
  }

  function loadClarity(){
    var id = (settings.clarityId || '').trim();
    if (!id || window.__clarityLoaded || !canLoadAnalytics()) return;
    window.__clarityLoaded = true;
    (function(c,l,a,r,i,t,y){
      c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
      t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+encodeURIComponent(i);
      y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
    })(window,document,'clarity','script',id);
  }

  function scheduleClarity(){
    var id = (settings.clarityId || '').trim();
    if (!id || window.__clarityLoaded || window.__clarityScheduled || !canLoadAnalytics()) return;
    window.__clarityScheduled = true;
    var activate = function(){
      window.removeEventListener('pointerdown', activate);
      window.removeEventListener('keydown', activate);
      window.__clarityScheduled = false;
      loadClarity();
    };
    window.addEventListener('pointerdown', activate, {once:true, passive:true});
    window.addEventListener('keydown', activate, {once:true});
  }

  function loadGoogleTagManager(){
    var id = (settings.googleTagManagerId || '').trim();
    if (trackingLoaderMode !== 'gtm') {
      if (id && window.cmsTrackingRuntime) window.cmsTrackingRuntime.suppressed.push('gtm');
      return;
    }
    if (!id || window.__gtmLoaded || !canLoadMarketing()) return;
    window.__gtmLoaded = true;
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({'gtm.start': new Date().getTime(), event: 'gtm.js'});
    var script = document.createElement('script');
    script.async = true;
    script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(id);
    document.head.appendChild(script);
  }

  function loadMetaPixel(){
    var id = (settings.metaPixelId || '').trim();
    if (!id || window.__metaPixelLoaded || !canLoadMarketing()) return;
    window.__metaPixelLoaded = true;
    !function(f,b,e,v,n,t,s){
      if(f.fbq)return;n=f.fbq=function(){n.callMethod?
      n.callMethod.apply(n,arguments):n.queue.push(arguments)};
      if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
      n.queue=[];t=b.createElement(e);t.async=!0;
      t.src=v;s=b.getElementsByTagName(e)[0];
      s.parentNode.insertBefore(t,s);
    }(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
    window.fbq('init', id);
    window.fbq('track', 'PageView');
  }

  function schedulePrimaryTracking(loader, loadedFlag){
    if (window[loadedFlag] || window.__primaryTrackingScheduled) return;
    window.__primaryTrackingScheduled = true;
    if (window.cmsTrackingRuntime) window.cmsTrackingRuntime.deferred = true;
    var timer = 0;
    var activate = function(){
      window.removeEventListener('pointerdown', activate);
      window.removeEventListener('keydown', activate);
      window.removeEventListener('scroll', activate);
      if (timer) window.clearTimeout(timer);
      window.__primaryTrackingScheduled = false;
      if (window.cmsTrackingRuntime) window.cmsTrackingRuntime.deferred = false;
      loader();
    };
    window.addEventListener('pointerdown', activate, {once:true, passive:true});
    window.addEventListener('keydown', activate, {once:true});
    window.addEventListener('scroll', activate, {once:true, passive:true});
    timer = window.setTimeout(activate, 8000);
  }

  function loadAnalyticsScripts(immediate){
    if (!canLoadAnalytics()) return;
    if (trackingLoaderMode === 'direct-ga') {
      if (immediate === true) loadGoogleAnalytics();
      else schedulePrimaryTracking(loadGoogleAnalytics, '__analyticsLoaded');
    }
    scheduleClarity();
    appendHtml(settings.analyticsHeadScripts || '', 'head', '__analyticsHeadScriptsLoaded');
    appendHtml(settings.analyticsBodyScripts || '', 'body', '__analyticsBodyScriptsLoaded');
  }

  function loadMarketingScripts(immediate){
    if (!canLoadMarketing()) return;
    if (trackingLoaderMode === 'gtm') {
      loadGoogleTagManager();
    }
    loadMetaPixel();
    appendHtml(settings.marketingHeadScripts || '', 'head', '__marketingHeadScriptsLoaded');
    appendHtml(settings.marketingBodyScripts || '', 'body', '__marketingBodyScriptsLoaded');
  }

  function reloadIfTrackingWasDisabled(preferences){
    if (!preferences) return;
    var id = (settings.googleAnalyticsId || '').trim();
    if (!preferences.analytics && id) window['ga-disable-' + id] = true;
    if (!preferences.analytics && window.__clarityLoaded && typeof window.clarity === 'function') {
      // Denying storage alone leaves Clarity running without cookies. Unload it too.
      try { window.clarity('consentv2', {analytics_Storage:'denied', ad_Storage:'denied'}); }
      catch (e) { console.error('[cookie-consent] Clarity nepřijala odvolání souhlasu.', e); }
    }
    if (
      (!preferences.analytics && (window.__clarityLoaded || window.__analyticsLoaded || window.__analyticsHeadScriptsLoaded || window.__analyticsBodyScriptsLoaded)) ||
      (!preferences.marketing && (window.__metaPixelLoaded || window.__gtmLoaded || window.__marketingHeadScriptsLoaded || window.__marketingBodyScriptsLoaded))
    ) {
      window.location.reload();
      return true;
    }
  }

  function logTrackingEvent(eventName, details){
    if (enableGtmTrackingLogs && window.console && window.console.log) {
      console.log('[GA4 Tracking] Event odeslan: ' + eventName, details || '');
    }
  }

  window.cmsTrackingRuntime = {
    mode: trackingLoaderMode,
    suppressed: []
  };

  window.cmsCookieConsent = {
    enabled: consentEnabled,
    configured: configured,
    analyticsCategoryEnabled: analyticsCategoryEnabled,
    marketingCategoryEnabled: marketingCategoryEnabled,
    hasStorageError: function(){ return storageFailed; },
    getPreferences: getPreferences,
    savePreferences: savePreferences,
    defaultPreferences: defaultPreferences,
    canLoadAnalytics: canLoadAnalytics,
    canLoadMarketing: canLoadMarketing,
    canLoadExternalVideos: canLoadExternalVideos,
    loadAnalyticsScripts: loadAnalyticsScripts,
    loadMarketingScripts: loadMarketingScripts,
    logTrackingEvent: logTrackingEvent
  };
  window.cmsCookieConsentPreferences = getPreferences();

  document.addEventListener('cms-cookie-consent:updated', function(event){
    if (reloadIfTrackingWasDisabled(event.detail)) return;
    loadAnalyticsScripts(true);
    loadMarketingScripts(true);
  });

  window.addEventListener('storage', function(event){
    if (event.key === storageKey || event.key === null) notify(getPreferences());
  });
  window.addEventListener('pageshow', function(event){
    if (event.persisted) notify(getPreferences());
  });

  loadAnalyticsScripts();
  loadMarketingScripts();
})();
