/* ANTA : améliorations progressives. Sans JavaScript, les formulaires classiques restent utilisables. */
const askFirst = (() => {
  'use strict';
  const $ = (s, root = document) => root.querySelector(s);
  const csrfHeader = { 'X-Requested-With': 'fetch', Accept: 'application/json' };
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  // Une transition interrompue (onglet en arrière-plan, navigation rapide) n'est pas une erreur.
  for (const ev of ['pageswap', 'pagereveal']) addEventListener(ev, (e) => { e.viewTransition?.ready.catch(() => {}); e.viewTransition?.finished.catch(() => {}); });

  // ── Messages ─────────────────────────────────────────────────────────
  const toast = (text, type = 'ok') => {
    if (!text) return;
    const p = document.createElement('p');
    p.className = `toast is-${type}`;
    const span = document.createElement('span');
    span.textContent = text;
    p.append(span);
    $('#toasts').replaceChildren(p);
    fade(p);
  };
  const fade = (p) => setTimeout(() => p.classList.add('gone'), p.classList.contains('is-error') ? 12000 : 7000);
  document.querySelectorAll('.toast').forEach(fade);

  // ── Dialogues : les navigateurs récents gèrent command/commandfor seuls ──
  const nativeCommands = 'command' in HTMLButtonElement.prototype;
  const open = (d) => { if (d && !d.open) d.showModal(); };
  document.addEventListener('click', (e) => {
    const b = e.target.closest('button[commandfor]');
    if (b && !nativeCommands) {
      const d = document.getElementById(b.getAttribute('commandfor'));
      if (b.getAttribute('command') === 'close') d.close(); else open(d);
    }
    if (e.target.matches('dialog.sheet, dialog.finder')) {
      // Clic à l'extérieur : ferme seulement si rien n'a été saisi.
      const r = e.target.getBoundingClientRect();
      const outside = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      if (outside && !e.target.querySelector('form[data-dirty]') && e.target.id !== 'idle') e.target.close();
    }
  });
  const openFromHash = () => {
    const d = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
    if (d instanceof HTMLDialogElement) { open(d); history.replaceState(null, '', location.pathname + location.search); }
  };

  // Une seule question à la fois, au centre. Rouge seulement si l'action efface ou retire quelque chose.
  const ask = (text, danger = false) => new Promise((resolve) => {
    const d = $('#confirm');
    if (!d) { resolve(confirm(text)); return; }
    $('#confirm-text').textContent = text;
    $('#confirm [value=ok]').className = `btn ${danger ? 'danger' : 'primary'}`;
    d.returnValue = '';
    d.addEventListener('close', () => { resolve(d.returnValue === 'ok'); d.returnValue = ''; }, { once: true });
    d.showModal();
  });

  // ── Formulaires AJAX : envoi sans recharger, puis mise à jour de la page ──
  const refresh = async (url) => {
    const res = await fetch(url, { headers: { Accept: 'text/html' } });
    const next = new DOMParser().parseFromString(await res.text(), 'text/html');
    if (!res.ok || !next.querySelector('body.app')) { location.href = url; return; }
    const samePage = new URL(res.url).pathname === location.pathname;
    const y = scrollY;
    const swap = () => {
      for (const s of ['#main', '.side nav', '.bar', '.top > .icon-btn']) {
        const a = $(s), b = next.querySelector(s);
        if (a && b) a.replaceWith(document.adoptNode(b));
      }
      document.title = next.title;
      const target = new URL(res.url);
      if (!samePage) history.pushState(null, '', target.pathname + target.search);
      else history.replaceState(null, '', target.pathname + target.search);
      scrollTo(0, samePage ? y : 0);
      setup();
    };
    if (document.startViewTransition && !calm.matches) await document.startViewTransition(swap).updateCallbackDone; else swap();
    if (!samePage) $('#main').focus({ preventScroll: true });
  };

  const showError = (form, text) => {
    let box = $('.form-error', form);
    if (!box) {
      if (form.classList.contains('inline')) { toast(text, 'error'); return; }
      box = document.createElement('p');
      box.className = 'form-error';
      box.setAttribute('role', 'alert');
      form.prepend(box);
    }
    box.hidden = false;
    box.textContent = text;
    box.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' });
  };

  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!form.matches('form[data-ajax], form[data-door]')) return;
    e.preventDefault();
    if (form.dataset.busy) return;
    form.dataset.busy = '1';
    const button = e.submitter || $('button:not([type=button])', form);
    try {
      // Une seule question, même si plusieurs réglages sensibles ont changé.
      const changed = [...form.querySelectorAll('[data-ask]')].filter((i) => (i.type === 'radio' ? i.checked && !i.defaultChecked : i.checked !== i.defaultChecked));
      const question = form.dataset.confirm || (changed.length ? [...changed.map((i) => i.dataset.ask), document.documentElement.lang === 'en' ? 'Continue?' : 'Continuer ?'].join(' ') : '');
      if (question && !(await ask(question, /supprimer|annuler|archiver|retirer|cloture/.test(form.action) || !!form.querySelector('.danger') || changed.some((i) => i.name === 'reset_2fa' || (i.name === 'is_active' && !i.checked))))) return;
      button?.setAttribute('aria-busy', 'true');
      // FormData n'inclut pas le bouton cliqué (name/value) : on l'ajoute.
      const body = new FormData(form);
      if (button?.name && !body.has(button.name)) body.append(button.name, button.value);
      const res = await fetch(form.action, { method: 'POST', body, headers: csrfHeader });
      const data = await res.json();
      if (data.error) { showError(form, data.error); return; }
      // Connexion, déconnexion et changement de langue : vraie navigation, avec la transition de la plaque.
      if (form.matches('[data-door], [data-ajax=full]') || data.full) {
        if (data.message) sessionStorage.setItem('toast', JSON.stringify([data.message, data.type]));
        location.href = data.redirect;
        return;
      }
      form.closest('dialog')?.close();
      await refresh(data.redirect);
      toast(data.message, data.type);
    } catch {
      showError(form, document.documentElement.lang === 'en' ? 'The connection was lost. Check your network and try again.' : 'La connexion a été coupée. Vérifiez votre réseau puis réessayez.');
    } finally {
      delete form.dataset.busy;
      button?.removeAttribute('aria-busy');
    }
  });
  // ── Clés d'accès (WebAuthn) : empreinte, visage ou code de l'appareil ─────────
  const bin = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const b64 = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const passkeyText = () => document.documentElement.lang === 'en'
    ? 'The passkey was cancelled or not recognised. Try again, or choose another method.'
    : 'La clé d’accès a été annulée ou n’a pas été reconnue. Réessayez, ou choisissez une autre méthode.';
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!form.matches('form[data-passkey]')) return;
    e.preventDefault();
    if (form.dataset.busy || !window.PublicKeyCredential) return;
    form.dataset.busy = '1';
    const button = e.submitter || $('button:not([type=button])', form);
    button?.setAttribute('aria-busy', 'true');
    try {
      const res = await fetch(form.dataset.options, { method: 'POST', body: new FormData(form), headers: csrfHeader });
      const data = await res.json();
      if (data.error) { showError(form, data.error); return; }
      const o = data.publicKey;
      o.challenge = bin(o.challenge);
      const body = new FormData();
      body.append('_csrf', $('input[name=_csrf]', form).value);
      let cred;
      try {
        if (form.dataset.passkey === 'create') {
          o.user.id = bin(o.user.id);
          o.excludeCredentials = (o.excludeCredentials || []).map((c) => ({ ...c, id: bin(c.id) }));
          cred = await navigator.credentials.create({ publicKey: o });
          body.append('attestation', b64(cred.response.attestationObject));
        } else {
          o.allowCredentials = (o.allowCredentials || []).map((c) => ({ ...c, id: bin(c.id) }));
          cred = await navigator.credentials.get({ publicKey: o });
          body.append('id', b64(cred.rawId));
          body.append('authData', b64(cred.response.authenticatorData));
          body.append('signature', b64(cred.response.signature));
        }
      } catch { showError(form, passkeyText()); return; }
      body.append('clientData', b64(cred.response.clientDataJSON));
      const done = await (await fetch(form.action, { method: 'POST', body, headers: csrfHeader })).json();
      if (done.error) { showError(form, done.error); return; }
      if (done.message) sessionStorage.setItem('toast', JSON.stringify([done.message, done.type]));
      location.href = done.redirect;
    } catch {
      showError(form, passkeyText());
    } finally {
      delete form.dataset.busy;
      button?.removeAttribute('aria-busy');
    }
  });
  if (!window.PublicKeyCredential) {
    document.querySelectorAll('form[data-passkey] button').forEach((b) => { b.disabled = true; });
    document.querySelectorAll('[data-passkey-unsupported]').forEach((p) => { p.hidden = false; });
  }

  document.addEventListener('input', (e) => {
    const form = e.target.closest('form');
    if (!form) return;
    form.dataset.dirty = '1';
    const box = $('.form-error', form);
    if (box) box.hidden = true;
  });
  addEventListener('popstate', () => location.reload());

  // ── Recherche ────────────────────────────────────────────────────────
  const finder = $('#finder');
  if (finder) {
    const field = $('input', finder), list = $('#finder-results');
    let timer, controller;
    field.addEventListener('input', () => {
      clearTimeout(timer);
      controller?.abort();
      const q = field.value.trim();
      if (q.length < 2) { list.replaceChildren(); return; }
      timer = setTimeout(async () => {
        controller = new AbortController();
        try {
          const { items } = await (await fetch('/recherche?q=' + encodeURIComponent(q), { headers: csrfHeader, signal: controller.signal })).json();
          if (!items.length) { const p = document.createElement('p'); p.textContent = list.dataset.empty; list.replaceChildren(p); return; }
          list.replaceChildren(...items.map((i) => {
            const a = document.createElement('a');
            a.href = i.url;
            a.innerHTML = i.icon; // icône fournie par le serveur, jamais par un utilisateur
            const s = document.createElement('span'), b = document.createElement('strong'), m = document.createElement('small');
            b.textContent = i.title; m.textContent = i.text;
            s.append(b, m); a.append(s);
            return a;
          }));
        } catch (err) { if (err.name !== 'AbortError') list.replaceChildren(); }
      }, 180);
    });
    finder.addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      const links = [field, ...list.querySelectorAll('a')];
      const i = links.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1);
      links[(i + links.length) % links.length].focus();
      e.preventDefault();
    });
    addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); open(finder); } });
  }

  // ── Petits gestes ────────────────────────────────────────────────────
  document.addEventListener('click', async (e) => {
    const copy = e.target.closest('[data-copy]');
    if (copy) {
      const input = $('input', copy.parentElement);
      try { await navigator.clipboard.writeText(input.value); } catch { input.select(); document.execCommand('copy'); }
      copy.textContent = copy.dataset.done;
    }
    if (e.target.closest('[data-print]')) print();
    if (e.target.closest('[data-stay]')) { await fetch('/notifications', { method: 'HEAD' }); $('#idle').close(); seen = Date.now(); }
  });

  const setup = () => {
    document.querySelectorAll('input[data-reveal]:not([data-ready])').forEach((i) => {
      i.dataset.ready = '1';
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'reveal'; b.textContent = i.dataset.reveal;
      b.setAttribute('aria-pressed', 'false');
      b.addEventListener('click', () => { const on = i.type === 'password'; i.type = on ? 'text' : 'password'; b.setAttribute('aria-pressed', String(on)); });
      const w = document.createElement('span');
      w.className = 'with-reveal';
      i.replaceWith(w); w.append(i, b);
    });
    // Installer un locataire : le loyer du logement choisi se remplit tout seul.
    const unit = $('select[data-fill]');
    if (unit) {
      const fill = () => {
        const o = unit.selectedOptions[0], f = unit.form, note = $('p[data-note]');
        note.hidden = !o.dataset.note;
        $('span', note).textContent = o.dataset.note || '';
        if (!o.value) return;
        f.rent.value = o.dataset.rent; f.charges.value = o.dataset.charges;
        f.querySelectorAll('.with-unit > span').forEach((s) => { s.textContent = o.dataset.unit; });
      };
      unit.addEventListener('change', fill); fill();
    }
    const known = $('select[data-known]');
    if (known) {
      const sync = () => { const box = $('[data-new-person]'); box.hidden = known.value !== ''; box.querySelectorAll('input').forEach((i) => { i.disabled = known.value !== ''; }); };
      known.addEventListener('change', sync); sync();
    }
    // Signature au doigt : un tracé SVG simple, enregistré comme texte.
    const pad = $('[data-pad]:not([data-ready])');
    if (pad) {
      pad.dataset.ready = '1'; pad.hidden = false;
      const svg = $('svg', pad), ink = $('.pad-ink', pad), out = $('[data-drawing]', pad.closest('form'));
      let d = '', down = false;
      const at = (e) => { const r = svg.getBoundingClientRect(); return Math.round((e.clientX - r.left) / r.width * 600) + ' ' + Math.round((e.clientY - r.top) / r.height * 200); };
      const draw = () => { ink.setAttribute('d', d); out.value = d.length < 30000 ? d.trim() : ''; };
      svg.addEventListener('pointerdown', (e) => { down = true; svg.setPointerCapture(e.pointerId); d += 'M' + at(e) + ' '; draw(); });
      svg.addEventListener('pointermove', (e) => { if (down) { d += 'L' + at(e) + ' '; draw(); } });
      ['pointerup', 'pointercancel'].forEach((t) => svg.addEventListener(t, () => { down = false; }));
      $('[data-clear]', pad).addEventListener('click', () => { d = ''; draw(); });
    }
    // Support : des articles d'aide proposés pendant que l'on écrit le sujet.
    const ask = $('input[data-suggest]:not([data-ready])');
    if (ask) {
      ask.dataset.ready = '1';
      const box = $('[data-suggestions]'), list = $('ul', box);
      let timer;
      ask.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
          const q = ask.value.trim();
          if (q.length < 4) { box.hidden = true; return; }
          try {
            const { items } = await (await fetch(ask.dataset.suggest + '?q=' + encodeURIComponent(q), { headers: csrfHeader })).json();
            list.replaceChildren(...items.slice(0, 3).map((i) => {
              const li = document.createElement('li'), a = document.createElement('a'), s = document.createElement('span'), b = document.createElement('strong'), sm = document.createElement('small');
              a.className = 'row-link'; a.href = i.url; a.target = '_blank'; b.textContent = i.title; sm.textContent = i.text;
              s.append(b, sm); a.append(s); li.append(a); return li;
            }));
            box.hidden = !items.length;
          } catch { box.hidden = true; }
        }, 350);
      });
    }
    openFromHash();
  };
  setup();
  addEventListener('hashchange', openFromHash);

  // Alerte importante (nouveautés…) : affichée seule, au centre, si rien d'autre n'est ouvert.
  const alertBox = $('dialog[data-autoshow]');
  const showAlert = () => { if (alertBox && !$('dialog[open]')) alertBox.showModal(); };
  // Après la transition d'arrivée, jamais pendant.
  if ('onpagereveal' in window) addEventListener('pagereveal', (e) => (e.viewTransition ? e.viewTransition.finished.catch(() => {}) : Promise.resolve()).then(showAlert), { once: true });
  else showAlert();
  const stored = sessionStorage.getItem('toast');
  if (stored) { sessionStorage.removeItem('toast'); toast(...JSON.parse(stored)); }

  // ── Inactivité : prévenir deux minutes avant la déconnexion ──────────────
  const idle = Number(document.body.dataset.idle) * 1000;
  let seen = Date.now();
  if (idle) {
    const original = window.fetch;
    window.fetch = (...a) => { seen = Date.now(); return original(...a); };
    setInterval(() => {
      const quiet = Date.now() - seen;
      if (quiet > idle) location.href = '/connexion';
      else if (quiet > idle - 120000) open($('#idle'));
    }, 15000);
  }
  return ask;
})();

