<?php
declare(strict_types=1);

const PP_ORIENTATIONS = [
    'landscape' => 'Landscape (0°)',
    'portrait' => 'Portrait (90°)',
    'landscape-flipped' => 'Landscape flipped (180°)',
    'portrait-flipped' => 'Portrait flipped (270°)',
];
// A layout can also follow its screen's orientation ('', set under the screen's alignment).
const PP_LAYOUT_ORIENTATIONS = ['' => 'Screen orientation'] + PP_ORIENTATIONS;
const PP_FITS = ['contain' => 'Contain', 'cover' => 'Cover (crop)', 'fill' => 'Stretch'];
const PP_TRANSITIONS = ['fade' => 'Fade', 'none' => 'None', 'slide' => 'Slide'];
// Zone edge fade: the zone becomes transparent towards these edges (shows the background or the zones under it).
const PP_ZONE_FADES = ['' => 'None', 'left' => '← Left', 'right' => '→ Right', 'top' => '↑ Top', 'bottom' => '↓ Bottom',
    'x' => '↔ Left + right', 'y' => '↕ Top + bottom', 'all' => '◻ All edges'];

/** A zone's fade as stored ("left:40" = fade over 40 % of the width from the left edge), or ['', 0] for none. */
function zone_fade(string $v): array
{
    [$edge, $size] = array_pad(explode(':', $v, 2), 2, '');
    if ($edge === '' || !isset(PP_ZONE_FADES[$edge])) {
        return ['', 0];
    }
    $max = in_array($edge, ['x', 'y', 'all'], true) ? 50 : 100;
    return [$edge, max(5, min($max, (int)$size ?: 40))];
}
// What a zone does when an item's duration runs out: go on to the next item, or stop there.
const PP_AFTER = ['repeat' => 'Repeat', 'fadeout' => 'Fade out', 'exit' => 'Exit', 'hold' => 'Hold'];
const PP_COMMANDS = ['reload' => 'Reload player', 'sync' => 'Sync now', 'reboot' => 'Reboot device', 'screenshot' => 'Take screenshot', 'update' => 'Update client'];

const PP_MIME = [
    'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
    'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
    'json' => 'application/json', 'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml', 'csv' => 'text/csv',
    'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon',
    'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg', 'mov' => 'video/quicktime',
    'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
    'pdf' => 'application/pdf',
];
const PP_IMAGE_EXT = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'bmp', 'svg'];
const PP_VIDEO_EXT = ['mp4', 'm4v', 'webm', 'ogv', 'mov'];
const PP_HTML_EXT = ['html', 'htm'];

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function url(array $params = []): string
{
    return 'index.php' . ($params ? '?' . http_build_query($params) : '');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function now(): int
{
    return time();
}

function random_token(int $bytes = 24): string
{
    return bin2hex(random_bytes($bytes));
}

function random_code(int $len = 6): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $out;
}

function json_out($data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Public URL of the PiPusher server directory, e.g. https://example.com/pipusher/ */
function server_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}

/**
 * Client packages bundled with the server (downloads/, filled by build.ps1), keyed by download.php?file=<key>.
 * In a development checkout without downloads/, the packages in ../dist are used. Missing packages have no 'path'.
 */
function client_downloads(): array
{
    $list = [
        'pi' => ['label' => 'Raspberry Pi / Linux', 'pattern' => 'pipusher-client-%s.tar.gz'],
        'windows' => ['label' => 'Windows 10/11', 'pattern' => 'pipusher-client-windows-%s.zip'],
        'windows7' => ['label' => 'Windows 7/8/8.1', 'pattern' => 'pipusher-client-windows7-8-%s.zip'],
    ];
    $dirs = [PP_ROOT . '/downloads', dirname(PP_ROOT) . '/dist'];
    foreach ($list as $key => $d) {
        foreach ($dirs as $dir) {
            $path = $dir . '/' . sprintf($d['pattern'], PP_VERSION);
            if (is_file($path)) {
                $list[$key] += ['path' => $path, 'name' => basename($path), 'size' => filesize($path)];
                break;
            }
        }
    }
    return $list;
}

/**
 * Which client package (client_downloads() key) a device gets for the "update" command. Windows clients
 * built with Go 1.20 (Windows 7/8.1, 32-bit) stay on the Windows 7/8 package.
 */
