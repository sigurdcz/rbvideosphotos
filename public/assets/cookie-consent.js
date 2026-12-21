(function(){
  function initConsent(){
    var manager=window.cmsCookieConsent;
    var host=document.querySelector('[data-cookie-consent-host]');
    var box=document.querySelector('[data-cookie-consent-modal]');
    var backdrop=document.querySelector('[data-cookie-consent-backdrop]');
    if(!host||!box||!backdrop)return;
    var error=box.querySelector('[data-cookie-error]');
    if(!manager||!manager.configured){
      host.hidden=box.hidden=false;
      box.querySelector('.cookie-consent__actions').hidden=true;
      error.textContent='Nastavení cookies se nepodařilo načíst. Nepovinné služby jsou vypnuté. Zkuste obnovit stránku.';
      error.hidden=false;
      return;
    }

    if(host.parentNode!==document.body){
      document.body.appendChild(host);
    }

    var acceptAll=box.querySelector('[data-cookie-accept-all]');
    var rejectAll=box.querySelector('[data-cookie-reject-all]');
    var settingsBtn=box.querySelector('[data-cookie-settings]');
    var saveBtn=box.querySelector('[data-cookie-save]');
    var purposes=[];
    if(manager.analyticsCategoryEnabled) purposes.push('měření návštěvnosti');
    if(manager.marketingCategoryEnabled) purposes.push('reklamu');
    purposes.push('načítání videí z YouTube a Vimeo');
    var lastPurpose=purposes.pop();
    box.querySelector('.cookie-consent__text').textContent='Vyberte, zda povolíte '+
      (purposes.length ? purposes.join(', ')+' a ' : '')+lastPurpose+'. Volbu můžete změnit v patičce.';

    function pref(){return manager.getPreferences();}
    function save(data){
      if(manager.savePreferences(data)) hide();
      else show('settings');
    }
    function countRejectAll(){
      fetch('/api/cookie-reject-all', {
        method:'POST', mode:'same-origin', credentials:'omit', referrerPolicy:'no-referrer', keepalive:true
      }).then(function(response){
        if(!response.ok) console.error('[cookie-consent] Kliknutí na odmítnutí se nepodařilo započítat.', response.status);
      }).catch(function(){
        console.error('[cookie-consent] Požadavek na započítání odmítnutí se nepodařilo odeslat.');
      });
    }
    function syncSettingsButton(){
      if(!settingsBtn) return;
      var expanded=box.dataset.mode==='settings';
      settingsBtn.textContent=expanded?'Zavřít nastavení':'Nastavení';
      settingsBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }
    function sync(){
      var p=pref()||manager.defaultPreferences();
      box.querySelectorAll('[data-cookie-category]').forEach(function(input){
        input.checked=p[input.dataset.cookieCategory]===true;
      });
      error.hidden=!manager.hasStorageError();
    }
    function syncCategoryVisibility(){
      var analyticsRow=box.querySelector('[data-cookie-option="analytics"]');
      var marketingRow=box.querySelector('[data-cookie-option="marketing"]');
      if(analyticsRow) analyticsRow.hidden=!manager.analyticsCategoryEnabled;
      if(marketingRow) marketingRow.hidden=!manager.marketingCategoryEnabled;
    }
    function show(mode){
      sync();
      syncCategoryVisibility();
      var selectedMode=mode==='settings'?'settings':'summary';
      host.hidden=false;
      box.dataset.mode=selectedMode;
      box.hidden=false;
      backdrop.hidden=selectedMode!=='settings';
      host.style.display='block';
      box.style.display='block';
      backdrop.style.display=selectedMode==='settings'?'block':'none';
      box.style.visibility='visible';
      backdrop.style.visibility=selectedMode==='settings'?'visible':'hidden';
      box.style.opacity='1';
      backdrop.style.opacity=selectedMode==='settings'?'1':'0';
      box.setAttribute('role',selectedMode==='settings'?'dialog':'region');
      // aria-modal is only valid on a dialog. Leaving aria-modal="false" on the region
      // banner failed aria-allowed-attr, which cost both Accessibility and Agentic Browsing.
      if(selectedMode==='settings'){box.setAttribute('aria-modal','true');}
      else{box.removeAttribute('aria-modal');}
      syncSettingsButton();
    }
    function hide(){
      host.hidden=true;
      box.hidden=true;
      backdrop.hidden=true;
      host.style.display='none';
      box.style.display='none';
      backdrop.style.display='none';
      box.dataset.mode='summary';
      syncSettingsButton();
    }
    function openSettings(){ show('settings'); }
    function closeSettings(){
      if(!manager.enabled||pref()) hide();
      else show('summary');
    }
    function toggleSettings(){
      if(box.dataset.mode==='settings'){
        closeSettings();
        return;
      }
      openSettings();
    }
    function bindOpeners(scope){
      (scope||document).querySelectorAll('[data-cookie-open-settings]').forEach(function(el){
        if(el.dataset.cookieBound==='1') return;
        el.dataset.cookieBound='1';
        el.addEventListener('click',function(e){
          e.preventDefault();
          openSettings();
        });
      });
    }
    function addFooterLink(){
      if(document.querySelector('.cookie-consent-link[data-cookie-open-settings]'))return;
      var footer=document.querySelector('.site-footer-bottom')||document.querySelector('.site-footer-rich')||document.querySelector('footer');
      if(!footer)return;
      var button=document.createElement('button');
      button.type='button';
      button.className='cookie-consent-link';
      button.dataset.cookieOpenSettings='1';
      button.textContent='Nastavení cookies';
      if (footer.classList && footer.classList.contains('site-footer-bottom')) {
        footer.appendChild(document.createTextNode(' · '));
      }
      footer.appendChild(button);
      bindOpeners(footer);
    }

    addFooterLink();
    bindOpeners(document);

    if(backdrop.dataset.cookieBound!=='1'){
      backdrop.dataset.cookieBound='1';
      backdrop.addEventListener('click',closeSettings);
    }
    if(acceptAll&&acceptAll.dataset.cookieBound!=='1'){
      acceptAll.dataset.cookieBound='1';
      acceptAll.addEventListener('click',function(){
        save({analytics:true,marketing:true,externalVideos:true});
      });
    }
    if(rejectAll&&rejectAll.dataset.cookieBound!=='1'){
      rejectAll.dataset.cookieBound='1';
      rejectAll.addEventListener('click',function(event){
        if(event.isTrusted && window.fetch) countRejectAll();
        save(manager.defaultPreferences());
      });
    }
    if(settingsBtn&&settingsBtn.dataset.cookieBound!=='1'){
      settingsBtn.dataset.cookieBound='1';
      settingsBtn.addEventListener('click',toggleSettings);
    }
    if(saveBtn&&saveBtn.dataset.cookieBound!=='1'){
      saveBtn.dataset.cookieBound='1';
      saveBtn.addEventListener('click',function(){
        var data=manager.defaultPreferences();
        box.querySelectorAll('[data-cookie-category]').forEach(function(input){
          data[input.dataset.cookieCategory]=input.checked===true;
        });
        save(data);
      });
    }

    if(document.documentElement.dataset.cookieEscBound!=='1'){
      document.documentElement.dataset.cookieEscBound='1';
      document.addEventListener('keydown',function(e){
        if(e.key==='Escape'&&!box.hidden){
          if(box.dataset.mode==='settings') closeSettings();
        }
      });
    }

    document.addEventListener('cms-cookie-consent:updated',function(){
      if(manager.hasStorageError()) show('settings');
      else if(box.dataset.mode==='settings'&&!box.hidden) sync();
      else if(manager.enabled&&!pref()) show('summary');
      else hide();
    });

    if(manager.hasStorageError()||(manager.enabled&&!pref())){
      show('summary');
    } else {
      hide();
    }
  }

  if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded', initConsent, {once:true});
  } else {
    initConsent();
  }
})();
