<?php
declare(strict_types=1);

/*
 * Ticker media: messages that scroll across a zone, set up in a form. Like text media, the design is kept as JSON
 * in media.design and rendered to index.html, so every screen (and older clients) plays it like any HTML page.
 *
 * The page is built to scroll smoothly on slow screens (Raspberry Pi, TVs):
 * - the moving strip is one GPU layer moved by a CSS transform animation, which the browser runs on its
 *   compositor thread: busy JavaScript or other zones cannot make it stutter, and the text is drawn only once;
 * - the strip moves a whole number of pixels per display frame (the page measures the refresh rate, 50 or 60 Hz),
 *   so every frame moves the same distance instead of alternating 2 and 3 pixels;
 * - the messages are repeated just enough to fill the zone, and the loop length is a whole number of frames, so
 *   it restarts without a jump or a gap, and the strip stays as short as possible.
 */

const PP_TICKER_SEPARATORS = ['•' => '•  dot', '★' => '★  star', '◆' => '◆  diamond', '|' => '|  bar', '—' => '—  dash', '' => 'Space only'];
// Text height as a share of the zone height.
const PP_TICKER_SIZES = ['0.4' => 'Small', '0.55' => 'Medium', '0.7' => 'Large', '0.85' => 'Extra large'];
// Speed in text heights per second (the scroll speed follows the text size, so it looks the same on every screen).
// Ultra slow is half of very slow (see the engine: it moves the same steps half as often).
const PP_TICKER_SPEEDS = ['0.6' => 'Ultra slow', '1.2' => 'Very slow', '2' => 'Slow', '3' => 'Normal', '4.5' => 'Fast', '6.5' => 'Very fast'];
// Picture height as a share of the zone height.
const PP_TICKER_PICTURE_SIZES = ['1' => 'Full height', '0.85' => 'Large', '0.7' => 'Medium', '0.55' => 'Small'];
const PP_TICKER_PICTURE_AT = ['start' => 'Once per round, before the messages', 'each' => 'Before every message'];

function ticker_defaults(): array
{
    return [
        'messages' => ['Welcome! Open Monday–Friday 07–18', 'Free Wi-Fi in the whole building'],
        'separator' => '•', 'font' => 'sans', 'bold' => true, 'size' => 0.55, 'speed' => 3.0, 'direction' => 'left',
        'color' => '#ffffff', 'background' => '#111827', 'transparent' => false, 'accent' => '#f59e0b', 'label' => '',
        'picture' => 0, 'picture_size' => 0.85, 'picture_at' => 'start', 'scale' => 100, 'picture_scale' => 100, 'once' => false,
    ];
}

/** Image media items a ticker can scroll: id => name. */
function ticker_picture_choices(): array
{
    $out = [];
    foreach (q("SELECT id, name FROM media WHERE type = 'image' ORDER BY name COLLATE NOCASE") as $r) {
        $out[(int)$r['id']] = $r['name'];
    }
    return $out;
}

/** The image media item a design scrolls: [file path, width / height], or null. */
function ticker_picture_source(array $d): ?array
{
    $m = $d['picture'] ? q1("SELECT id, entry FROM media WHERE id = ? AND type = 'image'", [$d['picture']]) : null;
    $file = $m && $m['entry'] ? media_dir((int)$m['id']) . '/' . $m['entry'] : null;
    if (!$file || !is_file($file)) {
        return null;
    }
    return [$file, ticker_picture_ratio($file)];
}

/**
 * The picture for the editor's live preview, whose page has the ticker's own folder as its base
 * (media.php/<id>/): the image in the library, or the ticker's own copy when that image was deleted.
 */
function ticker_preview_picture(int $id, array $d): ?array
{
    if ($source = ticker_picture_source($d)) {
        $rel = substr($source[0], strlen(PP_MEDIA) + 1);
        return ['../' . str_replace('%2F', '/', rawurlencode(str_replace('\\', '/', $rel))), $source[1]];
    }
    $own = $d['picture'] ? (glob(media_dir($id) . '/picture.*') ?: [null])[0] : null;
    return $own ? [basename($own), ticker_picture_ratio($own)] : null;
}