function client_package_for(string $os, string $arch, string $goVersion): string
{
    if ($os === 'linux') {
        return 'pi';
    }
    if ($os === 'windows') {
        return $arch === '386' || str_starts_with($goVersion, 'go1.20') ? 'windows7' : 'windows';
    }
    return '';
}

/** Download link for a client package; includes the registration key so devices can fetch it without logging in. */
function client_download_url(string $file, bool $withKey = true): string
{
    $key = (string)setting('registration_key', '');
    return server_base_url() . 'download.php?file=' . $file . ($withKey && $key !== '' ? '&key=' . rawurlencode($key) : '');
}

function poll_interval(): int
{
    return max(10, (int)setting('poll_interval', '60'));
}

/** Adds a remote command to a device's queue (delivered and cleared on its next sync). */
function queue_command(int $deviceId, string $cmd): void
{
    $row = q1('SELECT command FROM devices WHERE id = ?', [$deviceId]);
    $cmds = array_filter(explode(',', (string)($row['command'] ?? '')));
    if (!in_array($cmd, $cmds, true)) {
        $cmds[] = $cmd;
    }
    x('UPDATE devices SET command = ? WHERE id = ?', [implode(',', $cmds), $deviceId]);
}

function screenshot_path(int $deviceId): string
{
    return PP_SCREENS . '/' . $deviceId . '.jpg';
}

function layout_preview_path(int $layoutId): string
{
    return PP_PREVIEWS . '/' . $layoutId . '.jpg';
}

/** Settings: screens take a preview screenshot of a layout the first time they play it (and after it changes). */
function layout_previews_enabled(): bool
{
    return setting('layout_previews', '1') === '1';
}

/** Seconds a layout must be on screen before its preview is taken (Settings), so it can load. */
function layout_preview_delay(): int
{
    return max(1, min(600, (int)setting('layout_preview_delay', '8')));
}

/** Minutes the player may stop before a screen restarts its kiosk browser (Settings); 0 = never. */
function browser_restart_minutes(): int
{
    $m = (int)setting('browser_restart', '5');
    return $m <= 0 ? 0 : max(2, min(1440, $m));
}

function is_hhmm(string $t): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

/**
 * Reads a time picked with time_select(): "HH:MM", or the special value chosen in the hour list
 * (e.g. '' = off, 'off'). Null when the post holds neither.
 */
function posted_time(string $name, array $special): ?string
{
    $h = (string)($_POST[$name . '_h'] ?? '');
    if (in_array($h, array_map('strval', array_keys($special)), true)) {
        return $h;
    }
    if (!ctype_digit($h) || (int)$h > 23) {
        return null;
    }
    return sprintf('%02d:%02d', (int)$h, max(0, min(59, (int)($_POST[$name . '_m'] ?? 0))));
}

/** Settings: time of day ("HH:MM", screen's clock) at which every player reloads itself; '' = off. */
function daily_reload_time(): string
{
    $t = (string)setting('daily_reload', '');
    return is_hhmm($t) ? $t : '';
}

/** Settings: how the console shows times of day: '' = the browser's own format, '12' (AM/PM) or '24'. */
function time_format(): string
{
    $f = (string)setting('time_format', '');
    return in_array($f, ['12', '24'], true) ? $f : '';
}

/** Settings: how the console shows dates: '' = the browser's own order, 'dmy', 'mdy' or 'ymd'. */
function console_date_format(): string
{
    $f = (string)setting('date_format', '');
    return in_array($f, ['dmy', 'mdy', 'ymd'], true) ? $f : '';
}

/** A date ("YYYY-MM-DD") in the Settings date format; without the year when $withYear is false. */
function format_date(string $ymd, bool $withYear = true): string
{
    $ts = strtotime($ymd);
    return match (console_date_format()) {
        'mdy' => date($withYear ? 'M j, Y' : 'M j', $ts),
        'ymd' => date($withYear ? 'Y-m-d' : 'm-d', $ts),
        default => date($withYear ? 'j M Y' : 'j M', $ts),
    };
}

/** Reads a date picked with date_select(): "YYYY-MM-DD", '' when left empty, null when invalid. */
function posted_date(string $name): ?string
{
    [$d, $m, $y] = array_map(fn($k) => (int)($_POST[$name . '_' . $k] ?? 0), ['d', 'm', 'y']);
    if (!$d && !$m) {
        return '';
    }
    $y = $y ?: (int)date('Y');
    return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
}

