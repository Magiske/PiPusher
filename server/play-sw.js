/*
 * PiPusher web player offline cache (service worker, scope play.php).
 *
 * Web screens play straight from the server. This worker keeps a copy of what they need, so a web screen keeps
 * playing when the server cannot be reached, also after a reload or a browser restart:
 *  - the player page (play.php?screen=…): from the network when it answers, else the last copy;
 *  - the player's own files (assets/player/…, versioned): kept once fetched;
 *  - media (play.php/<token>/<media id>/<path>): the page sends the list of every file its content uses, with its
 *    sha256 ("sync"); the worker downloads what it lacks or what changed and drops what is no longer used. Media are
 *    served from the copy first, Range requests (video) included.
 * Browsers only run service workers on https (or localhost); on plain http the web player works as before.
 */
'use strict';

var CACHE = 'pp-web-1';
var SHA = 'X-PP-Sha';

self.addEventListener('install', function () { self.skipWaiting(); });

self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf('pp-web-') === 0 && k !== CACHE; })
      .map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function isMedia(url) { return url.pathname.indexOf('/play.php/') >= 0; }
function isPage(url) { return /\/play\.php$/.test(url.pathname) && url.searchParams.has('screen') && !url.searchParams.has('action'); }
function isAsset(url) { return url.pathname.indexOf('/assets/') >= 0; }

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (isMedia(url)) e.respondWith(media(req, url, e));
  else if (isPage(url)) e.respondWith(page(req));
  else if (isAsset(url)) e.respondWith(asset(req));
});

// The player page: fresh from the server when it answers (it carries the current content), else the last copy.
function page(req) {
  return fetch(req, { cache: 'no-store' }).then(function (r) {
    if (r.ok) {
      var copy = r.clone();
      caches.open(CACHE).then(function (c) { return c.put(req.url, copy); });
    }
    return r;
  }).catch(function () {
    return caches.open(CACHE).then(function (c) { return c.match(req.url); }).then(function (r) {
      return r || Response.error();
    });
  });
}

function asset(req) {
  return caches.open(CACHE).then(function (c) {
    return c.match(req.url).then(function (hit) {
      return hit || fetch(req).then(function (r) {
        if (r.ok && r.status === 200) c.put(req.url, r.clone());
        return r;
      });
    });
  });
}

function mediaKey(url) { return url.origin + url.pathname; }

function media(req, url, e) {
  var key = mediaKey(url);
  return caches.open(CACHE).then(function (c) {
    return c.match(key).then(function (hit) {
      if (hit) return ranged(hit, req.headers.get('Range'));
      return fetch(req).then(function (r) {
        // Keep it for next time: a whole file straight away, a partial one (video) fetched in full afterwards; never
        // over a copy a sync stored meanwhile (that one carries the sha).
        if (r.status === 200) {
          var copy = r.clone();
          c.match(key).then(function (now) { if (!now) c.put(key, copy); });
        } else if (r.status === 206) {
          e.waitUntil(c.match(key).then(function (now) { return now || store(c, key, null); }));
        }
        return r;
      });
    });
  });
}

// A cached file as the browser asked for it: whole, or the requested byte range (video seeking and streaming).
function ranged(resp, range) {
  var m = range && /bytes=(\d*)-(\d*)/.exec(range);
  if (!m) return resp;
  return resp.blob().then(function (blob) {
    var size = blob.size, start, end;
    if (m[1] === '' && m[2] !== '') {
      start = Math.max(0, size - Number(m[2]));
      end = size - 1;
    } else {
      start = Number(m[1] || 0);
      end = m[2] !== '' ? Math.min(Number(m[2]), size - 1) : size - 1;
    }
    if (start >= size || start > end) {
      return new Response(null, { status: 416, headers: { 'Content-Range': 'bytes */' + size } });
    }
    return new Response(blob.slice(start, end + 1), {
      status: 206,
      headers: {
        'Content-Type': resp.headers.get('Content-Type') || 'application/octet-stream',
        'Content-Range': 'bytes ' + start + '-' + end + '/' + size,
        'Content-Length': String(end - start + 1),
        'Accept-Ranges': 'bytes'
      }
    });
  });
}

// Downloads one whole file into the cache, marked with its sha256 so a changed file is fetched again.
function store(c, key, sha) {
  return fetch(key, { cache: 'no-store' }).then(function (r) {
    if (r.status !== 200) return false;
    return r.blob().then(function (blob) {
      var h = new Headers();
      h.set('Content-Type', r.headers.get('Content-Type') || 'application/octet-stream');
      h.set('Content-Length', String(blob.size));
      h.set('Accept-Ranges', 'bytes');
      if (sha) h.set(SHA, sha);
      return c.put(key, new Response(blob, { status: 200, headers: h })).then(function () { return true; });
    });
  }).catch(function () { return false; });
}

// "sync" from the page: {base: media URL prefix of this screen, files: [{url, sha}]}. Files whose sha differs are
// dropped at once (so the page never gets an old copy), then everything missing is downloaded one by one, and files
// of this screen that its content no longer uses are removed. Answers "pruned" first and "done" at the end.
var syncing = Promise.resolve();
self.addEventListener('message', function (e) {
  var d = e.data || {};
  if (d.type !== 'sync' || !Array.isArray(d.files)) return;
  var port = e.ports && e.ports[0];
  var reply = function (msg) { if (port) port.postMessage(msg); };
  var job = syncing.then(function () { return sync(d, reply); }).catch(function () { reply({ type: 'done', ok: false }); });
  syncing = job;
  e.waitUntil(job);
});

function sync(d, reply) {
  var base = new URL(d.base, self.location.href);
  var prefix = base.origin + base.pathname;
  var wanted = {};
  d.files.forEach(function (f) { wanted[mediaKey(new URL(f.url, self.location.href))] = f.sha || ''; });
  return caches.open(CACHE).then(function (c) {
    // The player page (fresh: it carries the current content) and its own files, for starting while offline.
    var page = (Array.isArray(d.page) ? d.page : []).map(function (u) { return new URL(u, self.location.href); })
      .filter(function (u) { return u.origin === self.location.origin; });
    return Promise.all(page.map(function (u) {
      return (isPage(u) ? Promise.resolve(null) : c.match(u.href)).then(function (hit) {
        if (hit) return null;
        return fetch(u.href, { cache: 'no-store' }).then(function (r) {
          if (r.status === 200) return c.put(u.href, r);
        }).catch(function () {});
      });
    })).then(function () { return c.keys(); }).then(function (reqs) {
      var have = {};
      return Promise.all(reqs.map(function (r) {
        var key = r.url;
        if (key.indexOf(prefix) !== 0) return null;
        if (!(key in wanted)) return c.delete(r);
        return c.match(r).then(function (resp) {
          var sha = resp && resp.headers.get(SHA);
          // A copy without a sha came from playback (not a sync): keep it only until the sync has its own.
          if (sha && sha === wanted[key]) have[key] = true;
          else if (sha) return c.delete(r);
        });
      })).then(function () {
        reply({ type: 'pruned' });
        var todo = Object.keys(wanted).filter(function (k) { return !have[k]; });
        var ok = 0;
        return todo.reduce(function (p, k) {
          return p.then(function () { return store(c, k, wanted[k]); }).then(function (r) { if (r) ok++; });
        }, Promise.resolve()).then(function () {
          reply({ type: 'done', ok: ok === todo.length, fetched: ok, missing: todo.length - ok, total: Object.keys(wanted).length });
        });
      });
    });
  });
}