function ticker_picture_ratio(string $file): float
{
    $s = @getimagesize($file);
    if ($s && $s[0] > 0 && $s[1] > 0) {
        return round($s[0] / $s[1], 4);
    }
    // SVG: the viewBox or width/height of the root element.
    $svg = (string)@file_get_contents($file, false, null, 0, 4096);
    if (preg_match('/viewBox\s*=\s*["\'][\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $svg, $v) && (float)$v[2] > 0) {
        return round((float)$v[1] / (float)$v[2], 4);
    }
    return 1.0;
}

/** A complete, valid design from (possibly partial or posted) data. */
function ticker_design(array $d): array
{
    $def = ticker_defaults();
    $msgs = $d['messages'] ?? $def['messages'];
    if (is_string($msgs)) {
        $msgs = explode("\n", str_replace("\r\n", "\n", $msgs));
    }
    $messages = [];
    foreach ((array)$msgs as $m) {
        $m = trim(preg_replace('/\s+/u', ' ', (string)$m) ?? '');
        if ($m !== '') {
            $messages[] = mb_substr($m, 0, 1000);
        }
    }
    $font = (string)($d['font'] ?? '');
    if (!isset(PP_TEXT_FONTS[$font]) && !preg_match('/^f\d+$/', $font)) {
        $font = 'sans';
    }
    $num = fn($v, array $allowed, float $default) => isset($allowed[(string)(float)$v]) ? (float)$v : $default;
    return [
        'messages' => array_slice($messages, 0, 100),
        'separator' => text_pick($d['separator'] ?? '•', PP_TICKER_SEPARATORS, '•'),
        'font' => $font,
        'bold' => !empty($d['bold']),
        'size' => $num($d['size'] ?? 0, PP_TICKER_SIZES, $def['size']),
        'speed' => $num($d['speed'] ?? 0, PP_TICKER_SPEEDS, $def['speed']),
        'direction' => text_pick($d['direction'] ?? '', ['left' => 1, 'right' => 1], 'left'),
        'color' => text_color($d['color'] ?? '', $def['color']),
        'background' => text_color($d['background'] ?? '', $def['background']),
        'transparent' => !empty($d['transparent']),
        'accent' => text_color($d['accent'] ?? '', $def['accent']),
        'label' => mb_substr(trim((string)($d['label'] ?? '')), 0, 40),
        'picture' => max(0, (int)($d['picture'] ?? 0)),
        'picture_size' => $num($d['picture_size'] ?? 0, PP_TICKER_PICTURE_SIZES, $def['picture_size']),
        'picture_at' => text_pick($d['picture_at'] ?? '', PP_TICKER_PICTURE_AT, 'start'),
        // Text and picture size in % of the chosen sizes (both stay within the zone height).
        'scale' => max(25, min(200, (int)round((float)($d['scale'] ?? 100)))),
        // The picture's own size in % of its chosen height, on top of scale.
        'picture_scale' => max(25, min(200, (int)round((float)($d['picture_scale'] ?? 100)))),
        // Scroll the content through once each time the layout starts, then show only the background.
        'once' => !empty($d['once']),
    ];
}

/** The design posted by the editor form. */
function ticker_design_from_post(array $p): array
{
    return ticker_design(['bold' => !empty($p['bold']), 'transparent' => !empty($p['transparent']), 'once' => !empty($p['once'])] + $p);
}

function ticker_media_design(array $m): array
{
    return ticker_design((array)json_decode((string)($m['design'] ?? ''), true));
}

/**
 * The page for a design. $fontUrl: where an uploaded font is loaded from (see text_media_html).
 * $picture: [url, width / height] of the picture that scrolls with the messages, or null for none.
 */
function ticker_media_html(array $d, ?string $fontUrl = null, ?array $picture = null): string
{
    $d = ticker_design($d);
    $family = PP_TEXT_FONTS[$d['font']][1] ?? PP_TEXT_FONTS['sans'][1];
    $css = '';
    if ($fontUrl !== null && !isset(PP_TEXT_FONTS[$d['font']])) {
        $css .= '@font-face{font-family:"pp-font";src:url("' . $fontUrl . '");font-display:block}';
        $family = '"pp-font",' . PP_TEXT_FONTS['sans'][1];
    }
    $css .= 'html,body{margin:0;height:100%;overflow:hidden;background:' . ($d['transparent'] ? 'transparent' : $d['background']) . '}'
        . 'body{font-family:' . $family . ';font-weight:' . ($d['bold'] ? 700 : 400) . ';color:' . $d['color'] . ';line-height:1}'
        // The visible window and the moving strip. contain: the strip's movement never makes the browser lay out
        // or repaint anything else; will-change: the strip gets its own GPU layer, drawn once and then only moved.
        . '#v{position:absolute;top:0;bottom:0;left:0;right:0;overflow:hidden;contain:strict}'
        . '#t{position:absolute;top:0;left:0;height:100%;display:flex;align-items:center;white-space:nowrap;'
        . 'will-change:transform;-webkit-backface-visibility:hidden;backface-visibility:hidden}'
        . '.c{display:flex;align-items:center;flex:none;height:100%}'
        . '.m,.s{flex:none}.s{color:' . $d['accent'] . ';padding:0 .7em}.g{flex:none;width:2em}'
        . '.p{flex:none;display:block}'
        . '#src{display:none}'
        . '#l{position:absolute;top:0;bottom:0;left:0;z-index:1;display:flex;align-items:center;padding:0 .6em;'
        . 'background:' . $d['accent'] . ';font-weight:700;white-space:nowrap}';
    // The picture is sized by the script (a share of the zone height, its width from its proportions), so the
    // strip has its full length before the picture has loaded.
    $sep = $d['separator'] === '' ? '<span class="g"></span>' : '<span class="s">' . h($d['separator']) . '</span>';
    $img = $picture ? '<img class="p" src="' . h($picture[0]) . '" data-r="' . $picture[1] . '" alt="">' : '';
    $copy = $img !== '' && ($d['picture_at'] === 'start' || !$d['messages']) ? $img . $sep : '';
    foreach ($d['messages'] as $m) {
        $copy .= ($d['picture_at'] === 'each' ? $img . ($img !== '' ? '<span class="g"></span>' : '') : '')
            . '<span class="m">' . h($m) . '</span>' . $sep;
    }
    $label = $d['label'] !== '' ? '<div id="l">' . h($d['label']) . '</div>' : '';
    $k = $d['scale'] / 100;
    $cfg = json_encode(['size' => min(1, $d['size'] * $k), 'speed' => $d['speed'] < 1 ? 1.2 : $d['speed'], 'half' => $d['speed'] < 1,
        'dir' => $d['direction'] === 'right' ? -1 : 1, 'picture' => min(1, $d['picture_size'] * $k * $d['picture_scale'] / 100), 'once' => $d['once']]);
    return "<!doctype html>\n<html><head><meta charset=\"utf-8\">\n<!-- Made with the PiPusher ticker editor: edit it there, changes made here are overwritten. -->\n"
        . "<style>$css</style></head><body>\n<div id=\"v\"><div id=\"t\"></div></div>$label\n<div id=\"src\">$copy</div>\n"
        . "<script>var PP_TICKER = $cfg;\n" . PP_TICKER_JS . "</script>\n</body></html>\n";
}

// The scrolling engine (plain ES5, for old browsers on TVs and Windows 7).
const PP_TICKER_JS = <<<'JS'
(function () {
  var C = PP_TICKER, v = document.getElementById('v'), t = document.getElementById('t');
  var src = document.getElementById('src'), label = document.getElementById('l');
  var style = document.createElement('style');
  document.head.appendChild(style);
  var hz = 60, width = 0, gen = 0, timer = null, run = null;
  if (!src.firstChild) return;

  // How the strip moves at this text size: jumps of step pixels every `every` display frames. Whole pixels, and
  // every frame the same distance where the speed allows; slower than a pixel a frame it moves 1 pixel at a time.
  // Ultra slow (half) is very slow moving the same jumps half as often (or half as far).
  function motion(font) {
    var raw = font * C.speed / hz, step = 1, every = 1;
    if (raw >= 1) step = Math.round(raw); else every = 1 / raw;
    if (C.half) { if (step % 2 === 0) step /= 2; else every *= 2; }
    return { step: step, every: every, pps: step * hz / every };
  }

  // How far along the loop the strip is now, 0..1, to keep the position when the strip is rebuilt.
  function progress() {
    if (!width) return 0;
    var m = /matrix(?:3d)?\(([^)]+)\)/.exec(getComputedStyle(t).transform || '');
    if (!m) return 0;
    var p = m[1].split(','), x = parseFloat(p.length === 16 ? p[12] : p[4]) || 0;
    var f = (C.dir > 0 ? -x : x + width) / width;
    return f - Math.floor(f);
  }

  function build() {
    var at = progress();
    var h = v.clientHeight || window.innerHeight;
    if (!h) return;
    // Whole pixels everywhere: the font size, the distance per frame and the loop length.
    var font = Math.max(8, Math.round(h * C.size));
    document.body.style.fontSize = font + 'px';
    v.style.left = label ? label.offsetWidth + 'px' : '0';
    var mo = motion(font), step = mo.step;
    var pics = src.getElementsByTagName('img'), ph = Math.max(1, Math.round(h * C.picture));
    for (var p = 0; p < pics.length; p++) {
      pics[p].style.height = ph + 'px';
      pics[p].style.width = Math.max(1, Math.round(ph * (parseFloat(pics[p].getAttribute('data-r')) || 1))) + 'px';
    }
    t.style.animation = 'none';
    t.innerHTML = '';
    var one = document.createElement('div');
    one.className = 'c';
    one.innerHTML = src.innerHTML;
    t.appendChild(one);
    width = Math.ceil(Math.ceil(one.getBoundingClientRect().width) / step) * step;
    one.style.width = width + 'px';
    var name = 'pp-tick' + (++gen), a, b, dist, tail;
    if (C.once) {
      // Once: in from the edge, through the window and out the other side, then the zone stays empty.
      var vw = v.clientWidth;
      dist = Math.ceil((vw + width) / step) * step;
      a = C.dir > 0 ? vw : -width;
      b = C.dir > 0 ? vw - dist : dist - width;
    } else {
      // Enough copies to cover the window while one copy scrolls out of it.
      for (var i = Math.ceil(v.clientWidth / width); i > 0; i--) t.appendChild(one.cloneNode(true));
      dist = width;
      a = C.dir > 0 ? 0 : -width;
      b = C.dir > 0 ? -width : 0;
    }
    style.textContent = '@keyframes ' + name + '{from{transform:translate3d(' + a + 'px,0,0)}to{transform:translate3d(' + b + 'px,0,0)}}';
    void t.offsetWidth;
    var dur = dist / mo.pps, timing = mo.every === 1 ? 'linear' : 'steps(' + dist / step + ')';
    if (C.once) {
      // Keep how far along the run is when the strip is rebuilt (resize, font loaded, refresh rate measured).
      var now = Date.now(), f = run ? Math.min(1, (now - run.t) / 1000 / run.dur) : 0;
      run = { t: now - f * dur * 1000, dur: dur };
      at = f;
      tail = ' 1 forwards';
    } else {
      tail = ' infinite';
    }
    t.style.animation = name + ' ' + dur + 's ' + timing + ' ' + (-at * dur).toFixed(3) + 's' + tail;
  }

  function later() { clearTimeout(timer); timer = setTimeout(build, 250); }

  // The display's refresh rate from the time between frames (median, so a slow frame does not count).
  function measure() {
    var times = [], done = false;
    function finish() {
      if (done) return;
      done = true;
      var d = [];
      for (var i = 1; i < times.length; i++) d.push(times[i] - times[i - 1]);
      if (d.length < 10) return;
      d.sort(function (x, y) { return x - y; });
      var r = Math.round(1000 / d[d.length >> 1]);
      if (r >= 24 && r <= 240 && Math.abs(r - hz) > 2) { hz = r; build(); }
    }
    function frame(ts) {
      times.push(ts);
      if (times.length < 40) requestAnimationFrame(frame); else finish();
    }
    requestAnimationFrame(frame);
    setTimeout(finish, 3000);
  }

  build();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(build);
  window.addEventListener('resize', later);
  // The player tells its pages when their layout starts a run: a ticker that plays once starts again.
  window.addEventListener('message', function (e) {
    if (C.once && e.data === 'pp-layout-run') { run = null; build(); }
  });
  setTimeout(measure, 500);
})();
JS;