/** The daily reload time a screen uses: its own (devices.reload_at), or the Settings time; '' = off. */
function screen_reload_time(array $d): string
{
    $own = (string)($d['reload_at'] ?? '');
    return $own === 'off' ? '' : (is_hhmm($own) ? $own : daily_reload_time());
}

// Preview sizes offered for a screen (devices.preview_res); any other "WxH" can be typed in.
const PP_PREVIEW_SIZES = [
    '1920x1080' => '1920 × 1080 (1080p, Full HD)',
    '1280x720' => '1280 × 720 (720p)',
    '3840x2160' => '3840 × 2160 (4K)',
    '1366x768' => '1366 × 768 (HD ready)',
    '1080x1920' => '1080 × 1920 (portrait 1080p)',
    '720x1280' => '720 × 1280 (portrait 720p)',
    '1024x768' => '1024 × 768 (4:3)',
];

/**
 * A resolution typed as "1920x1080", "1080 × 720", "1080p", "720p" or "4K", as "WxH"; null if it is none of these
 * or outside 160..7680 pixels.
 */
function parse_resolution(string $v): ?string
{
    $v = strtolower(str_replace([' ', '×', '*'], ['', 'x', 'x'], trim($v)));
    $named = ['4k' => '3840x2160', 'uhd' => '3840x2160', '2160p' => '3840x2160', '1440p' => '2560x1440', '1080p' => '1920x1080',
        'fullhd' => '1920x1080', 'fhd' => '1920x1080', '720p' => '1280x720', 'hd' => '1280x720'];
    $v = $named[$v] ?? $v;
    if (!preg_match('/^(\d{3,4})x(\d{3,4})$/', $v, $m)) {
        return null;
    }
    [$w, $h] = [(int)$m[1], (int)$m[2]];
    return $w >= 160 && $h >= 160 && $w <= 7680 && $h <= 7680 ? "{$w}x{$h}" : null;
}

/** The resolution a screen reports (from its last sync), as "WxH", or null. */
function screen_resolution(array $d): ?string
{
    $info = json_decode((string)($d['info'] ?? ''), true) ?: [];
    return parse_resolution((string)($info['screen'] ?? ''));
}

/** The size a screen's preview is shown at, as [width, height] in pixels, or null for the browser window. */
function preview_size(array $d): ?array
{
    $res = (string)($d['preview_res'] ?? '');
    $res = $res === 'screen' ? screen_resolution($d) : parse_resolution($res);
    return $res === null ? null : array_map('intval', explode('x', $res));
}

/** Screenshot interval in seconds (0 = only on demand). Stored in minutes. */
function screenshot_interval(): int
{
    return max(0, (int)setting('screenshot_interval', '10')) * 60;
}

function device_online(array $device): bool
{
    return $device['last_seen'] && (now() - (int)$device['last_seen']) <= poll_interval() * 3 + 15;
}

/** Largest upload PHP accepts in bytes: the smaller of upload_max_filesize and post_max_size (0 = no limit). */
function min_ini_bytes(): int
{
    $bytes = function (string $v): int {
        $n = (int)$v;
        return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
    };
    $limits = array_filter([$bytes((string)ini_get('upload_max_filesize')), $bytes((string)ini_get('post_max_size'))]);
    return $limits ? min($limits) : 0;
}

/**
 * Cookies for a web page (URL media) as [['name' => …, 'value' => …], …], from "name=value" lines or a pasted
 * Cookie header ("a=1; b=2"). Set-Cookie attributes (Path, Domain, Expires, Secure…) are dropped; a repeated name
 * keeps its last value.
 */
function parse_cookies(string $s): array
{
    $cookies = [];
    foreach (preg_split('/[\r\n;]+/', $s) as $part) {
        $part = trim($part);
        if (!str_contains($part, '=')) {
            continue;
        }
        [$name, $value] = array_map('trim', explode('=', $part, 2));
        if (!preg_match('/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]{1,200}$/', $name)
            || preg_match('/^(path|domain|expires|max-age|samesite|secure|httponly|priority|partitioned)$/i', $name)) {
            continue;
        }
        $cookies[$name] = substr(preg_replace('/[\x00-\x1f\x7f]/', '', $value), 0, 4000);
    }
    return array_map(fn($n, $v) => ['name' => (string)$n, 'value' => $v], array_keys($cookies), $cookies);
}

/**
 * Local storage entries for a web page (URL media) as [['name' => …, 'value' => …], …], from "name=value" lines.
 * The value is everything after the first "=" (it may hold JSON); a repeated name keeps its last value.
 */
