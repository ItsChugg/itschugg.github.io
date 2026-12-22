// Picks the sky (dawn, sunset or night) before anything is drawn. Loaded in <head>, not deferred.
// A refresh or a new visit rolls a new one, never the same twice in a row.
// Following a link within the site, or going back, keeps the current sky.
(function () {
  var skies = { dawn: '#4a70b6', sunset: '#2e2a68', night: '#050a1e' }, last, current;
  try { last = localStorage.getItem('sky'); current = sessionStorage.getItem('sky'); } catch (e) {}
  var nav = (performance.getEntriesByType('navigation')[0] || {}).type;
  var inside = document.referrer.indexOf(location.origin + '/') === 0;
  var keep = skies.hasOwnProperty(current) && (nav === 'back_forward' || (nav === 'navigate' && inside));
  var pick = Object.keys(skies).filter(function (s) { return s !== last; });
  var sky = keep ? current : pick[Math.floor(Math.random() * pick.length)];
  try { localStorage.setItem('sky', sky); sessionStorage.setItem('sky', sky); } catch (e) {}
  document.documentElement.dataset.sky = sky;
  var theme = document.querySelector('meta[name=theme-color]');
  if (theme) theme.content = skies[sky];
  ['sky-', 'glass-'].forEach(function (name) {
    var l = document.createElement('link');
    l.rel = 'preload'; l.as = 'image'; l.href = '/assets/home/' + name + sky + '.webp';
    document.head.appendChild(l);
  });
})();
