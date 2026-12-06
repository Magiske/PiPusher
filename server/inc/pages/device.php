<?php
$id = (int)($_GET['id'] ?? 0);
$device = q1('SELECT * FROM devices WHERE id = ?', [$id]);
if (!$device) {
    flash('Screen not found.', 'error');
    redirect(url());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = $_POST['do'] ?? '';
    if ($do === 'save') {
        [$layout, $playlist] = parse_content_ref($_POST['content'] ?? '');
        $status = ($_POST['status'] ?? '') === 'approved' ? 'approved' : 'pending';
        $group = (int)($_POST['group_id'] ?? 0);
        $group = isset(screen_groups()[$group]) ? $group : null;
        $useGroup = $group && ($_POST['source'] ?? 'group') === 'group' ? 1 : 0;
        x('UPDATE devices SET name = ?, layout_id = ?, playlist_id = ?, group_id = ?, use_group_content = ?, status = ? WHERE id = ?',
            [trim((string)$_POST['name']) ?: $device['name'], $layout, $playlist, $group, $useGroup, $status, $id]);
        // Preview size: the browser window, the screen's own resolution, a listed size or one typed in ("1080x720").
        $pv = (string)($_POST['preview_res'] ?? '');
        if ($pv === 'custom') {
            $pv = parse_resolution((string)($_POST['preview_custom'] ?? ''));
            if ($pv === null) {
                flash('The preview size must be like 1920x1080, 1080x720 or 1080p – preview size not changed.', 'error');
            }
        } elseif ($pv !== '' && $pv !== 'screen') {
            $pv = parse_resolution($pv);
        }
        if ($pv !== null) {
            x('UPDATE devices SET preview_res = ? WHERE id = ?', [$pv, $id]);
        }
        x('UPDATE devices SET offline_dot = ? WHERE id = ?', [($_POST['offline_dot'] ?? '') === '1' ? 1 : 0, $id]);
        log_info('Screen saved', ['device' => log_device($device), 'status' => $status, 'content' => $_POST['content'] ?? '', 'group' => $group]);
        flash('Screen saved. It picks up the change on its next sync.');
    } elseif ($do === 'command' && isset(PP_COMMANDS[$_POST['command'] ?? '']) && (!is_web_screen($device) || $_POST['command'] === 'reload')) {
        queue_command($id, $_POST['command']);
        log_info('Command queued: ' . $_POST['command'], ['device' => log_device($device)]);
        if ($_POST['command'] !== 'screenshot') {
            flash('"' . PP_COMMANDS[$_POST['command']] . '" queued; it runs on the next sync.');
        }
    } elseif ($do === 'frame') {
        // The picture's position and size in % of the display (x/y negative = past the left/top edge).
        $num = fn($k, $def, $min, $max) => ($v = str_replace(',', '.', trim((string)($_POST[$k] ?? '')))) === '' || !is_numeric($v)
            ? $def : max($min, min($max, round((float)$v, 2)));
        $frame = [$num('frame_x', 0, -100, 100), $num('frame_y', 0, -100, 100), $num('frame_w', 100, 10, 200), $num('frame_h', 100, 10, 200)];
        $orientation = isset(PP_ORIENTATIONS[$_POST['orientation'] ?? '']) ? (string)$_POST['orientation'] : 'landscape';
        $force = ($_POST['force_orientation'] ?? '') === '1' ? 1 : 0;
        x('UPDATE devices SET frame_x = ?, frame_y = ?, frame_w = ?, frame_h = ?, orientation = ?, force_orientation = ? WHERE id = ?',
            [...$frame, $orientation, $force, $id]);
        log_info('Screen alignment saved', ['device' => log_device($device), 'frame' => implode('/', $frame),
            'orientation' => $orientation . ($force ? ' (forced)' : '')]);
        flash('Screen alignment saved; the screen picks it up on its next sync.');
    } elseif ($do === 'reload_at') {
        $mode = (string)($_POST['reload_mode'] ?? '');
        $at = $mode === 'own' ? posted_time('reload_at', []) : (in_array($mode, ['', 'off'], true) ? $mode : null);
        if ($at !== null) {
            x('UPDATE devices SET reload_at = ? WHERE id = ?', [$at, $id]);
            flash('Daily reload saved; the screen picks it up on its next sync.');
        }
    } elseif ($do === 'notify') {
        $on = ($_POST['notify'] ?? '') === '1' ? 1 : 0;
        x('UPDATE devices SET notify = ? WHERE id = ?', [$on, $id]);
        if (!$on) {
            x('DELETE FROM alerts WHERE device_id = ?', [$id]);
        }
        log_info('Notifications for the screen turned ' . ($on ? 'on' : 'off'), ['device' => log_device($device)]);
        flash($on ? 'Notifications on for this screen.' : 'This screen is left out of notifications.');
    } elseif ($do === 'mute') {
        $muted = ($_POST['muted'] ?? '') === '1' ? 1 : 0;
        x('UPDATE devices SET muted = ? WHERE id = ?', [$muted, $id]);
        flash($muted ? 'Sound muted; the screen goes quiet on its next sync.' : 'Sound on; the screen plays sound again from its next sync.');
    } elseif ($do === 'new_link' && is_web_screen($device)) {
        x('UPDATE devices SET web_token = ? WHERE id = ?', [random_token(16), $id]);
        log_info('New web screen link created', ['device' => log_device($device)]);
        flash('New link created. The old link no longer works; open the new one on the screen.');
    } elseif ($do === 'delete') {
        x('DELETE FROM devices WHERE id = ?', [$id]);
        log_info('Screen removed', ['device' => log_device($device)]);
        @unlink(screenshot_path($id));
        flash(is_web_screen($device) ? 'Web screen removed. Its link no longer works.'
            : 'Screen removed. If it is still running it registers again as a new pending screen.');
        redirect(url());
    }
    redirect(url(['p' => 'device', 'id' => $id]));
}