function parse_storage(string $s): array
{
    $items = [];
    foreach (preg_split('/\r\n|\r|\n/', $s) as $line) {
        if (!str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        if ($name === '' || strlen($name) > 200) {
            continue;
        }
        $items[$name] = substr(preg_replace('/[\x00-\x1f\x7f]/', '', trim($value)), 0, 16000);
    }
    return array_map(fn($n, $v) => ['name' => (string)$n, 'value' => $v], array_keys($items), $items);
}

/**
 * A playlist entry's frequency: "t60" / "T60" (seconds; "t5m", "t1h" also work) = when that long has passed since it
 * last played, "f10" / "F10" or "%10" = every 10th time its turn comes, "50%" = that share of its turns. Returns
 * ['t' => seconds], ['n' => every nth] or ['p' => percent], [] for empty (every time), or null when it can't be read.
 */
function parse_frequency(string $s): ?array
{
    $s = strtolower(str_replace(' ', '', trim($s)));
    if ($s === '') {
        return [];
    }
    if (preg_match('/^t(\d+)([smh]?)$/', $s, $m)) {
        $secs = (int)$m[1] * ['' => 1, 's' => 1, 'm' => 60, 'h' => 3600][$m[2]];
        return $secs >= 1 && $secs <= 7 * 86400 ? ['t' => $secs] : null;
    }
    if (preg_match('/^[%f](\d+)$/', $s, $m)) {
        return (int)$m[1] >= 1 && (int)$m[1] <= 10000 ? ['n' => (int)$m[1]] : null;
    }
    if (preg_match('/^(\d+(?:[.,]\d+)?)%$/', $s, $m)) {
        $p = (float)str_replace(',', '.', $m[1]);
        return $p > 0 && $p <= 100 ? ['p' => $p] : null;
    }
    return null;
}

/** The stored form of a parsed frequency: "t60", "f10" (or "%10", as $typed was written), "50%" or "". */
function format_frequency(array $f, string $typed = ''): string
{
    return isset($f['t']) ? 't' . $f['t'] : (isset($f['n']) ? (stripos(ltrim($typed), 'f') === 0 ? 'f' : '%') . $f['n'] : (isset($f['p']) ? $f['p'] . '%' : ''));
}

/** A frequency for people, e.g. "every 60 s", "every 10th time", "50% of the time"; '' for every time. */
function describe_frequency(string $s): string
{
    $f = parse_frequency($s) ?? [];
    if (isset($f['t'])) {
        $t = $f['t'];
        $span = $t % 3600 === 0 ? ($t / 3600) . ' h' : ($t % 60 === 0 ? ($t / 60) . ' min' : $t . ' s');
        return 'every ' . $span;
    }
    if (isset($f['n'])) {
        $n = $f['n'];
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
        return $n === 1 ? 'every time' : 'every ' . $n . $suffix . ' time';
    }
    return isset($f['p']) ? $f['p'] . '% of the time' : '';
}

function human_size(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $v = (float)$bytes;
    while ($v >= 1024 && $i < count($units) - 1) {
        $v /= 1024;
        $i++;
    }
    return ($i ? number_format($v, 1) : (string)$bytes) . ' ' . $units[$i];
}

function time_ago(?int $ts): string
{
    if (!$ts) {
        return 'never';
    }
    $d = now() - $ts;
    if ($d < 60) return $d . 's ago';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    return floor($d / 86400) . 'd ago';
}

function mime_for(string $path): string
{
    return PP_MIME[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
}

/** Streams a file with HTTP Range support (needed for video seeking in browsers). */
function send_file(string $abs): never
{
    $size = filesize($abs);
    $start = 0;
    $end = $size - 1;
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: ' . mime_for($abs));
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, no-cache');
    header('X-Content-Type-Options: nosniff');
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] !== '') {
            $start = max(0, $size - (int)$m[2]);
        } else {
            $start = (int)$m[1];
            if ($m[2] !== '') {
                $end = min((int)$m[2], $size - 1);
            }
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        exit;
    }
    $fh = fopen($abs, 'rb');
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh)) {
        $chunk = fread($fh, (int)min(1 << 16, $left));
        echo $chunk;
        flush();
        $left -= strlen($chunk);
    }
    fclose($fh);
    exit;
}

// ---------------------------------------------------------------- session / auth

