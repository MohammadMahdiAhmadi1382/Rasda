(function () {
  var s = document.currentScript;
  if (!s || window.rasda) return;
  var site = s.getAttribute('data-site-id'), url = new URL('/api/rasda/v1/collect', s.src).href;
  var last = null, mem = {}, allowed = !s.hasAttribute('data-require-consent');
  function rid() {
    return Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(16)), function (b) { return (b + 256).toString(16).slice(1); }).join('');
  }
  function get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return mem[k]; } }
  function set(k, v) { mem[k] = v; try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function session() {
    var k = 'rasda_s_' + site, v = get(k), t = Date.now();
    if (!v || t - v.t > 1800000) v = { id: rid() };
    v.t = t; set(k, v); return v.id;
  }
  function visitor() {
    var k = 'rasda_v_' + site, v = get(k);
    if (!v) { v = rid(); set(k, v); }
    return v;
  }
  function send(name) {
    if (!allowed) return;
    var q = new URLSearchParams(location.search), ref = null;
    try { ref = document.referrer ? new URL(document.referrer).hostname : null; } catch (e) {}
    var body = { site_id: site, visitor_id: visitor(), session_id: session(), event_id: rid(), name: name,
      path: location.pathname.slice(0, 500), referrer: ref,
      utm: { source: q.get('utm_source'), medium: q.get('utm_medium'), campaign: q.get('utm_campaign') },
      ad_click: q.has('gclid') };
    fetch(url, { method: 'POST', mode: 'no-cors', keepalive: true, headers: { 'Content-Type': 'text/plain' }, body: JSON.stringify(body) }).catch(function () {});
  }
  function view() { if (allowed && location.pathname !== last) { last = location.pathname; send('page_view'); } }
  ['pushState', 'replaceState'].forEach(function (m) {
    var original = history[m];
    history[m] = function () { var r = original.apply(this, arguments); setTimeout(view, 0); return r; };
  });
  addEventListener('popstate', view);
  document.addEventListener('click', function (e) {
    var el = e.target.closest && e.target.closest('[data-rasda-event],a[href^="tel:"],a[href^="mailto:"]');
    if (el) send(el.getAttribute('data-rasda-event') || 'contact_click');
  }, true);
  window.rasda = { track: send, sessionId: session, consent: function () { allowed = true; view(); } };
  view();
})();