$info = json_decode((string)$device['info'], true) ?: [];
$pending = array_filter(explode(',', (string)$device['command']));
$hasShot = $device['screenshot_at'] && is_file(screenshot_path($id));
$web = is_web_screen($device);
// Browsers can only be told to reload; reboot, screenshots and sync are Pi agent features.
$commands = $web ? ['reload' => PP_COMMANDS['reload']] : PP_COMMANDS;
page_header($device['name'], 'devices');
?>
<div class="page-head" data-device="<?= $id ?>" data-status="<?= h($device['status']) ?>">
  <h1><span class="dot <?= device_online($device) ? 'dot-on' : 'dot-off' ?>"></span> <?= h($device['name']) ?></h1>
  <?php [$effLayout, $effPlaylist, $effSource] = effective_content($device); if ($effLayout || $effPlaylist): ?>
    <?php $pvSize = preview_size($device); ?>
    <a class="btn" target="_blank" href="preview.php?device=<?= $id ?>">Preview<?= $pvSize ? ' <span class="muted small">' . $pvSize[0] . ' × ' . $pvSize[1] . '</span>' : '' ?> ↗</a>
  <?php endif; ?>
</div>

<?php if ($web): ?>
<div class="card">
  <div class="page-head">
    <h2>🌐 Web player link</h2>
    <?= post_button(['do' => 'new_link'], 'New link', 'btn btn-sm', 'Create a new link? The current link stops working.') ?>
  </div>
  <p>Open this link in a browser on the screen (full screen: F11 or the browser's kiosk mode). No login needed.</p>
  <pre><a href="<?= h(web_screen_url($device)) ?>" target="_blank"><?= h(web_screen_url($device)) ?></a></pre>
  <p class="muted small">Keep the link private: anyone with it can see this screen's content. Plays straight from the server, so the
    browser needs the network all the time. Content changes and the reload command arrive within <?= poll_interval() ?> s.</p>
</div>
<?php else: ?>
<div class="card">
  <div class="page-head">
    <h2>Screenshot</h2>
    <?= post_button(['do' => 'command', 'command' => 'screenshot'], in_array('screenshot', $pending, true) ? 'Screenshot requested…' : 'Take screenshot now', 'btn btn-sm') ?>
  </div>
  <div class="screenshot" id="screenshot" data-id="<?= $id ?>" data-at="<?= (int)$device['screenshot_at'] ?>"
       data-waiting="<?= in_array('screenshot', $pending, true) ? '1' : '0' ?>">
    <?php if ($hasShot): ?>
      <a href="screenshot.php?id=<?= $id ?>&amp;t=<?= (int)$device['screenshot_at'] ?>" target="_blank"><img src="screenshot.php?id=<?= $id ?>&amp;t=<?= (int)$device['screenshot_at'] ?>" alt="Screenshot of <?= h($device['name']) ?>"></a>
    <?php else: ?>
      <div class="screenshot-empty muted">No screenshot yet</div>
    <?php endif; ?>
  </div>
  <p class="muted small" id="screenshot-info">
    <?= $hasShot ? 'Taken ' . h(date('Y-m-d H:i:s', (int)$device['screenshot_at'])) . ' (' . h(time_ago((int)$device['screenshot_at'])) . ')' : '' ?>
    <?= in_array('screenshot', $pending, true) ? ' · New screenshot requested; it arrives after the next sync (within ' . poll_interval() . ' s).' : '' ?>
    <?php if (!empty($info['screenshot_error'])): ?><br><span class="text-error">Last screenshot failed: <?= h($info['screenshot_error']) ?></span><?php endif; ?>
  </p>
</div>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <h2>Settings</h2>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="do" value="save">
      <label>Name <input name="name" value="<?= h($device['name']) ?>" maxlength="80" required></label>
      <label>Group <select name="group_id" data-group-select><?= select_options(['' => '— no group —'] + array_map(fn($g) => $g['name'], screen_groups()), $device['group_id'] ?? '') ?></select></label>
      <fieldset class="access" data-source-box <?= $device['group_id'] ? '' : 'hidden' ?>>
        <legend>Content</legend>
        <label class="check"><input type="radio" name="source" value="group" <?= (int)$device['use_group_content'] === 1 ? 'checked' : '' ?>> Follow the group
          <?php if ($device['group_id'] && isset(screen_groups()[(int)$device['group_id']])): $g = screen_groups()[(int)$device['group_id']]; ?>
            <span class="muted small">(<?= content_label($g['layout_id'] ? (int)$g['layout_id'] : null, $g['playlist_id'] ? (int)$g['playlist_id'] : null) ?>)</span>
          <?php endif; ?></label>
        <label class="check"><input type="radio" name="source" value="own" <?= (int)$device['use_group_content'] === 1 ? '' : 'checked' ?>> Use this screen's own content (below)</label>
      </fieldset>
      <label><span data-own-label><?= $device['group_id'] ? 'Own content' : 'Shows' ?></span> <select name="content"><?= content_options(
          $device['layout_id'] ? (int)$device['layout_id'] : null,
          $device['playlist_id'] ? (int)$device['playlist_id'] : null) ?></select>
        <span class="muted small">A playlist rotates layouts by its schedule; a single layout plays permanently.</span></label>
      <label>Status <select name="status"><?= select_options(['approved' => 'Approved', 'pending' => 'Pending (not allowed to play)'], $device['status']) ?></select></label>
      <?php
      $pvRes = (string)$device['preview_res'];
      $reported = screen_resolution($device);
      $pvChoices = ['' => 'Fill the browser window',
          'screen' => 'Same as the screen' . ($reported ? ' (' . str_replace('x', ' × ', $reported) . ')' : ' (not reported yet)')]
          + PP_PREVIEW_SIZES + ['custom' => 'Other size…'];
      $pvSel = isset($pvChoices[$pvRes]) ? $pvRes : 'custom';
      ?>
      <label>Preview size
        <select name="preview_res" data-preview-res><?= select_options($pvChoices, $pvSel) ?></select>
        <input name="preview_custom" value="<?= $pvSel === 'custom' ? h($pvRes) : '' ?>" placeholder="e.g. 1080x720 or 1080p" data-preview-custom<?= $pvSel === 'custom' ? '' : ' hidden' ?>>
        <span class="muted small">The Preview button shows this screen's content at this size, scaled to fit your
          window, so it has the same shape and text sizes as on the screen.</span></label>
      <?php $dotGroup = group_offline_dot($device); ?>
      <?php if ($dotGroup !== ''): ?>
        <input type="hidden" name="offline_dot" value="<?= $device['offline_dot'] ? '1' : '0' ?>">
        <label class="check"><input type="checkbox" disabled<?= $dotGroup === 'on' ? ' checked' : '' ?>>
          Show a small red dot when offline</label>
        <span class="muted small"><?= $dotGroup === 'on' ? 'On' : 'Off' ?>, set by the group
          <a href="<?= url(['p' => 'group', 'id' => $device['group_id']]) ?>"><?= h(screen_groups()[(int)$device['group_id']]['name']) ?></a>
          for all its screens.</span>
      <?php else: ?>
      <label class="check"><input type="checkbox" name="offline_dot" value="1"<?= $device['offline_dot'] ? ' checked' : '' ?>>
        Show a small red dot when offline</label>
      <?php endif; ?>
      <span class="muted small">A red dot in the top-right corner of the screen while it runs offline (cannot reach the
        server and plays what it has saved). Needs screen client 1.56.0 or newer (web screens: right away).</span>
      <button class="btn btn-primary">Save</button>
    </form>
  </div>

  <div class="card">
    <h2>Status</h2>
    <dl class="kv">
      <dt>Code</dt><dd><code><?= h($device['code']) ?></code></dd>
      <dt>State</dt><dd><span data-live="state" data-device-ref="<?= $id ?>"><?= device_online($device) ? 'Online' : 'Offline' ?></span>, last seen <span data-live="last_seen" data-device-ref="<?= $id ?>"><?= h(time_ago($device['last_seen'] ? (int)$device['last_seen'] : null)) ?></span></dd>
      <dt>Shows</dt><dd><?= content_label($effLayout, $effPlaylist) ?><?= $effSource === 'group'
          ? ' <span class="muted small">via group <a href="' . url(['p' => 'group', 'id' => $device['group_id']]) . '">' . h(screen_groups()[(int)$device['group_id']]['name']) . '</a></span>' : '' ?></dd>
      <?php if (!empty($info['playing_layout'])): ?><dt>Now showing</dt><dd><?= h($info['playing_layout']) ?></dd><?php endif; ?>
      <?php if ($web): ?>
      <dt>Type</dt><dd>Web screen (browser)</dd>
      <dt>IP</dt><dd><?= h($device['ip']) ?></dd>
      <?php if (!empty($info['screen'])): ?><dt>Resolution</dt><dd><?= h($info['screen']) ?></dd><?php endif; ?>
      <?php if (!empty($info['offline_cache'])): ?><dt>Offline cache</dt><dd><?= h($info['offline_cache']) ?></dd><?php endif; ?>
      <?php if (!empty($info['user_agent'])): ?><dt>Browser</dt><dd class="small"><?= h($info['user_agent']) ?></dd><?php endif; ?>
      <?php else: ?>
      <dt>Hostname</dt><dd><?= h($info['hostname'] ?? '') ?></dd>
      <dt>Local IP</dt><dd><?= h($info['local_ip'] ?? '') ?></dd>
      <dt>Public IP</dt><dd><?= h($device['ip']) ?></dd>
      <dt>Client</dt><dd><?= h(($info['client_version'] ?? '') . ' ' . ($info['os'] ?? '') . '/' . ($info['arch'] ?? '')) ?></dd>
      <?php endif; ?>
      <?php if (isset($info['model'])): ?><dt>Model</dt><dd><?= h($info['model']) ?></dd><?php endif; ?>
      <?php
      // Ages reported at the last sync, turned into points in time.
      $since = fn(string $k) => isset($info[$k]) && $device['last_seen'] ? (int)$device['last_seen'] - (int)$info[$k] : null;
      $when = fn(int $ts) => h(date(date('Y-m-d', $ts) === date('Y-m-d') ? 'H:i' : 'Y-m-d H:i', $ts) . ' (' . time_ago($ts) . ')');
      foreach (['uptime_s' => 'Booted', 'agent_uptime_s' => 'Client started', 'player_age_s' => 'Player loaded'] as $k => $label):
          if (($ts = $since($k)) !== null): ?><dt><?= $label ?></dt><dd><?= $when($ts) ?></dd><?php endif;
      endforeach; ?>
      <?php if (isset($info['cpu_temp_c'])): ?><dt>CPU temp</dt><dd><?= h($info['cpu_temp_c']) ?> °C</dd><?php endif; ?>
      <?php if (isset($info['disk_free'])): ?><dt>Disk free</dt><dd><?= h(human_size((int)$info['disk_free'])) ?><?= !empty($info['disk_total']) ? ' of ' . h(human_size((int)$info['disk_total'])) : '' ?></dd><?php endif; ?>
      <?php if (!empty($info['mem_total'])): ?><dt>Memory free</dt><dd><?= h(human_size((int)($info['mem_free'] ?? 0))) ?> of <?= h(human_size((int)$info['mem_total'])) ?></dd><?php endif; ?>
      <?php if (isset($info['cache_size'])): ?><dt>Cache</dt><dd><?= h(human_size((int)$info['cache_size'])) ?></dd><?php endif; ?>
      <?php if (!empty($info['playing_version'])): ?><dt>Content</dt><dd><code><?= h(substr($info['playing_version'], 0, 10)) ?></code></dd><?php endif; ?>
      <?php if (!empty($info['last_error'])): ?><dt>Last error</dt><dd class="text-error"><?= h($info['last_error']) ?></dd><?php endif; ?>
      <dt>Registered</dt><dd><?= h(date('Y-m-d H:i', (int)$device['created_at'])) ?></dd>
      <dt>Notifications</dt><dd><?= (int)$device['notify'] ? 'On' : 'Off' ?>
        <?= post_button(['do' => 'notify', 'notify' => (int)$device['notify'] ? '0' : '1'], (int)$device['notify'] ? 'Leave out' : 'Turn on', 'btn btn-sm') ?>
        <a class="small" href="<?= url(['p' => 'notifications']) ?>">settings</a></dd>
    </dl>
  </div>

  <div class="card">
    <h2>Remote commands</h2>
    <p class="muted">Delivered on the screen's next sync (every <?= poll_interval() ?> s).</p>
    <div class="row">
      <?php foreach ($commands as $cmd => $label): if ($cmd === 'screenshot' || $cmd === 'update') continue; ?>
        <?= post_button(['do' => 'command', 'command' => $cmd], $label, 'btn', $cmd === 'reboot' ? 'Reboot this screen?' : null) ?>
      <?php endforeach; ?>
      <?= (int)$device['muted']
          ? post_button(['do' => 'mute', 'muted' => '0'], '🔊 Unmute sound', 'btn btn-primary')
          : post_button(['do' => 'mute', 'muted' => '1'], '🔇 Mute sound', 'btn') ?>
    </div>
    <p class="muted small">Sound is <strong><?= (int)$device['muted'] ? 'muted' : 'on' ?></strong>. Muting covers videos and uploaded
      HTML content; web pages from other sites (URL media) keep their own sound.</p>
    <?php if ($pending): ?><p class="muted">Pending: <strong><?= h(implode(', ', array_map(fn($c) => PP_COMMANDS[$c] ?? $c, $pending))) ?></strong></p><?php endif; ?>
    <?php if (!$web):
        $clientVersion = (string)($info['client_version'] ?? '');
        $package = client_downloads()[client_package_for((string)($info['os'] ?? ''), (string)($info['arch'] ?? ''), (string)($info['go_version'] ?? ''))] ?? null; ?>
    <h3>Client</h3>
    <?php if ($clientVersion === PP_VERSION): ?>
      <p class="muted small">Client <?= h($clientVersion) ?>: up to date with the server.</p>
    <?php elseif ($clientVersion !== '' && version_compare($clientVersion, '1.9.0', '<')): ?>
      <p class="muted small">Client <?= h($clientVersion) ?>, server <?= h(PP_VERSION) ?>. Clients older than 1.9.0 cannot update
        themselves: install the new client on the screen once (see Settings), later updates can then be sent from here.</p>
    <?php elseif (($info['os'] ?? '') === 'android'): ?>
      <p class="muted small">Client <?= h($clientVersion ?: '?') ?>, server <?= h(PP_VERSION) ?>. Android screens (experimental) are
        updated by installing the new PiPusher app (APK) on the device; its settings and cache are kept.</p>
    <?php elseif (!$package || empty($package['path'])): ?>
      <p class="muted small">Client <?= h($clientVersion ?: '?') ?>, server <?= h(PP_VERSION) ?>. This server has no client package
        for this screen (<?= h(($info['os'] ?? '?') . '/' . ($info['arch'] ?? '?')) ?>).</p>
    <?php else: ?>
      <p class="muted small">Client <?= h($clientVersion ?: '?') ?>, server <?= h(PP_VERSION) ?>. The screen downloads
        <?= h($package['name']) ?> (<?= h(human_size((int)$package['size'])) ?>), replaces its client and restarts it; content keeps playing.</p>
      <?= post_button(['do' => 'command', 'command' => 'update'], 'Update client to ' . PP_VERSION, 'btn',
          'Update the client on this screen to ' . PP_VERSION . '?') ?>
    <?php endif; ?>
    <?php if (!empty($info['update_error'])): ?><p class="text-error small">Last update failed: <?= h($info['update_error']) ?></p><?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Screen alignment</h2>
    <?php
    preg_match('/(\d+)\s*x\s*(\d+)/', (string)($info['screen'] ?? ''), $res);
    $num = fn(string $k) => h((string)round((float)$device[$k], 1));
    ?>
    <form method="post" class="frame-editor" data-frame-editor<?= $res ? ' data-res="' . (int)$res[1] . 'x' . (int)$res[2] . '"' : '' ?>>
      <?= csrf_field() ?><input type="hidden" name="do" value="frame">
      <!-- Like the layout's zone editor: the stage is the display (dashed) with a border of 10 % around it, the
           picture is a box to drag, with a resize handle in its corner. -->
      <div class="zone-stage frame-stage" data-frame-stage style="aspect-ratio:<?= $res ? (int)$res[1] . '/' . (int)$res[2] : '16/9' ?>">
        <div class="frame-display" title="The display's edges"></div>
        <div class="zone-box frame-pic" data-frame-pic>Picture<small data-frame-size></small><div class="handle"></div></div>
      </div>
      <table class="table compact zone-table frame-table">
        <thead><tr><th title="Left edge of the picture, in % of the display (negative = past the display's left edge)">X</th>
          <th title="Top edge of the picture, in % of the display (negative = past the display's top edge)">Y</th>
          <th title="Width of the picture, in % of the display (above 100 = wider than the display)">W</th>
          <th title="Height of the picture, in % of the display (above 100 = taller than the display)">H</th></tr></thead>
        <tbody><tr>
          <?php foreach (['frame_x' => [-100, 100], 'frame_y' => [-100, 100], 'frame_w' => [10, 200], 'frame_h' => [10, 200]] as $k => [$min, $max]): ?>
            <td><input type="number" name="<?= $k ?>" value="<?= $num($k) ?>" step="0.5" min="<?= $min ?>" max="<?= $max ?>"></td>
          <?php endforeach; ?>
        </tr></tbody>
      </table>
      <p class="muted small" data-frame-borders></p>
      <div class="row wrap" style="margin-bottom:.9rem">
        <button type="button" class="btn btn-sm" data-frame-center>Centre</button>
        <button type="button" class="btn btn-sm" data-frame-full>Full screen</button>
      </div>
      <div class="row wrap align-end">
        <label>Screen orientation <select name="orientation"><?= select_options(PP_ORIENTATIONS, $device['orientation']) ?></select></label>
        <label class="check"><input type="checkbox" name="force_orientation" value="1"<?= $device['force_orientation'] ? ' checked' : '' ?>>
          Force the screen orientation on all layouts</label>
        <span class="grow"></span>
        <button class="btn btn-primary">Save alignment</button>
      </div>
    </form>
    <p class="muted small">The dashed line is the edge of the display, the box is the picture PiPusher shows on it. Drag
      the box to move the picture and its corner to resize it, or type X, Y, W and H (in % of the display). Make the box
      smaller than the display for a display that hides the picture's edges, or let it reach past the dashed line for one
      that shows a border. Layout zones are placed inside the picture, so layouts need no changes.</p>
    <p class="muted small"><strong>Screen orientation</strong> is how layouts set to "Screen orientation" play on this
      screen (new layouts and all landscape layouts from before 1.54.0); a layout with its own orientation keeps it.
      <strong>Force the screen orientation on all layouts</strong> turns every layout to the screen orientation, whatever
      the layout says.</p>
  </div>

  <div class="card">
    <h2>Daily reload</h2>
    <?php $global = daily_reload_time(); $reloadAt = screen_reload_time($device); ?>
    <form method="post" class="row wrap align-end">
      <?= csrf_field() ?><input type="hidden" name="do" value="reload_at">
      <?php $mode = is_hhmm((string)$device['reload_at']) ? 'own' : (string)$device['reload_at']; ?>
      <label>Reload the player every day
        <select name="reload_mode" data-reload-mode data-local-times><?= select_options(['' => 'Same as Settings' . ($global !== '' ? " ($global)" : ' (off)'),
            'off' => 'Off on this screen', 'own' => 'At this screen\'s own time'], $mode) ?></select></label>
      <label data-reload-own<?= $mode === 'own' ? '' : ' hidden' ?>>at
        <?= time_select('reload_at', $mode === 'own' ? (string)$device['reload_at'] : ($global ?: '03:00'), []) ?></label>
      <button class="btn">Save</button>
    </form>
    <p class="muted small">A fresh start once a day, on this screen's own clock. "Same as Settings" follows the time under
      <a href="<?= url(['p' => 'settings']) ?>">Settings</a>. Now: <strong><?= $reloadAt !== '' ? 'every day at ' . local_time($reloadAt) : 'off' ?></strong>.
      Needs screen client 1.17.0 or newer (web screens: right away).</p>
  </div>

  <div class="card">
    <h2>Danger zone</h2>
    <?= post_button(['do' => 'delete'], 'Remove screen', 'btn btn-danger', 'Remove this screen?') ?>
  </div>
</div>
<?php page_footer();