function start_session(): void
{
    global $ppConfig;
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name($ppConfig['session_name']);
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

const PP_ROLES = [
    'admin' => 'Administrator – full control',
    'playlist' => 'Playlist editor – add, remove and edit layouts in playlists',
];

/** The logged-in user (re-read every request, so role changes and deletions apply at once). */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $id = (int)($_SESSION['user_id'] ?? 0);
        $user = $id ? q1('SELECT * FROM users WHERE id = ?', [$id]) : null;
    }
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    x('UPDATE users SET last_login = ? WHERE id = ?', [now(), $user['id']]);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect(url(['p' => 'login']));
    }
}

/** Ids of the playlists the current user may edit, or null for "all". */
function allowed_playlist_ids(): ?array
{
    $user = current_user();
    if (!$user || $user['role'] === 'admin' || (int)$user['all_playlists'] === 1) {
        return null;
    }
    return array_map('intval', array_column(q('SELECT playlist_id FROM user_playlists WHERE user_id = ?', [(int)$user['id']]), 'playlist_id'));
}

function can_edit_playlist(int $playlistId): bool
{
    if (!is_logged_in()) {
        return false;
    }
    $ids = allowed_playlist_ids();
    return $ids === null || in_array($playlistId, $ids, true);
}

function deny(string $msg = 'You do not have access to this page.'): never
{
    http_response_code(403);
    page_header('No access');
    echo '<div class="card empty"><h2>No access</h2><p>' . h($msg) . '</p><p><a class="btn" href="' . url() . '">Back</a></p></div>';
    page_footer();
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_token(16);
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        log_warning('Form sent with an invalid token (expired session or cross-site request)', ['url' => $_SERVER['REQUEST_URI'] ?? '']);
        http_response_code(400);
        exit('Invalid form token. Go back, reload the page and try again.');
    }
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------- media folders

/** All folders keyed by id, each with its full "path" (e.g. "Events / Christmas"). */
function media_folders(): array
{
    static $folders = null;
    if ($folders !== null) {
        return $folders;
    }
    $folders = [];
    foreach (q('SELECT * FROM media_folders ORDER BY name COLLATE NOCASE') as $f) {
        $folders[(int)$f['id']] = $f;
    }
    foreach ($folders as $id => $f) {
        $names = [];
        $seen = [];
        for ($cur = $f; $cur && !isset($seen[$cur['id']]); $cur = $folders[(int)$cur['parent_id']] ?? null) {
            $seen[$cur['id']] = true;
            array_unshift($names, $cur['name']);
        }
        $folders[$id]['path'] = implode(' / ', $names);
    }
    uasort($folders, fn($a, $b) => strnatcasecmp($a['path'], $b['path']));
    return $folders;
}

/** Ids of a folder and all folders below it. */
function folder_descendants(int $folderId): array
{
    $ids = [$folderId];
    for ($i = 0; $i < count($ids); $i++) {
        foreach (media_folders() as $f) {
            if ((int)$f['parent_id'] === $ids[$i]) {
                $ids[] = (int)$f['id'];
            }
        }
    }
    return $ids;
}

/** <option>s for picking a folder ("" = top level); $exclude hides a folder and its sub-folders. */
function folder_options(?int $selected, ?int $exclude = null): string
{
    $skip = $exclude ? folder_descendants($exclude) : [];
    $out = '<option value="">Media (top level)</option>';
    foreach (media_folders() as $id => $f) {
        if (!in_array($id, $skip, true)) {
            $out .= '<option value="' . $id . '"' . ($selected === $id ? ' selected' : '') . '>📁 ' . h($f['path']) . '</option>';
        }
    }
    return $out;
}

function valid_folder_id($value): ?int
{
    $id = (int)$value;
    return $id && isset(media_folders()[$id]) ? $id : null;
}

// ---------------------------------------------------------------- media storage

function media_dir(int $mediaId): string
{
    return PP_MEDIA . '/' . $mediaId;
}

/** Normalises a relative path inside a media bundle; returns null for anything unsafe. */
function safe_rel_path(string $path): ?string
{
    $path = str_replace('\\', '/', $path);
    $parts = [];
    foreach (explode('/', $path) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..' || str_contains($seg, "\0") || preg_match('/^[a-zA-Z]:$/', $seg)) {
            return null;
        }
        $parts[] = $seg;
    }
    return $parts ? implode('/', $parts) : null;
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

