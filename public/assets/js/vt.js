/* Loaded in the page's head, before anything is drawn: when you move between pages, the face and name you
   tapped travel to where they sit on the next page, and pages slide in the direction you moved in the menu.
   Browsers without this feature simply open the page. */
(function () {
  'use strict';
  if (!('onpagereveal' in window)) return;
  var idOf = function (url) { var m = String(url || '').match(/\/members\/(\d+)(?:[/?#]|$)/); return m ? m[1] : null; };
  var ORDER = ['dashboard', 'members', 'requests', 'enquiries', 'payments', 'expenses', 'closing', 'shop', 'reports', 'backup', 'reminders', 'posters', 'more'];
  var place = function (url) { var p = String(url || '').replace(/^https?:\/\/[^/]+/, '').split(/[?#]/)[0].split('/').filter(Boolean); for (var i = 0; i < p.length; i++) { var n = ORDER.indexOf(p[i]); if (n >= 0) return n + p.length / 10; } return null; };
  // the avatar and name that belong to member `id` on this page
  var mark = function (id, on) {
    if (!id) return;
    var face = null, who = null;
    var profile = document.querySelector('.profile');
    if (profile && idOf(location.href) === id) { face = profile.querySelector('.avatar'); who = profile.querySelector('h1'); }
    else {
      var links = document.querySelectorAll('a[href$="/members/' + id + '"]');
      for (var i = 0; i < links.length && !face; i++) {
        var r = links[i].getBoundingClientRect();
        if (r.bottom < 0 || r.top > innerHeight || !r.width) continue;
        var row = links[i].closest('.cell-member, .todo-row, .list-item, .list-row') || links[i];
        face = row.querySelector('.avatar'); who = row.querySelector('.name, .list-title');
      }
    }
    if (face) face.style.viewTransitionName = on ? 'face' : '';
    if (who) { who.style.viewTransitionName = on ? 'who' : ''; if (on) who.style.width = 'fit-content'; }
  };
  var go = function (e, here, other, incoming) {
    if (!e.viewTransition) return;
    var id = idOf(incoming ? location.href : other) || idOf(incoming ? other : location.href);
    mark(id, true);
    e.viewTransition.finished.then(function () { mark(id, false); }, function () { mark(id, false); });
  };
  addEventListener('pageswap', function (e) { try { go(e, location.href, e.activation && e.activation.entry.url, false); } catch (x) { /* plain page change */ } });
  addEventListener('pagereveal', function (e) {
    try {
      var from = window.navigation && navigation.activation && navigation.activation.from && navigation.activation.from.url;
      go(e, location.href, from, true);
      var a = place(from), b = place(location.href);
      if (e.viewTransition && e.viewTransition.types && a !== null && b !== null && Math.abs(a - b) > 0.01) e.viewTransition.types.add(b > a ? 'fwd' : 'back');
    } catch (x) { /* plain page change */ }
  });
})();
