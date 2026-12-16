/* Turning phone notifications on/off. Any element with [data-push] becomes a switch:
     data-vapid     our public key
     data-push-url  where to save it (…/push → /status, /subscribe, /unsubscribe)
   Children with data-push-state="off|on|denied|ios|unsupported" are shown for that state. */
(function () {
  'use strict';

  const BASE = document.documentElement.dataset.base || '';
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;

  const keyBytes = (b64) => {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
  };
  const toB64 = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

  const registration = async () => {
    await navigator.serviceWorker.register(BASE + '/sw.js', { scope: BASE + '/' });
    return navigator.serviceWorker.ready;
  };

  const save = async (url, sub) => {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ subscription: sub.toJSON() }),
    });
    let data = {};
    try { data = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || data.ok === false) throw new Error(data.error || 'Could not save. Please try again.');
    return data;
  };

  document.querySelectorAll('[data-push]').forEach(async (box) => {
    const key = box.dataset.vapid;
    const url = box.dataset.pushUrl;
    const show = (state) => {
      box.dataset.state = state;
      box.querySelectorAll('[data-push-state]').forEach((el) => { el.hidden = !el.dataset.pushState.split(' ').includes(state); });
    };

    if (!supported || !key) { show(isIos && !standalone ? 'ios' : 'unsupported'); return; }
    if (Notification.permission === 'denied') { show('denied'); return; }
    show('off');

    // Already subscribed on this phone? Ask the server whether it's for this person.
    try {
      const reg = await navigator.serviceWorker.getRegistration(BASE + '/');
      const sub = reg && await reg.pushManager.getSubscription();
      if (sub && Notification.permission === 'granted') show((await save(url + '/status', sub)).on ? 'on' : 'off');
    } catch (e) { /* stay "off" */ }

    box.querySelectorAll('[data-push-on]').forEach((btn) => btn.addEventListener('click', async () => {
      btn.classList.add('is-loading');
      try {
        const perm = await Notification.requestPermission();
        if (perm !== 'granted') { show(perm === 'denied' ? 'denied' : 'off'); return; }
        const reg = await registration();
        let sub = await reg.pushManager.getSubscription();
        // Made with a different key (e.g. after a reinstall)? Start fresh.
        if (sub && sub.options && sub.options.applicationServerKey && toB64(sub.options.applicationServerKey) !== key) {
          await sub.unsubscribe();
          sub = null;
        }
        if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) });
        await save(url + '/subscribe', sub);
        show('on');
        if (window.toast) window.toast(box.dataset.onMessage || 'Notifications are on');
      } catch (e) {
        if (window.toast) window.toast(e.message || 'Could not turn on notifications', 'error');
      } finally {
        btn.classList.remove('is-loading');
      }
    }));

    box.querySelectorAll('[data-push-off]').forEach((btn) => btn.addEventListener('click', async () => {
      try {
        const reg = await navigator.serviceWorker.getRegistration(BASE + '/');
        const sub = reg && await reg.pushManager.getSubscription();
        if (sub) await save(url + '/unsubscribe', sub);
        show('off');
        if (window.toast) window.toast('Turned off for this phone');
      } catch (e) {
        if (window.toast) window.toast(e.message, 'error');
      }
    }));
  });
})();