/* Effet élastique : tirer au-delà du début ou de la fin de la page étire le contenu, qui revient en place au lâcher.
   iPhone et iPad le font déjà nativement : on ne le double pas. Rien pour la souris ni si l'on réduit les animations. */
(() => {
  const ios = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.maxTouchPoints > 1 && /Mac/.test(navigator.platform));
  // Accueil : toute la page bouge. Ailleurs : le contenu seul, l'en-tête et la barre du bas restent fixes.
  const main = document.body.classList.contains('door') ? document.body : document.getElementById('main');
  if (ios || !main || !matchMedia('(pointer: coarse)').matches || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.documentElement.classList.add('elastic');
  const root = document.scrollingElement;
  const atTop = () => root.scrollTop <= 0;
  const atEnd = () => root.scrollTop + innerHeight >= root.scrollHeight - 1;
  // Même résistance qu'iOS : plus on tire, moins ça bouge.
  const rubber = (x) => Math.sign(x) * (1 - 1 / (Math.abs(x) * .55 / innerHeight + 1)) * innerHeight;
  let lastY = null, lastX = 0, raw = 0, frame = 0;
  // Tirer vers le bas en haut de page : « Relâchez pour actualiser » au-delà du seuil, comme le navigateur le fait d'habitude.
  const en = document.documentElement.lang === 'en';
  const words = en ? ['Pull to refresh', 'Release to refresh', 'Refreshing…'] : ['Tirez pour actualiser', 'Relâchez pour actualiser', 'Actualisation…'];
  const ptr = document.createElement('div');
  ptr.className = 'ptr';
  ptr.setAttribute('aria-hidden', 'true');
  ptr.innerHTML = '<svg viewBox="0 0 24 24" class="icon"><path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v4.5h-4.5"/></svg><span></span>';
  document.body.append(ptr);
  const label = ptr.lastChild, READY = 72;
  const paint = () => {
    frame = 0;
    const v = rubber(raw);
    main.style.transform = raw ? `translate3d(0, ${v.toFixed(1)}px, 0)` : '';
    const down = v > 0, ready = v >= READY;
    ptr.classList.toggle('on', down);
    ptr.classList.toggle('ready', ready);
    ptr.style.opacity = down ? Math.min(1, v / READY).toFixed(2) : '';
    if (down && !ptr.classList.contains('busy')) label.textContent = words[ready ? 1 : 0];
  };
  // Ce qui a été tapé et pas encore envoyé : on ne le perd pas sans demander.
  const dirty = () => [...document.querySelectorAll('form input, form textarea, form select')].some((el) =>
    el.type === 'hidden' ? false
      : el.type === 'checkbox' || el.type === 'radio' ? el.checked !== el.defaultChecked
      : el.tagName === 'SELECT' ? [...el.options].some((o) => o.selected !== o.defaultSelected)
      : el.value !== el.defaultValue);
  const release = async () => {
    lastY = null;
    if (!raw) return;
    const refresh = rubber(raw) >= READY;
    raw = 0;
    main.classList.add('elastic-back');
    paint();
    if (!refresh) return;
    if (dirty() && !(await askFirst(en ? 'You have started filling in a form. Refresh anyway? What you typed will be lost.' : 'Vous avez commencé à remplir un formulaire. Actualiser quand même ? Ce que vous avez tapé sera perdu.'))) return;
    ptr.classList.add('on', 'busy');
    ptr.style.opacity = '1';
    label.textContent = words[2];
    location.reload();
  };
  main.addEventListener('transitionend', (e) => { if (e.propertyName === 'transform') main.classList.remove('elastic-back'); });
  addEventListener('touchstart', (e) => {
    const t = e.touches[0];
    // Pas d'effet dans ce qui défile ou se manipule seul (fenêtres, menus, tableaux, signature, zones de texte).
    lastY = e.touches.length === 1 && !e.target.closest('dialog, [popover], .side, .table-wrap, .pad, textarea, input[type=range]') ? t.clientY : null;
    lastX = t.clientX;
  }, { passive: true });
  addEventListener('touchmove', (e) => {
    if (lastY === null) return;
    const t = e.touches[0], dy = t.clientY - lastY, dx = t.clientX - lastX;
    lastY = t.clientY; lastX = t.clientX;
    if (!raw && Math.abs(dx) > Math.abs(dy)) return; // geste horizontal
    if (raw || (dy > 0 && atTop()) || (dy < 0 && atEnd())) {
      const next = raw + dy;
      raw = raw && Math.sign(next) !== Math.sign(raw) ? 0 : next; // revenu en place : la page défile de nouveau normalement
      if (e.cancelable) e.preventDefault();
      main.classList.remove('elastic-back');
      if (!frame) frame = requestAnimationFrame(paint);
    }
  }, { passive: false });
  addEventListener('touchend', release, { passive: true });
  addEventListener('touchcancel', release, { passive: true });
})();