/** Re-scans a media directory and rewrites its media_files rows (paths, sizes, hashes). */
function reindex_media(int $mediaId): void
{
    $dir = media_dir($mediaId);
    $files = [];
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
                $files[$rel] = $f->getPathname();
            }
        }
    }
    ksort($files);
    $pdo = db();
    $pdo->beginTransaction();
    x('DELETE FROM media_files WHERE media_id = ?', [$mediaId]);
    $total = 0;
    foreach ($files as $rel => $abs) {
        $size = filesize($abs);
        $total += $size;
        x('INSERT INTO media_files (media_id, path, size, sha256) VALUES (?, ?, ?, ?)',
            [$mediaId, $rel, $size, hash_file('sha256', $abs)]);
    }
    x('UPDATE media SET size = ?, updated_at = ? WHERE id = ?', [$total, now(), $mediaId]);
    $pdo->commit();
}

function create_media(string $name, string $type, ?string $entry = null, ?string $url = null, bool $editable = false, ?int $folderId = null): int
{
    x('INSERT INTO media (name, type, entry, url, editable, folder_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$name, $type, $entry, $url, $editable ? 1 : 0, $folderId, now(), now()]);
    return last_id();
}

function create_html_media(string $name, string $html, ?int $folderId = null): int
{
    $id = create_media($name, 'html', 'index.html', null, true, $folderId);
    mkdir(media_dir($id), 0775, true);
    file_put_contents(media_dir($id) . '/index.html', $html);
    reindex_media($id);
    return $id;
}

function delete_media(int $id): void
{
    x('DELETE FROM media WHERE id = ?', [$id]);
    rrmdir(media_dir($id));
}

/**
 * Stores one uploaded file as a new media item. Returns [media id, error message].
 * ZIP files become HTML bundles (entry: index.html or the first .html file found).
 */
function import_upload(string $tmp, string $origName, ?int $folderId = null): array
{
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $base = pathinfo($origName, PATHINFO_FILENAME);
    if (in_array($ext, PP_IMAGE_EXT, true) || in_array($ext, PP_VIDEO_EXT, true) || in_array($ext, PP_HTML_EXT, true)) {
        $type = in_array($ext, PP_IMAGE_EXT, true) ? 'image' : (in_array($ext, PP_VIDEO_EXT, true) ? 'video' : 'html');
        $fileName = $type === 'html' ? 'index.html' : 'file.' . $ext;
        $id = create_media($base, $type, $fileName, null, $type === 'html', $folderId);
        mkdir(media_dir($id), 0775, true);
        if (!move_uploaded_file($tmp, media_dir($id) . '/' . $fileName) && !rename($tmp, media_dir($id) . '/' . $fileName)) {
            delete_media($id);
            return [null, "Could not store $origName"];
        }
        reindex_media($id);
        return [$id, null];
    }
    if ($ext === 'zip') {
        if (!class_exists('ZipArchive')) {
            return [null, 'ZIP upload requires the PHP zip extension'];
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            return [null, "$origName is not a valid ZIP file"];
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (str_ends_with($n, '/') || str_starts_with($n, '__MACOSX/')) {
                continue;
            }
            $safe = safe_rel_path($n);
            if ($safe === null) {
                $zip->close();
                return [null, "$origName contains an unsafe path: $n"];
            }
            $names[$i] = $safe;
        }
        // Strip a single common top-level folder ("site/index.html" -> "index.html").
        $tops = array_unique(array_map(fn($n) => explode('/', $n)[0], $names));
        if (count($tops) === 1 && count(array_filter($names, fn($n) => !str_contains($n, '/'))) === 0) {
            $prefix = reset($tops) . '/';
            $names = array_map(fn($n) => substr($n, strlen($prefix)), $names);
        }
        $entry = in_array('index.html', $names, true) ? 'index.html' : null;
        if ($entry === null) {
            foreach ($names as $n) {
                if (in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), PP_HTML_EXT, true)) {
                    $entry = $n;
                    break;
                }
            }
        }
        if ($entry === null) {
            $zip->close();
            return [null, "$origName does not contain an HTML page"];
        }
        $id = create_media($base, 'html', $entry, null, false, $folderId);
        $dir = media_dir($id);
        foreach ($names as $i => $n) {
            $dest = $dir . '/' . $n;
            if (!is_dir(dirname($dest))) {
                mkdir(dirname($dest), 0775, true);
            }
            file_put_contents($dest, $zip->getFromIndex($i));
        }
        $zip->close();
        reindex_media($id);
        return [$id, null];
    }
    return [null, "Unsupported file type: $origName"];
}
