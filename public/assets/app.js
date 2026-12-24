/* ANTA : améliorations progressives. Sans JavaScript, les formulaires classiques restent utilisables. */
const askFirst = (() => {
  'use strict';
  const $ = (s, root = document) => root.querySelector(s);
  const csrfHeader = { 'X-Requested-With': 'fetch', Accept: 'application/json' };
  const quietly = window.fetch.bind(window);
  // Le contenu tel que le serveur l'a envoyé : sert à savoir si quelque chose a vraiment changé.
  let served = document.body.matches('.app') ? $('#main').innerHTML : '';
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  // Une transition interrompue (onglet en arrière-plan, navigation rapide) n'est pas une erreur.
  for (const ev of ['pageswap', 'pagereveal']) addEventListener(ev, (e) => { e.viewTransition?.ready.catch(() => {}); e.viewTransition?.finished.catch(() => {}); });

  // ── Menu de gauche : il reste où on l'a laissé d'une page à l'autre ──
  // Placé avant le premier affichage, pour que rien ne bouge à l'écran.
  const side = $('.side');
  if (side) {
    side.scrollTop = Number(sessionStorage.getItem('side')) || 0;
    const here = $('nav a[aria-current]', side)?.getBoundingClientRect();
    // Arrivée par un autre chemin (recherche, notification) : la page ouverte doit se voir dans le menu.
    if (here?.height && (here.top < 0 || here.bottom > side.clientHeight)) side.scrollTop += here.top - (side.clientHeight - here.height) / 2;
    side.addEventListener('scroll', () => sessionStorage.setItem('side', side.scrollTop), { passive: true });
  }

  // ── Messages ─────────────────────────────────────────────────────────
  const toast = (text, type = 'ok', url = '') => {
    if (!text) return;
    const p = document.createElement('p');
    p.className = `toast is-${type}`;
    const span = document.createElement('span');
    span.textContent = text;
    p.append(span);
    if (url) { const a = document.createElement('a'); a.href = url; a.textContent = document.documentElement.lang === 'en' ? 'View' : 'Voir'; p.append(a); }
    $('#toasts').replaceChildren(p);
    fade(p);
  };
  const fade = (p) => setTimeout(() => p.classList.add('gone'), p.classList.contains('is-error') ? 12000 : 7000);
  document.querySelectorAll('.toast').forEach(fade);

  // ── Menus et fenêtres : ils naissent du bouton touché et y retournent ──
  let touched = null;
  addEventListener('click', (e) => {
    const b = e.target.closest?.('button, a, summary, [role=button]');
    if (!b) return;
    const box = b.getBoundingClientRect();
    if (box.width) touched = { x: box.left + box.width / 2, y: box.top + box.height / 2, at: Date.now() };
  }, true);
  const born = (el, from) => {
    el.classList.toggle('is-self', !from);
    el.style.transformOrigin = '';
    // offsetLeft et offsetTop ignorent l'agrandissement en cours : l'origine tombe juste dès la première image.
    if (from) el.style.transformOrigin = `${from.x - el.offsetLeft}px ${from.y - el.offsetTop}px`;
  };
  document.addEventListener('beforetoggle', (e) => {
    if (e.newState !== 'open' || !e.target.matches('dialog, .menu')) return;
    const from = touched && Date.now() - touched.at < 700 ? touched : null;
    requestAnimationFrame(() => born(e.target, from));
  }, true);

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

  // Menus et compteurs, puis le contenu. #main reste le même élément : les gestes qui y sont attachés continuent.
  const place = (next) => {
    for (const s of ['.side nav', '.bar', '.top > .icon-btn']) {
      const a = $(s), b = next.querySelector(s);
      if (a && b && a.outerHTML !== b.outerHTML) a.replaceWith(document.adoptNode(b));
    }
  };
  const renew = (next) => {
    const b = next.querySelector('#main');
    served = b.innerHTML;
    $('#main').classList.remove('is-slow');
    $('#main').replaceChildren(...[...b.childNodes].map((n) => document.adoptNode(n)));
  };

  // ── Page qui tarde : au bout d'un tiers de seconde, sa forme remplace l'ancienne page ──
  const rows = (n) => '<div class="sk-card">' + '<div class="sk-row"><i></i><span><i class="sk-line"></i><i class="sk-line short"></i></span></div>'.repeat(n) + '</div>';
  const shape = (path) => /^\/(aujourdhui|espace)?$/.test(path) ? '<i class="sk-hero"></i>' + rows(4)
    : path === '/biens' ? '<div class="sk-homes">' + '<i class="sk-home"></i>'.repeat(4) + '</div>'
    : /^\/biens\/\d+$/.test(path) ? '<i class="sk-home"></i>' + rows(2)
    : /\/(\d+|nouveau|installer|payer)$/.test(path) ? rows(3) + rows(2) : rows(6);
  let waiting = null;
  const slow = (url, name = '') => {
    waiting?.();
    const main = document.body.matches('.app') && $('#main'), to = new URL(url, location.href);
    if (!main || to.origin !== location.origin || (to.pathname === location.pathname && to.search === location.search)) return () => {};
    const en = document.documentElement.lang === 'en', y = scrollY;
    let box = null, marked = [];
    const mark = (links) => {
      document.querySelectorAll('.side nav a[aria-current], .bar a[aria-current]').forEach((l) => l.removeAttribute('aria-current'));
      links.forEach((l) => l.setAttribute('aria-current', 'page'));
    };
    const timers = [setTimeout(() => {
      document.querySelectorAll('dialog[open]').forEach((d) => d.close());
      document.querySelectorAll('[popover]').forEach((p) => { if (p.checkVisibility?.()) p.hidePopover(); });
      box = document.createElement('div');
      box.className = 'skeleton';
      const home = /^\/(aujourdhui|espace)?$/.test(to.pathname);
      box.innerHTML = (home ? '' : name ? '<h1></h1>' : '<i class="sk-title"></i>') + shape(to.pathname) + '<p class="sk-note" role="status"></p>';
      if (name && !home) $('h1', box).textContent = name;
      main.classList.add('is-slow'); main.append(box); scrollTo(0, 0);
      // La barre montre tout de suite la page demandée.
      const target = [...document.querySelectorAll('.side nav a, .bar a')].filter((l) => l.pathname === to.pathname);
      if (target.length) { marked = [...document.querySelectorAll('.side nav a[aria-current], .bar a[aria-current]')]; mark(target); }
      $('.sk-note', box).innerHTML = '<span class="sr"></span>';
      $('.sr', box).textContent = en ? 'Loading…' : 'Chargement…';
    }, 350), setTimeout(() => { if (box) $('.sk-note', box).textContent = en ? 'The network is slow. One moment…' : 'Le réseau est lent. Encore un instant…'; }, 6000)];
    const stop = () => {
      timers.forEach(clearTimeout);
      if (waiting === stop) waiting = null;
      if (!box) return;
      const left = box.isConnected; // encore là : la page n'a pas été remplacée, on la rend telle quelle
      box.remove(); main.classList.remove('is-slow');
      if (left) { if (marked.length) mark(marked); scrollTo(0, y); }
    };
    timers.push(setTimeout(stop, 45000));
    waiting = stop;
    return stop;
  };
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || (a.target && a.target !== '_self') || a.hasAttribute('download')) return;
    // Un fichier se télécharge sans quitter la page ; un lien vers la même page ne charge rien.
    const to = new URL(a.href);
    if (/\/(fichiers|export|exporter|modele)(\/|$)|[?&](export|format)=/.test(to.pathname + to.search)) return;
    slow(a.href, a.closest('.side nav, .bar, .more, .menu') ? a.textContent.trim() : '');
  });
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented || f.method !== 'get' || f.target) return;
    slow(f.action + '?' + new URLSearchParams(new FormData(f)));
  });
  // Retour arrière : la page gardée par le navigateur reprend sa place.
  addEventListener('pageshow', (e) => { if (e.persisted) waiting?.(); });

  // ── Formulaires AJAX : envoi sans recharger, puis mise à jour de la page ──
  const refresh = async (url) => {
    const arrived = slow(url);
    let res, next;
    try {
      res = await fetch(url, { headers: { Accept: 'text/html' } });
      next = new DOMParser().parseFromString(await res.text(), 'text/html');
    } catch (e) { arrived(); throw e; }
    if (!res.ok || !next.querySelector('body.app')) { location.href = url; return; }
    const samePage = new URL(res.url).pathname === location.pathname;
    const y = scrollY;
    const swap = () => {
      place(next);
      renew(next);
      arrived();
      document.title = next.title;
      const target = new URL(res.url);
      if (!samePage) history.pushState(null, '', target.pathname + target.search);
      else history.replaceState(null, '', target.pathname + target.search);
      scrollTo(0, samePage ? y : 0);
      setup();
    };
    if (document.startViewTransition && !calm.matches) {
      document.documentElement.classList.toggle('in-place', samePage);
      const vt = document.startViewTransition(swap);
      vt.finished.catch(() => {}).finally(() => document.documentElement.classList.remove('in-place'));
      await vt.updateCallbackDone;
    } else swap();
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
      // Connexion, déconnexion et changement de langue : vraie navigation, avec sa transition.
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
    document.querySelectorAll('[data-passkey-only]').forEach((b) => { b.hidden = true; });
    document.querySelectorAll('[data-passkey-unsupported]').forEach((p) => { p.hidden = false; });
  }

  document.addEventListener('input', (e) => {
    const form = e.target.closest('form');
    if (!form) return;
    form.dataset.dirty = '1';
    const box = $('.form-error', form);
    if (box) box.hidden = true;
  });
  // L'état « à corriger » est dit aux lecteurs d'écran au moment où il se voit, pas avant.
  for (const type of ['focusout', 'change', 'input', 'invalid']) document.addEventListener(type, (e) => {
    const el = e.target;
    if (el.matches?.('input, select, textarea')) setTimeout(() => el.setAttribute('aria-invalid', String(el.matches(':user-invalid'))));
  }, true);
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

  // ── Écouter : la voix de l'appareil lit la page, ou la fenêtre ouverte, et montre où elle en est ──
  const voice = window.speechSynthesis;
  const en = document.documentElement.lang === 'en';
  let reading = null;
  voice?.getVoices(); // certains navigateurs ne préparent la liste qu'au premier appel
  // La voix la plus naturelle parmi celles de l'appareil. Les voix en ligne enverraient noms et montants ailleurs : on ne les choisit pas.
  const bestVoice = () => {
    const lang = en ? 'en' : 'fr', home = en ? 'en-gb' : 'fr-fr';
    const score = (v) => {
      const id = `${v.name} ${v.voiceURI}`.toLowerCase();
      return (/premium/.test(id) ? 60 : 0) + (/enhanced|améliorée|amelioree|natural|neural|siri/.test(id) ? 40 : 0)
        - (/eloquence|espeak|\b(eddy|flo|grandma|grandpa|reed|rocko|sandy|shelley|jacques)\b/.test(id) ? 80 : 0)
        + (v.lang.toLowerCase().replace('_', '-') === home ? 10 : 0) + (v.default ? 2 : 0);
    };
    return voice.getVoices().filter((v) => v.localService && v.lang.toLowerCase().startsWith(lang)).sort((a, b) => score(b) - score(a))[0];
  };
  const hush = () => {
    if (!reading) return;
    const { button, block } = reading;
    reading = null;
    voice.cancel();
    block?.classList.remove('speaking');
    button.setAttribute('aria-pressed', 'false');
    $('span', button).textContent = button.dataset.off;
  };
  // Le texte visible, bloc par bloc. Les montants sont écrits comme on les dit.
  const blocks = (root) => {
    const found = new Map();
    const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) {
      const el = walk.currentNode.parentElement, text = walk.currentNode.data.trim();
      if (!text || el.closest('[aria-hidden=true], .sr, .optional, select, textarea, script, [data-listen], progress, .chart, .legal-links') || !el.checkVisibility?.({ visibilityProperty: true })) continue;
      const block = el.closest('h1, h2, h3, p, li, dt, dd, th, td, label, legend, summary, button, a, div, section') || el;
      found.set(block, [...(found.get(block) || []), text]);
    }
    return [...found].map(([el, parts]) => [el, parts.join(' ').replace(/(\d)[\u00a0\u202f](?=\d{3})/g, '$1').replace(/FCFA/g, en ? 'C F A francs' : 'francs CFA').replace(/GHS/g, 'cedis').replace(/\bANTA\b/g, 'Anta').replace(/\s*·\s*/g, ', ')
      .replace(/([^.!?…:,;])$/, '$1.')]); // un point final : la voix redescend, comme quelqu'un qui finit sa phrase
  };
  const read = (button) => {
    const list = blocks(button.closest('dialog') || $('main') || document.body);
    const me = reading = { button, block: null }, chosen = bestVoice();
    button.setAttribute('aria-pressed', 'true');
    $('span', button).textContent = button.dataset.on;
    const next = () => {
      if (reading !== me) return;
      me.block?.classList.remove('speaking');
      const item = list.shift();
      if (!item) { hush(); return; }
      me.block = item[0];
      const u = me.words = new SpeechSynthesisUtterance(item[1]); // gardé en mémoire : sinon Chrome peut oublier la suite
      u.lang = chosen?.lang || (en ? 'en-GB' : 'fr-FR');
      u.rate = .96;
      if (chosen) u.voice = chosen;
      u.onstart = () => { if (reading === me) { me.block.classList.add('speaking'); me.block.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' }); } };
      u.onend = () => setTimeout(next, item[0].matches('h1, h2, h3, legend') ? 420 : 180); // le temps de souffler
      u.onerror = (e) => { if (reading === me) { hush(); if (!/interrupted|canceled/.test(e.error)) toast(en ? 'This device has no reading voice for this language.' : 'Cet appareil n’a pas de voix pour lire le français.', 'error'); } };
      voice.speak(u);
    };
    next();
  };
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-listen]');
    if (b && voice) { const same = reading?.button === b; hush(); if (!same) read(b); b.closest('[popover]')?.hidePopover(); }
  });
  document.addEventListener('close', hush, true);
  addEventListener('pagehide', hush);

  // ── Application installée : installation, réseau coupé, fichiers ──
  const english = document.documentElement.lang === 'en';
  const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const device = ios ? 'ios' : /Android/.test(navigator.userAgent) ? 'android' : '';
  let installer = null, done = installed;
  // L'iPhone n'a pas de fenêtre d'installation : on montre alors les gestes, un par un.
  const showInstall = () => {
    const can = !done && !!(installer || device);
    document.querySelectorAll('[data-install]').forEach((b) => { b.hidden = !can; });
    document.querySelectorAll('[data-install-tip]').forEach((b) => { b.hidden = !can || !device || !!localStorage.getItem('install-later'); });
    document.querySelectorAll('[data-device]').forEach((l) => { l.hidden = l.dataset.device !== (device || 'android'); });
  };
  addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); installer = e; showInstall(); });
  addEventListener('appinstalled', () => { installer = null; done = true; showInstall(); toast(english ? 'ANTA immo is on your device.' : 'ANTA immo est installée sur votre appareil.'); });
  document.addEventListener('click', async (e) => {
    if (e.target.closest('[data-install-later]')) { localStorage.setItem('install-later', '1'); showInstall(); return; }
    if (!e.target.closest('[data-install]')) return;
    $('#me-menu')?.hidePopover?.();
    if (!installer) { open($('#install')); return; }
    installer.prompt();
    await installer.userChoice;
    installer = null; showInstall();
  });

  if ('serviceWorker' in navigator) addEventListener('load', async () => {
    try {
      await navigator.serviceWorker.register('/sw.js');
      const { active } = await navigator.serviceWorker.ready;
      const root = document.documentElement;
      const look = [root.lang, root.dataset.theme, root.dataset.text, $('link[rel=stylesheet]').getAttribute('href'), $('script[src]').getAttribute('src')].join(' ');
      if (localStorage.getItem('offline-look') !== look) { active.postMessage('keep'); localStorage.setItem('offline-look', look); }
    } catch { /* Sans service worker, le site marche comme avant. */ }
  });

  // Page « Pas de réseau » : réessaie seule, sans rien demander.
  if (document.body.matches('.offline') && location.pathname !== '/hors-connexion') {
    const back = async () => { try { if ((await fetch('/sw.js', { cache: 'no-store' })).ok) location.replace(location.href); } catch { /* toujours coupé */ } };
    addEventListener('online', back);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) back(); });
    setInterval(() => { if (!document.hidden) back(); }, 6000);
    $('[data-retry]').addEventListener('click', async (e) => { const b = e.currentTarget; b.setAttribute('aria-busy', 'true'); await back(); setTimeout(() => b.removeAttribute('aria-busy'), 500); });
  } else if (!document.body.matches('.offline')) {
    const net = document.createElement('p');
    net.className = 'net'; net.setAttribute('role', 'status');
    document.body.append(net);
    const tell = () => { net.textContent = navigator.onLine ? '' : english ? 'No connection. Wait before you save.' : 'Pas de réseau. Attendez avant d’enregistrer.'; };
    addEventListener('online', tell); addEventListener('offline', tell); tell();
  }

  // iPhone, application installée : un fichier ouvert seul n'a pas de bouton retour. On le montre dans une fenêtre.
  let file = null;
  if (navigator.standalone === true) document.addEventListener('click', async (e) => {
    const link = e.target.closest('a[href^="/fichiers/"], a[download]');
    const box = $('#file');
    if (!link || !box) return;
    e.preventDefault();
    try {
      const res = await fetch(link.href);
      const type = (res.headers.get('content-type') || '').split(';')[0];
      if (!res.ok || type === 'text/html') { location.href = link.href; return; }
      const name = decodeURIComponent(/filename\*=UTF-8''([^;]+)/i.exec(res.headers.get('content-disposition') || '')?.[1] || '') || /filename="?([^";]+)/i.exec(res.headers.get('content-disposition') || '')?.[1] || link.textContent.trim() || 'ANTA';
      file = new File([await res.blob()], name, { type });
      const img = $('img', box);
      if (img.src) URL.revokeObjectURL(img.src);
      img.hidden = !type.startsWith('image/');
      if (img.hidden) img.removeAttribute('src'); else { img.src = URL.createObjectURL(file); img.alt = name; }
      $('[data-file-text]', box).textContent = name;
      open(box);
    } catch { toast(english ? 'The file could not be opened. Check your network.' : 'Le fichier ne s’ouvre pas. Vérifiez votre réseau.', 'error'); }
  });
  document.addEventListener('click', (e) => { if (e.target.closest('[data-file-share]') && file) navigator.share?.({ files: [file] }).catch(() => {}); });

  // ── Photo : un grand bouton et un aperçu à la place du champ du navigateur ──
  const icons = { camera: '<svg viewBox="0 0 24 24" class="icon" aria-hidden="true"><path d="M4.5 7.500H8L9.500 5h5L16 7.500h3.500a1 1 0 0 1 1 1V18a1 1 0 0 1-1 1h-15a1 1 0 0 1-1-1V8.500a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.500"/></svg>' };
  const shot = (input) => {
    input.dataset.ready = '1';
    input.tabIndex = -1;
    const box = document.createElement('div'), b = document.createElement('button'), text = document.createElement('span'), name = document.createElement('span');
    box.className = 'shot'; b.type = 'button'; b.className = 'btn'; b.innerHTML = icons.camera;
    text.textContent = input.dataset.shot; name.className = 'shot-name'; name.setAttribute('role', 'status');
    b.append(text); box.append(name, b); input.before(box);
    const hint = input.getAttribute('aria-describedby');
    if (hint) b.setAttribute('aria-describedby', hint);
    b.addEventListener('click', () => input.click());
    const show = () => {
      const f = input.files[0], old = $('img', box);
      if (old) { URL.revokeObjectURL(old.src); old.remove(); }
      box.classList.toggle('has-file', !!f);
      name.textContent = f ? f.name : '';
      text.textContent = f ? input.dataset.change : input.dataset.shot;
      if (f?.type.startsWith('image/')) { const i = document.createElement('img'); i.alt = ''; i.src = URL.createObjectURL(f); box.prepend(i); }
    };
    input.addEventListener('change', show);
    input.form?.addEventListener('reset', () => setTimeout(show));
  };

  // ── Message vocal : deux minutes au maximum, réécoutable avant l'envoi ──
  const recorder = (box) => {
    box.dataset.ready = '1';
    if (!window.MediaRecorder || !navigator.mediaDevices?.getUserMedia || !window.DataTransfer) return;
    const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find((x) => MediaRecorder.isTypeSupported(x));
    if (!type) return;
    box.hidden = false;
    const b = $('[data-record]', box), text = $('span', b), start = text.textContent, player = $('audio', box), ready = $('.voice-done', box), input = $('input[type=file]', box), hint = $('.hint', box);
    let rec = null, clock = 0;
    const clean = () => { if (player.src) URL.revokeObjectURL(player.src); player.removeAttribute('src'); input.value = ''; ready.hidden = true; b.hidden = false; };
    b.addEventListener('click', async () => {
      if (rec) { rec.stop(); return; }
      hush();
      let stream;
      try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { hint.textContent = box.dataset.denied; return; }
      const parts = [], began = Date.now();
      rec = new MediaRecorder(stream, { mimeType: type, audioBitsPerSecond: 32000 });
      rec.ondataavailable = (e) => { if (e.data.size) parts.push(e.data); };
      rec.onstop = () => {
        clearInterval(clock);
        stream.getTracks().forEach((x) => x.stop());
        rec = null; b.classList.remove('is-on'); text.textContent = start;
        if (!box.isConnected || !parts.length) return;
        const mime = type.split(';')[0], f = new File(parts, 'message-vocal.' + { 'audio/webm': 'webm', 'audio/mp4': 'm4a', 'audio/ogg': 'ogg' }[mime], { type: mime }), dt = new DataTransfer();
        dt.items.add(f); input.files = dt.files;
        player.src = URL.createObjectURL(f); ready.hidden = false; b.hidden = true;
        input.dispatchEvent(new Event('input', { bubbles: true }));
      };
      const tick = () => {
        const s = Math.floor((Date.now() - began) / 1000);
        text.textContent = `${box.dataset.stop} · ${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
        if (rec && (s >= 120 || !box.isConnected)) rec.stop();
      };
      rec.start(); b.classList.add('is-on'); tick(); clock = setInterval(tick, 500);
    });
    $('[data-erase]', box).addEventListener('click', () => { clean(); b.focus(); });
    // Envoyer pendant l'enregistrement : on l'arrête d'abord, pour ne rien perdre.
    box.closest('form').addEventListener('submit', (e) => {
      if (!rec) return;
      e.preventDefault(); e.stopImmediatePropagation();
      const form = e.target, by = e.submitter;
      rec.addEventListener('stop', () => setTimeout(() => form.requestSubmit(by)), { once: true });
      rec.stop();
    }, true);
    box.closest('dialog')?.addEventListener('close', () => rec?.stop());
  };

  // Tableaux : le nom de chaque colonne est recopié sur les cellules, pour l'affichage en fiches sur téléphone.
  // Les grands tableaux (compte de résultat, aperçu brut d'un fichier) gardent leurs colonnes et défilent.
  const cards = (table) => {
    const heads = [...table.querySelectorAll('thead th')].map((h) => h.textContent.trim());
    table.classList.add('as-cards');
    const role = (sel, name) => table.querySelectorAll(sel).forEach((el) => el.setAttribute('role', name));
    table.setAttribute('role', 'table');
    role('thead, tbody, tfoot', 'rowgroup'); role('tr', 'row'); role('td', 'cell'); role('tbody th, tfoot th', 'rowheader'); role('thead th', 'columnheader');
    table.querySelectorAll('tbody tr, tfoot tr').forEach((tr) => {
      let at = 0;
      for (const cell of tr.cells) { if (cell.colSpan === 1 && heads[at]) cell.dataset.label = heads[at]; at += cell.colSpan; }
    });
  };

  // Guide en images : l'étape affichée suit le défilement ; « Suivant » fait défiler, le dernier bouton termine.
  const story = (box) => {
    box.dataset.ready = '1';
    const track = $('.story-track', box), slides = [...track.children], steps = $('.story-steps', box).children;
    const back = $('[data-story-go="-1"]', box), next = $('[data-story-go="1"]', box), end = $('[data-story-end]', box);
    let now = -1;
    const show = () => {
      const i = Math.max(0, Math.min(slides.length - 1, Math.round(track.scrollLeft / (track.clientWidth || 1))));
      if (i === now) return;
      const held = document.activeElement;
      now = i;
      slides.forEach((s, k) => { s.classList.toggle('is-on', k === i); s.inert = k !== i; });
      [...steps].forEach((s, k) => { s.className = k < i ? 'is-done' : k === i ? 'is-now' : ''; });
      const last = i === slides.length - 1;
      back.hidden = !i; next.hidden = last; end.hidden = !last;
      if (held === next && last) $('button', end).focus({ preventScroll: true });
      if (held === back && !i) next.focus({ preventScroll: true });
    };
    const go = (d) => track.scrollTo({ left: Math.max(0, Math.min(slides.length - 1, now + d)) * track.clientWidth, behavior: calm.matches ? 'auto' : 'smooth' });
    track.addEventListener('scroll', show, { passive: true });
    // L'écran tourne ou la fenêtre s'ouvre : on reste sur la même étape.
    new ResizeObserver(() => { if (now > 0) track.scrollLeft = now * track.clientWidth; show(); }).observe(track);
    box.addEventListener('click', (e) => { const b = e.target.closest('[data-story-go]'); if (b) go(Number(b.dataset.storyGo)); });
    box.addEventListener('keydown', (e) => { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); go(e.key === 'ArrowRight' ? 1 : -1); } });
    // Nouveautés ouvertes toutes seules : les fermer ou suivre un lien suffit à les marquer comme vues.
    const dialog = box.closest('dialog'), form = dialog && $('[data-seen]', dialog);
    let sent = false;
    const seenIt = () => { if (form && !sent) { sent = true; fetch(form.action, { method: 'POST', body: new FormData(form), headers: csrfHeader, keepalive: true }).catch(() => {}); } };
    dialog?.addEventListener('close', () => { seenIt(); track.scrollLeft = 0; });
    box.addEventListener('click', (e) => { if (e.target.closest('.story-text a')) seenIt(); });
    show();
  };

  const setup = () => {
    document.querySelectorAll('[data-story]:not([data-ready])').forEach(story);
    document.querySelectorAll('.table-wrap > table.report:not(.statement, .raw, .as-cards)').forEach(cards);
    document.querySelectorAll(':is(input, select, textarea):required:not([aria-invalid])').forEach((i) => i.setAttribute('aria-invalid', 'false'));
    if (voice) document.querySelectorAll('[data-listen]').forEach((b) => { b.hidden = false; });
    showInstall();
    document.querySelectorAll('input[data-shot]:not([data-ready])').forEach(shot);
    document.querySelectorAll('[data-voice]:not([data-ready])').forEach(recorder);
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

  // ── Écran vivant : ce que les autres font apparaît sans recharger, jamais pendant que vous écrivez ──
  if (document.body.dataset.live) {
    let sig = document.body.dataset.live, last = Number(document.body.dataset.last), stale = false, running = false;
    const passive = { ...csrfHeader, 'X-Passive': '1' };
    const taken = () => document.hidden || !!$('.is-slow, dialog[open], form[data-dirty], form[data-busy], [aria-busy=true], [data-pad], [data-record].is-on, [data-listen][aria-pressed=true]')
      || [...document.querySelectorAll('[popover]')].some((p) => p.checkVisibility?.()) || !!document.activeElement?.matches('input, textarea, select')
      || [...document.querySelectorAll('audio')].some((a) => !a.paused) || String(getSelection()) !== '';
    const update = async () => {
      const here = location.pathname + location.search;
      const res = await quietly(here, { headers: { Accept: 'text/html', 'X-Passive': '1' } });
      const next = new DOMParser().parseFromString(await res.text(), 'text/html');
      if (!res.ok || res.redirected || !next.querySelector('body.app') || taken() || here !== location.pathname + location.search) return false;
      sig = next.body.dataset.live;
      place(next);
      if (next.querySelector('#main').innerHTML === served) return true;
      const y = scrollY, held = [...document.querySelectorAll('#main details')].map((d) => d.open);
      renew(next);
      document.querySelectorAll('#main details').forEach((d, i) => { if (i in held) d.open = held[i]; });
      setup();
      scrollTo(0, y);
      return true;
    };
    const beat = async () => {
      if (document.hidden || running || !navigator.onLine) return;
      running = true;
      try {
        const res = await quietly('/direct', { headers: passive });
        if (res.status === 401) { if (!taken()) location.href = '/connexion'; return; }
        if (!res.ok) return;
        const now = await res.json();
        if (now.sig !== sig) { sig = now.sig; stale = true; }
        if (now.last > last) { last = now.last; toast(now.text, 'ok', '/notifications/' + now.last); }
        if (installed) (now.unread ? navigator.setAppBadge?.(now.unread) : navigator.clearAppBadge?.())?.catch(() => {});
        if (stale && !taken()) stale = !(await update());
      } catch { /* Réseau coupé : on réessaie au prochain passage. */ } finally { running = false; }
    };
    setInterval(beat, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) beat(); });
    addEventListener('online', beat);
  }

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