/**
 * Writes the design and its index.html, with copies of its uploaded font and its picture. A picture whose image
 * was deleted from the media library stays in use through the ticker's own copy.
 */
function save_ticker_media(int $id, array $design): void
{
    $design = ticker_design($design);
    $dir = media_dir($id);
    $source = ticker_picture_source($design);
    $old = $design['picture'] && !$source ? (glob($dir . '/picture.*') ?: [null])[0] : null;
    $keep = $old ? [basename($old), file_get_contents($old)] : null;
    $fontUrl = design_media_font($id, $design); // removes everything but index.html and the font
    $picture = null;
    if ($source) {
        $name = 'picture.' . strtolower(pathinfo($source[0], PATHINFO_EXTENSION) ?: 'img');
        copy($source[0], $dir . '/' . $name);
        $picture = [$name, $source[1]];
    } elseif ($keep) {
        file_put_contents($dir . '/' . $keep[0], $keep[1]);
        $picture = [$keep[0], ticker_picture_ratio($dir . '/' . $keep[0])];
    }
    file_put_contents($dir . '/index.html', ticker_media_html($design, $fontUrl, $picture));
    x('UPDATE media SET design = ? WHERE id = ?', [json_encode($design, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
    reindex_media($id);
}

function create_ticker_media(string $name, array $design, ?int $folderId = null): int
{
    $id = create_media($name, 'ticker', 'index.html', null, true, $folderId);
    save_ticker_media($id, $design);
    return $id;
}
