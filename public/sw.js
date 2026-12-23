'use strict';
// Application installée : garde l'habillage (styles, police, script) et une page « Pas de réseau ».
// Aucune page ni aucun fichier d'un compte n'est gardé sur l'appareil : un téléphone se prête et se perd.
const CACHE = 'anta-1';
const OFFLINE = '/hors-connexion';

const store = async (cache, url, res) => {
  const { pathname, search } = new URL(url, location.origin);
  await cache.put(url, res);
  // Une nouvelle version remplace l'ancienne.
  for (const old of await cache.keys()) { const u = new URL(old.url); if (u.pathname === pathname && u.search !== search) await cache.delete(old); }
};
const keep = async () => {
  const cache = await caches.open(CACHE);
  const res = await fetch(OFFLINE, { cache: 'no-store' });
  if (!res.ok || res.redirected) throw new Error('hors-connexion');
  const html = await res.clone().text();
  const files = new Set([...html.matchAll(/<(?:link|script)[^>]*(?:href|src)="(\/assets\/[^"]+\.(?:css|js|woff2|svg)[^"]*)"/g)].map((m) => m[1]));
  await Promise.all([...files].map(async (url) => {
    if (await cache.match(url)) return;
    const file = await fetch(url);
    if (!file.ok) throw new Error(url);
    await store(cache, url, file);
  }));
  await cache.put(OFFLINE, res);
};

addEventListener('install', (e) => { e.waitUntil(keep().then(() => skipWaiting())); });
addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    for (const name of await caches.keys()) if (name.startsWith('anta-') && name !== CACHE) await caches.delete(name);
    await registration.navigationPreload?.enable();
    await clients.claim();
  })());
});
// La langue, le thème ou la taille du texte a changé : la page « Pas de réseau » suit.
addEventListener('message', (e) => { if (e.data === 'keep') e.waitUntil(keep().catch(() => {})); });

const page = async (e) => {
  try { return (await e.preloadResponse) || (await fetch(e.request)); } catch {
    const saved = await caches.match(OFFLINE);
    return saved ? new Response(saved.body, { status: 503, headers: saved.headers }) : Response.error();
  }
};
const asset = async (request) => {
  const cache = await caches.open(CACHE);
  const saved = await cache.match(request);
  if (saved) return saved;
  const res = await fetch(request);
  if (res.status === 200) await store(cache, request.url, res.clone());
  return res;
};
addEventListener('fetch', (e) => {
  if (e.request.mode === 'navigate') { e.respondWith(page(e)); return; }
  const url = new URL(e.request.url);
  if (e.request.method === 'GET' && url.origin === location.origin && url.pathname.startsWith('/assets/') && (url.searchParams.has('v') || url.pathname.startsWith('/assets/fonts/'))) e.respondWith(asset(e.request));
});
