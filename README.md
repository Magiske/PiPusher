# PiPusher

Self-hosted digital signage inspired by PiSignage and Yodeck.

- **Server**: a PHP web application, with SQLite and no other dependencies. Upload it to any PHP host. The admin panel controls every screen.
- **Client**: a single Go binary on a Raspberry Pi or Windows 10/11. It downloads and caches content from the server and serves a local player that Chromium shows full screen in kiosk mode. **If the server can't be reached, it keeps playing from its cache**, even after a reboot.
- **Web player**: any browser can be a screen by opening a secret link. It needs no client and no login. On an https server it keeps an offline copy of its content, so it keeps playing when the server cannot be reached (1.57.0 or newer).

```
 ┌──────────── PHP server ────────────┐          ┌──────────── Raspberry Pi ─────────────┐
 │ Admin UI: screens, layouts, media  │  sync    │ pipusher agent (systemd)              │
 │ api.php  ◄──────────────────────────┼──────────┤  • register / heartbeat / config      │
 │ SQLite + data/media                │  files   │  • download + verify (SHA-256) → cache│
 └────────────────────────────────────┘ ───────► │  • local player http://127.0.0.1:8090 │
                                                 │ Chromium --kiosk ──► player           │
                                                 └───────────────────────────────────────┘
```

## Concepts

| Thing | What it is |
|---|---|
| **Screen group** | Screens managed together. Each member either **follows the group** (shows the group's playlist or layout, so you change it once for all) or runs **its own** content. You can mix both in one group. The group page shows every member's screenshot and sends reload, sync, screenshot or reboot to all members at once. Deleting a group keeps the screens and their current content. New screens can join a default group automatically (Settings). |
| **Screen** | A Raspberry Pi, Windows client or Android TV running the client. It registers itself and is approved in the admin panel, or approved automatically with the registration key. A **web screen** is a browser that plays from the server instead (see *Web player*). |
| **Playlist** | A queue of layouts that plays top to bottom and repeats. Each entry has a duration (empty = until the layout's content has played once, so videos play to the end) and optional rules: **weekdays**, a **time window** (may cross midnight), and a **date range**, either one-off (events) or **repeating every year** (seasons, holidays). Entries whose rules don't match are skipped, and a fallback layout plays when nothing matches. **Disable** on an entry takes it out of play for now without touching its rules: it stays in the queue (struck through), screens skip it and the Schedule calendar leaves it out; **Enable** brings it back (1.55.0 or newer, decided by the server, so every client obeys). Ticking **Only from time to time** on an entry makes it play less often than every round: *at most every … minutes* (once that long has passed since it last played), *every …th turn*, or *in … % of its turns* (spread evenly); when it isn't its turn, the queue moves on (client 1.29.0 or newer; web screens get it with the server). The **Schedule** calendar on the playlist page shows the rules visually: a **week** view with each entry's hours per day (entries active at the same time side by side, from-time-to-time entries striped, fallback hours hatched, a red line for now) and a **month** view listing the entries per day; ‹ › move through weeks or months, and clicking an entry opens it for editing. Each screen checks the rules on its own clock, also offline. A screen shows either a playlist or a single layout. Playlists can be organised in **folders** (one level, like layouts); content pickers list them by folder, and deleting a folder moves its playlists to the top level. Playlist editors see only the folders holding playlists they may edit; administrators manage the folders. |
| **Layout** | The screen's design: **orientation** (*Screen orientation*, the default, which follows the screen; or landscape, portrait, or either one flipped), background colour, and one or more **zones** (windows), each positioned in % of the screen. Zones may overlap: the zone table lists them by layer, layer 1 on top, and **▲ / ▼** under *Layer* moves a zone up (on top of the zone above) or down. The editor shows them stacked as on the screen. Layouts can be organised in **folders**; layout pickers (playlists, screens) list them by folder, and deleting a folder moves its layouts to the top level. |
| **Zone playlist** | Each zone rotates through its own list of content, each item with a duration. A duration of 0 on a video plays it to the end. A picture can have its own size, as a percentage of its own size (50%) or in pixels (800x600, or one side like 800x to keep the aspect ratio), centred in the zone; without one it fits the zone. Tick **Timer** on a zone in the zone table to show a thin progress bar along the bottom of the zone that fills up in step with each item's duration; items with an automatic duration (a video with duration 0, played to the end) show no bar. **Corners** rounds a zone's corners: the radius in pixels on a 1080p screen, scaled on other screens (0 = square; client 1.40.0 or newer). **Fade** makes a zone fade out towards an edge (left, right, top, bottom, left + right, top + bottom or all edges) into the layout background or the zones under it; the number is how far the fade reaches, in % of the zone. Put a photo zone that fades on the left beside a text zone on a coloured background, and the photo blends into the colour behind the text, with no HTML (client 1.46.0 or newer; older clients show the zone without the fade). **Opacity** makes the whole zone see-through, in % (100 = solid), for example a ticker over the bottom of a photo at 70 % (client 1.47.0 or newer; older clients show the zone solid). Pi and Windows screens need client 1.20.0 or newer for the timer. **After** sets what the zone does when an item's duration runs out: **Repeat** (default) goes on to the next item and the zone loops; **Fade out** fades the item away to the background and the zone stops; **Exit** does the same without fading; **Hold** keeps the item on screen (a video stops on its last frame) and the zone stops. A stopped zone starts again the next time its layout is shown, and a playlist entry with an automatic duration counts it as finished. Pi and Windows screens need client 1.25.0 or newer for *After*. |
| **Media** | HTML pages (written in the built-in editor or uploaded), **ZIP bundles** (HTML + CSS/JS/images), images, videos, links (external URLs), **text** (headings, text and price tags set up in a form), **tickers**, **clock & weather** items and **colours**. A ticker scrolls messages (one per line) across a zone, with a separator between them, an optional fixed label such as *NEWS*, a font, size, colours, speed and direction. It is built to scroll smoothly on slow screens: the strip is moved by the browser's compositor (GPU), a whole number of pixels per display frame at the screen's measured refresh rate, and loops without a gap or a jump. Give it a long duration, or make it the zone's only item, so it keeps scrolling without restarting. A ticker can also scroll a **picture** from the media library (a logo, a banner, a row of sponsor logos): once per round or before every message, at full, large, medium or small height. With no messages it is a **picture ticker** that scrolls only the picture (*Add media → New picture ticker*). The ticker keeps its own copy of the picture, so it goes to the screens with it and keeps working if the image is deleted from the library. *Scale %* makes the text and the picture larger or smaller (25–200 %); the picture also has its own *Scale %* (up to the zone height). The speeds go from *Ultra slow* (half of very slow) to very fast. With *Play once per layout run* the content scrolls in, through and out one time each time the layout comes on screen, then only the background shows. A **clock & weather** item shows the time (optionally with seconds or as a 12-hour clock), the date, the weather now and a 3- or 5-day forecast, stacked or in a row, in the screen's language or a chosen one (`en-GB`, `nb-NO` …). Type a place and press *Find* to fill in its position. Everything scales to fill the zone, so one item fits a corner, a sidebar, a footer or the whole screen; with *No background* it shows over a photo. The weather comes from open-meteo.com (free, no key) every 15 minutes, and a screen that goes offline keeps the last weather for a day. A **colour** item fills its zone with one colour. Put it at the bottom of a layout as a coloured background under text, a clock or a ticker, or on top of a photo or video as an overlay: **Opacity** (100 % = solid) makes it a see-through tint, and **Fade** makes the colour run out to nothing towards the left, right, top or bottom, the centre (coloured edges, a vignette) or the edges (coloured centre), over a chosen % of the zone. Tickers, clocks and colours play as HTML pages, so every client version shows them. Each item can have **tags** (Christmas, Promotion, Food, Internal …) and **Show from / Show until** dates (both days included). Outside its dates an item is left out of every zone automatically, from the first sync on the day (by the server's date; screens that are offline keep their last content until they sync). A zone can play a **tag** instead of one item: *Add content → 🏷 Christmas* plays every media item with that tag that shows today, by name, so tagging an item adds it to every zone playing the tag. The Media page filters by tag and by date state (showing today / starts later / expired), shows each item's tags and dates, and adds or removes a tag on many selected items at once. Organised in nestable **folders**; select items to move them between folders, and search across all folders. Deleting a folder moves its contents up a level and deletes nothing. |
| **Users** | **Administrators** have full control, including managing users. **Playlist editors** only see Playlists: they can add, remove, reorder and re-time layouts in playlists and preview them, either in all playlists or only in selected ones. They cannot create or delete playlists or touch screens, layouts, media or settings. Everyone can change their own password and turn on **two-factor authentication** under their account (👤). See *Two-factor authentication*. |

Portrait is handled by rotating the player, so you don't need to change the Pi's display settings. Dynamic pages are ordinary HTML/JS; to fetch live data, keep the last values in local storage so the page still works offline (as the clock & weather items do). External URLs need the network. While a Pi or Windows screen is online, it takes a **snapshot** of each external page it shows: a picture of that zone after the page has loaded, at most every 10 minutes per page, kept on the screen. While offline, it shows the latest snapshot in place of the page, and switches back to the live page when the network returns. A page without a snapshot yet is skipped while offline, as are external pages on web screens. Snapshots need client 1.19.0 or newer.

**Cookie banners:** a web page that asks to accept cookies would show its banner on a kiosk screen, with nobody to click it. The page's media page has a **Cookies** field. Accept the banner once in your own browser, then copy the consent cookie into the field as `name=value` lines (F12 → *Application* → *Cookies*; a pasted `Cookie:` header works too). Every Pi, Windows and Android screen sets those cookies before showing the page, so the banner does not appear. The screens renew them daily; copy them again when the site asks again. This works for https pages, needs client 1.27.0 or newer, and on Android only with the built-in player. Some sites keep the accepted banner in local storage instead of a cookie: when the *Cookies* list stays empty after accepting, copy the entry from F12 → *Application* → *Local storage* into the **Local storage** field (for example `cookie-consent=accepted`). Screens write it for the page the same way (client 1.28.0 or newer).

Remote commands from the admin panel: **reload player**, **sync now**, **reboot**, **take screenshot**, **update client**. Screens report their status: online/offline, IP, model, CPU temperature, free disk space, cache size and last error. The screen's page also shows when the device **booted**, when the **client started** and when the **player** page last **loaded**: after a reload, the daily reload or a kiosk restart. Web screens show only the player load. Boot time on Windows and the player load time need client 1.18.0 or newer. When the player stops responding (a hung browser), a Pi or Windows screen restarts its kiosk browser by itself after the time set under **Settings → Restart the browser when the player has stopped for** (default 5 minutes, 0 = never; client 1.23.0 or newer).

**Daily player reload** (*Settings → Reload the player every day at*, e.g. 3:00 AM, or Off): every screen's player reloads itself once a day at that time on its own clock, in case a page or video hangs. The time is picked and shown in your browser's own format: 12-hour with AM/PM where that is the custom (such as the US), 24-hour elsewhere. **Settings → Time format** can force 24-hour or 12-hour for everyone using the console, and **Settings → Date format** the order of dates (day month year, month day year or year-month-day); both also apply to the playlist rules' times and dates. Each screen's page has a **Daily reload** card to override it: *Same as Settings* (the default), *Off on this screen*, or *At this screen's own time*. Pi and Windows screens reload from their local cache, so this also works offline. A web screen only reloads when the server can be reached, otherwise it keeps playing. Pi and Windows screens need client 1.17.0 or newer.

**Offline dot** (screen page → *Settings → Show a small red dot when offline*, off by default): a small red dot in the top-right corner of the display while that screen runs offline, i.e. it cannot reach the server and plays what it has saved. It goes away by itself once the server answers again. A **group** can set it for all its screens (group page → *Red dot when offline*: *Each screen decides*, *On for all screens in the group* or *Off for all screens in the group*); On and Off override the screens' own setting, also for screens running their own content (1.58.0 or newer). Pi, Windows and Android screens need client 1.56.0 or newer; web screens get it right away (they show the dot when a poll of the server fails).

**Screen alignment**: works like the layout's zone editor. The screen page shows the display as a dashed outline with some room around it, and the picture PiPusher shows on it as a box: drag the box to move the picture, its corner handle to resize it, or type X, Y, W and H (in % of the display; default 0, 0, 100, 100 = full screen). *Centre* and *Full screen* do what they say. Use it to line up a display that crops or shifts the picture. Layout zones are placed inside this area, so the same layout fits every screen.

**Screen orientation** (under *Screen alignment*): the orientation layouts set to **Screen orientation** play in on this screen (landscape, portrait, or either one flipped; default landscape). New layouts follow the screen, and so do all landscape layouts from before 1.54.0; a layout with its own orientation keeps it. **Force the screen orientation on all layouts** turns every layout to the screen orientation, whatever the layout says (for a display mounted the other way round). The server works out each layout's orientation for the screen, so this works with every client version, and the screen's **Preview** shows it. Screens don't take layout previews of a layout they turn away from its own orientation.

**Preview size**: under a screen's *Settings*, **Preview size** sets the size its **Preview** button shows the content at: the browser window (default), the resolution the screen reports, a listed size (1080p, 720p, 4K, portrait 1080p …) or any size typed in, such as `1080x720` or `1080p`. The player then runs at exactly that many pixels, scaled to fit the window, so the preview has the same shape, layout and text sizes as on the screen. Any preview link also takes `&size=1280x720` (or `&size=window`).

**Sound**: each screen has a **Mute sound** button, and a group can mute or unmute all its screens. It applies on the screen's next sync, without reloading, and is remembered offline.
- Muting covers videos and media in uploaded HTML content, including media the page adds later.
- Web pages from other sites (URL media) keep their own sound.

**Mouse pointer**: the player hides the mouse pointer, also over web pages and HTML in zones (client and server 1.53.0 or newer). Mouse clicks therefore don't reach those pages. Touchscreens can still use them: the first touch after the player loads (or after a mouse was used) only switches the pages to touch, and the next ones reach the page. The Android app hides the pointer in the built-in player itself, so every touch reaches the page there. The preview in the admin panel keeps the pointer.

**Screenshots**: each screen uploads a screenshot every *N* minutes (Settings, default 10; 0 = on demand only). The **Take screenshot now** button on a screen's page requests one immediately, and the page updates by itself when it arrives. Thumbnails appear in the Screens list. The agent captures the page through the kiosk Chromium's DevTools port, which listens on `127.0.0.1:9222` only. Portrait captures are rotated back upright and scaled to at most 1280 px.

**Layout previews** (Settings, on by default): the first time a screen plays a layout, it waits a few seconds and takes a screenshot of the player area. The wait is set under **Settings → Layout preview after (seconds)** (default 8, clients 1.14.2 and newer), so slow pictures, videos and pages can load first. That picture becomes the layout's preview on the Layouts page and on the layout's own page. When the layout's zones, items or media change, the next screen that plays it takes a new one. A rename does not. **Retake preview** on the layout page asks for a fresh picture. Web screens cannot take previews. Pi and Windows screens need client 1.14.0 or newer (use the *Update client* command).

## Building (Windows)

```powershell
.\setup-tools.ps1     # downloads Go and PHP into .\tools (already done)
.\build.ps1 -Bump patch   # bug fix:     1.1.0 -> 1.1.1
.\build.ps1 -Bump minor   # new feature: 1.1.0 -> 1.2.0
.\build.ps1               # rebuild the current version
```

The `VERSION` file is the single source of the version number. The build stamps it into the server (`server/inc/version.php`, shown in Settings), the client binaries (shown on the screen page), and every file name in `dist\`. Builds of older versions stay in `dist\`.

- `pipusher-client-<ver>.tar.gz` contains `pipusher-linux-arm64` (64-bit Pi OS), `pipusher-linux-armv7` (32-bit Pi OS) and `pipusher-linux-amd64`, plus the install scripts.
- `pipusher-client-windows-<ver>.zip` is the Windows 10/11 screen client (see *Windows screen*).
- `pipusher-client-windows7-8-<ver>.zip` is the same client for Windows 7/8/8.1, 32- and 64-bit. Go 1.21+ only builds for Windows 10/11, so it is built with Go 1.20 (`tools\go1.20`, `client\go.legacy.mod`). The client code must therefore stay Go 1.20 compatible (see `client\compat.go`).
- `pipusher-server-<ver>.zip` is the PHP application. It also contains the three client packages in `downloads/`, so screens can download the client straight from your server (see *Settings*).
- `pipusher-windows-amd64-<ver>.exe` is the client for local testing.

**Updating:** upload the new server files over the old ones; `data/` and `config.php` are not in the zip, so your content stays.

Then update the screens. Open a screen and choose **Update client to <ver>**, or use **Update client** on a group to update all of its screens.

- The screen downloads the client package bundled with the server.
- It checks that the new program runs and that its version matches the server's.
- It then replaces its own program and restarts. Its configuration and cache stay, and content keeps playing.
- If an update fails, the reason is shown on the screen's page.

Clients older than 1.9.0 can't update themselves. Install them once by hand: on a Pi, unpack the new client package and run `sudo bash install.sh` again; on Windows, run `install.ps1` again. On Linux, the installer adds a sudo rule that lets the agent run exactly one command, `/usr/bin/install -m 0755 /var/lib/pipusher/update/pipusher /usr/local/bin/pipusher`.

## Server installation

Requirements: PHP **8.1+** with `pdo_sqlite` (and `zip` for ZIP bundles).

1. Unzip `pipusher-server-<ver>.zip` and upload the `pipusher` folder, e.g. to `https://example.com/pipusher/`.
2. Make `pipusher/data/` writable by PHP.
3. Open the URL and create the admin account. Optionally add the samples: a café made without any HTML, showing most features. Photos, texts and price tags, a ticker and clock & weather items (media folder *Samples*); tags (Food, Music, Promotion, Christmas, Internal) played by tag zones; an opening offer that expires by itself after two weeks and a summer offer that starts next summer; four layouts with overlapping zones, rounded corners, a timer bar, slide and fade transitions and *Hold*, one of them portrait (layout folder *Samples*); and a playlist *Café* with a day entry (07–18), an evening entry (Thu–Sat 18–23), a yearly Christmas entry (1–26 December, every 3rd turn) and a fallback. New screens get that playlist (*Settings → New screens without a group show*).

### Webserver

Runs an Apache-compatible setup with `.htaccess` support, so the included protection files work as they are.

1. Select **PHP 8.1 or newer** for the site.
2. Upload the `pipusher` folder by FTP or the file manager, e.g. into `public_html/pipusher`.
3. Open `https://yourdomain.dk/pipusher/`. If something is missing (PHP version, SQLite, write access), PiPusher shows exactly what.
4. After setup, open **Settings → Server diagnostics**. It shows the web server, PHP version, upload limit, whether `data/` is writable, and a link to check that the database is *not* downloadable (you must get 403/404).

If the upload limit shown is low, the `php_value` lines in `.htaccess` were not applied. FAQ explains how to change PHP settings for your plan.

Notes:
- **Apache**: the included `.htaccess` files block `inc/`, `data/` and `downloads/`.
- **Client downloads**: `download.php?file=pi|windows|windows7` serves the bundled client packages to logged-in administrators, or to anyone with the registration key, which is how a screen downloads them. Without a registration key, only administrators can download them.
- **nginx**: deny `/pipusher/(inc|data|downloads)/`, or better, move the data directory outside the web root with `config.php` (copy `config.sample.php`). `media.php/...` needs PATH_INFO (`fastcgi_split_path_info`).
- Upload limits are in `.user.ini` (512 MB). Raise them for bigger videos.
- Use **HTTPS** in production, because devices send their credentials on every sync.

### Two-factor authentication

Each user can turn on two-factor authentication (2FA) under their account (👤). They scan a QR code with an authenticator app, such as Google Authenticator, Microsoft Authenticator or 1Password, and confirm it with a code. After that, logging in asks for a 6-digit code from the app after the password. The codes are standard TOTP (RFC 6238), and each code works only once.

- **Recovery codes**: turning on 2FA shows 10 single-use recovery codes, once. Each one works in place of an app code, for example after losing a phone. New codes can be created on the account page; the old ones then stop working.
- **Site name**: authenticator apps list each account as *site name* + *username*, for example "Acme Signage: admin". Set the site name under *Settings → Security*; the default is "PiPusher (your host name)". A change applies to new setups. Users who already scanned a code can turn 2FA off and on again to get the new name.
- **Require it**: *Settings → Security* can require 2FA for administrators or for all users. Users it applies to must set it up before they can open anything else, and they cannot turn it off.
- **Lost phone and recovery codes**: an administrator clicks **Reset 2FA** for the user under *Users*. If the only administrator is locked out, clear it in the database: `sqlite3 data/pipusher.sqlite "UPDATE users SET totp_secret = NULL WHERE username = 'admin'"`.
- A login waits at most 5 minutes and allows 5 tries for the code. After that, the password has to be entered again.
- The server's clock must be correct, because codes depend on the time.

### Backup and restore

*Settings → Backup and restore* (administrators):

- **Download backup** gives one zip with everything: the database (settings, users, screens, groups, layouts, playlists, schedules) as a consistent snapshot, all media and the layout previews. Screenshots are left out because screens send new ones. The PHP `zip` extension is required.
- **Restore backup** uploads such a zip and replaces all data on the server with it. You then log in again with an account from the backup. The zip is checked first: it must be a PiPusher backup, not made by a newer server version, have a readable database and contain only expected files. If anything is wrong, nothing is changed. A backup from an older version is migrated automatically.
- The data that was replaced is kept in `data/before-restore/` until the next restore. Delete it to free the space.
- The upload is limited by PHP's `upload_max_filesize` and `post_max_size`, and the Settings card shows the limit. For a large media library, raise both limits in `php.ini` or `.user.ini`.
- Screens keep working after a restore when the new server has the same address, because they authenticate with the device keys stored in the database. Use this to move PiPusher to another host.

### Notifications

**Notifications** in the admin panel (administrators) sends emails when a screen needs attention, and again when the problem is over:

| Notification | When (defaults, all adjustable) |
|---|---|
| **Screen offline** / back online | no contact for 10 minutes (at least 3 sync intervals) |
| **Low disk space** | 1 GB free or less (cleared again above 1.25 GB + 256 MB) |
| **Low memory** | 10 % free or less for 5 minutes |
| **High temperature** | 75 °C or more for 2 minutes (Raspberry Pi and Android report it; cleared 5 °C below) |
| **Client update failed** | the screen reports an update error |
| **Screen error** | the screen reports an error for 15 minutes in a row, so a short network hiccup sends nothing |
| **New screen waiting for approval** | a screen registers without the registration key |

Emails go through an **SMTP server** (STARTTLS, SSL/TLS or none, with login; Gmail and Microsoft 365 need an app password) or PHP's own `mail()`. **Save and send a test email** checks the settings. Notifications that happen together, such as many screens going offline at once, arrive in one email. Failed sends are retried up to 5 times within a day. The page lists open problems and the last 100 notifications with their email status. A screen can be left out on its own page (**Notifications → Leave out**). Web screens are left out by default, because they are offline whenever the browser is closed.

Checks run after screen syncs, web player polls and admin pages, at most once a minute, after the response has been sent. When **every** screen loses its connection at once (a power cut or an internet outage at the location), nothing reaches the server. To catch that too, let a cron job or an uptime monitor open the **check link** shown on the page every 5 minutes, e.g. `*/5 * * * * curl -fsS "https://your-site/pipusher/cron.php?key=…" >/dev/null`. Memory, and disk space on Windows, are reported by client 1.42.0 or newer. Older Pi clients report disk space only.

### Server log

**Logs** in the admin panel (administrators) shows what happens on the server, newest first, with a level filter and a search box. It is kept in its own database, `data/logs.sqlite`, apart from `pipusher.sqlite`, so backups leave it out and a restore leaves it alone.

| Level | What is logged |
|---|---|
| **Info** | logins and logouts, screens registering, approved, saved or removed, commands sent, client updates downloaded, a screen back online after a long time, settings, users, media uploads and deletions, backups and restores |
| **Warning** | failed logins and two-factor codes, wrong device credentials, refused API requests, missing media files, failed uploads, backups or restores, a new error reported by a screen, invalid form tokens, PHP warnings and fatal errors |
| **Debug** | every sync and web player poll, media file downloads, screenshots and layout previews, every admin page and form (field names only, never values), PHP notices |

Debug is only stored while **Log debug messages** is ticked on the Logs page. It grows fast with many screens, so turn it on while looking into a problem. Entries are kept for 30 days by default (1–365, same page). **Clear log** deletes all entries. Tick **Auto refresh** to load new entries every 10 seconds while the tab is visible (remembered in your browser).

## Raspberry Pi installation

Raspberry Pi OS Bookworm or newer, **desktop** edition. Pi 3, 4, 5 and Zero 2 W are supported (armv6 Pi 1/Zero are not).

**Settings → Install a Raspberry Pi screen** shows these commands with your server address and key already filled in. With a registration key set, the Pi downloads the client straight from the server:

```bash
curl -fLo pipusher-client.tar.gz "https://example.com/pipusher/download.php?file=pi&key=<registration key>"
tar xzf pipusher-client.tar.gz && cd pipusher-client-<ver>
sudo bash install.sh --server https://example.com/pipusher/ --key <registration key>
sudo reboot
```

Or copy the package over yourself:

```bash
scp dist/pipusher-client-<ver>.tar.gz pi@raspberrypi.local:
ssh pi@raspberrypi.local
tar xzf pipusher-client-<ver>.tar.gz && cd pipusher-client-<ver>
sudo bash install.sh --server https://example.com/pipusher/ --key <registration key from Settings>
sudo reboot
```

The installer:
- installs the agent as `pipusher.service`
- installs Chromium if it's missing
- adds the kiosk to the desktop autostart (labwc, wayfire and LXDE)
- turns off screen blanking and enables desktop auto-login
- allows the agent to run `reboot`

Without `--key`, the screen shows a pairing code. Approve it under **Screens**.

| | |
|---|---|
| Config | `/etc/pipusher/pipusher.json` (`server_url`, `registration_key`, `name`, `poll_interval`, `insecure_tls`, `listen`, `data_dir`) |
| Cache | `/var/lib/pipusher` (`identity.json` is the device's credentials; keep it to keep the screen's identity) |
| Logs | `journalctl -u pipusher -f` |
| Uninstall | `sudo bash uninstall.sh` (`--purge` also removes config and cache) |

## Raspberry Pi image (DietPi)

A ready-to-flash SD card image that does nothing but show PiPusher. It is built on DietPi (minimal Debian) and set up for low memory, so that Chromium gets as much of the RAM as possible, even on a 512 MB Zero 2 W. It runs only:

- X11 with Chromium in kiosk mode. There is no desktop or window manager.
- The PiPusher agent.
- The network (cable or Wi-Fi).
- Dropbear, the smallest SSH server.
- zram swap (compressed RAM, no SD card wear) and RAM logging.

Bluetooth, the serial console and Wi-Fi power saving are off. Chromium runs with low-memory flags, without the accessibility and extension flags that Raspberry Pi's Chromium package adds, and with translation off (a managed policy). On boards with 1 GB of RAM or less it also runs fewer processes per site.

There are three images: **RPi2** for every Raspberry Pi 2 (32-bit, so it also runs on the first Pi 2, v1.1, which has no 64-bit CPU, and leaves Chromium more of the 1 GB), **RPi234** for Pi 3, 4, 400 and Zero 2 W (64-bit), and **RPi5** for Pi 5.

```powershell
.\build.ps1                          # first: the image takes the agent from dist\pipusher-client-<ver>.tar.gz
.\build-image.ps1                    # generic images for Pi 2 (RPi2), Pi 3/4/400/Zero 2 W (RPi234) and Pi 5 (RPi5)
.\build-image.ps1 -Model RPi234 -Server https://example.com/pipusher/ -Key <key> -WifiSsid Office -WifiKey secret
                                     # personal image with the settings filled in (keep it private)
```

Output: `dist\pipusher-dietpi-<model>-<ver>.img.xz` (+ `.sha256`). The DietPi base image is downloaded once into `tools\dietpi\`, checksum verified. `image\mkimage` edits the FAT boot partition directly, so nothing needs to be mounted.

**Using it:**
1. Flash the `.img.xz` with Raspberry Pi Imager ("Use custom") or balenaEtcher.
2. Open the SD card's boot drive on a PC and edit `pipusher.txt`. It holds `SERVER`, `KEY`, `NAME`, `PASSWORD`, `WIFI_SSID`/`WIFI_KEY`/`WIFI_COUNTRY` and `RESOLUTION`.
3. Boot the Pi. The first start needs internet: DietPi installs X11 and Chromium (5-15 minutes), then the Pi restarts into the kiosk.

`SERVER`, `KEY`, `NAME` and `RESOLUTION` are applied at every boot, so they can be changed later on the boot drive or in `/boot/firmware/pipusher.txt`. The password and Wi-Fi settings are used on the first start and then blanked in the file. SSH: `ssh dietpi@<host>` (default password `pipusher`; set your own in `pipusher.txt`).

Performance settings in `pipusher.txt`, also applied at every boot:
- `LOW_MEMORY=auto|on|off`: Chromium's low-memory mode. It saves memory but draws with 16-bit colours (visible banding); `auto` uses it only on 512 MB boards (Zero 2 W).
- `GPU_MEM=auto|16-512`: GPU memory in MB, needed for hardware video decoding. `auto` = 128, or 64 on 512 MB boards (DietPi's own default of 16 leaves the Pi without video decoding).
- `TEMP_LIMIT=65-85`: the temperature (°C) at which the CPU slows down; default 80 (DietPi's is 65).

After a change to `GPU_MEM` or `TEMP_LIMIT` the Pi restarts once by itself, since the firmware only reads `config.txt` at boot. On a Pi 2/3 use H.264 MP4 videos at 1080p or less.

The player shows each picture, video or page only once it has fully loaded in the browser, keeping the previous one on screen until then (at most 15 s). An item's duration, its timer bar and a playlist entry's time start when it appears.

The kit is in `image\dietpi\`:

| File | Role |
|---|---|
| `Automation_Custom_PreScript.sh` | Moves the pipusher.txt settings into DietPi's settings |
| `Automation_Custom_Script.sh` | Installs the agent and its services |
| `pipusher/pipusher-bootconfig.sh` | Every boot: writes the agent config and the screen size |
| `pipusher/chromium-flags.sh` | Kiosk and memory flags; waits for the agent |

## Windows screen

A Windows 10/11 PC with Google Chrome (or Edge) can act as a full screen, just like a Pi. Content is cached for offline playback, and screenshots, status and remote commands all work. Unpack `pipusher-client-windows-<ver>.zip` (it is also in the `windows\` folder of the client package) and run, as a normal user. For Windows 7, 8 or 8.1 use `pipusher-client-windows7-8-<ver>.zip` instead (Chrome 109 is the last Chrome for those):

```powershell
powershell -ExecutionPolicy Bypass -File install.ps1 -Server https://example.com/pipusher/ -Key <registration key>
```

**Settings → Install a Windows screen** has download buttons for both Windows packages. With a registration key set, it also shows a PowerShell command that downloads the Windows 10/11 client from the server, unpacks it and installs it in one go.

The installer:
- installs into `%LOCALAPPDATA%\PiPusher`
- starts the kiosk at every login
- adds **PiPusher** and **Stop PiPusher** to the Start menu

The kiosk script restarts Chrome or the agent if either exits, restarts Chrome when it uses more than half the RAM (or a quarter while Windows is low on memory; 1.37.0 or newer, logged in `kiosk.log`), keeps the display on while it runs, and uses its own browser profile with the DevTools port on `127.0.0.1:9222` for screenshots. The **Reboot** command restarts the PC (`-NoReboot` disables this).

| | |
|---|---|
| Config | `%LOCALAPPDATA%\PiPusher\pipusher.json` |
| Cache | `%LOCALAPPDATA%\PiPusher\cache` |
| Logs | `%LOCALAPPDATA%\PiPusher\logs\agent.log`, `kiosk.log` |
| Uninstall | `uninstall.ps1` (`-Purge` also removes config and cache) |

Turn on automatic sign-in for a dedicated screen PC, so it comes back after a power cut.

## Android screen (experimental)

An Android phone, tablet or TV box (Android 7.0 or newer; before 1.36.0 also 5.0 and 6.0) can act as a screen with the PiPusher app,
`pipusher-android-experimental-<ver>.apk`. **Experimental:** a first version to see whether Android screens are worth it, and it has not yet been
tested on a real device. The APK is only built when asked for: `.\build-android.ps1` (after `build.ps1`).

The app runs the same Go agent as a Pi (built into the APK), so content is cached for offline playback and the
screen registers, syncs and takes commands like any other. Everything is set in the app; there are no files to edit:

| Setting | |
|---|---|
| Server address | `https://example.com/pipusher/` |
| Screen name | defaults to the device name |
| Registration key | optional: approves the screen at once |
| Self-signed certificate | accept one (`insecure_tls`) |
| Browser | **Built-in fullscreen player** (default), **System default browser**, or any installed browser |
| Screen orientation | landscape, portrait, either upside down, or follow the device |
| Start on boot | starts the agent and opens the player when the device starts |
| Use as home app | Home and start-up always return to the player (the device asks once which home app to use) |
| PIN | protects the settings |

Install: copy the APK to the device and open it (allow installs from that source), or `adb install pipusher-android-experimental-<ver>.apk`.
The first start opens the settings; **Save and start player** starts it, and the settings show the device code
while the screen waits for approval. Later starts go straight to the player.

- **Leaving the player:** 5 taps in the top-left corner, 5 presses of OK on a remote, Menu, or holding Back, then
  the PIN when one is set. Back alone does nothing.
- **Start on boot, Android 10 and newer:** Android only lets an app open on screen at start-up when it may *Display
  over other apps*. The settings have a button for it. On TV boxes without that screen:
  `adb shell appops set com.pipusher.client SYSTEM_ALERT_WINDOW allow`. *Use as home app* is an alternative.
- **Phones and tablets:** allow *Keep running in the background* (battery optimisation) in the settings, or the
  system may stop the player.
- **Built-in player:** a fullscreen WebView (Chrome's engine, updated through Android System WebView). Videos play
  with sound, the screen stays on, and a stuck player is restarted (Settings → browser restart time). Screenshots,
  layout previews and page snapshots work. Pages are laid out in screen pixels, as on a Pi: a 1920×1080 TV shows an
  HTML page in a zone the same size as a 1080p Pi does, whatever the TV's display density.
- **Another browser:** shows the player at `http://127.0.0.1:8090/` with its own address bar. It may block video
  sound until the screen is touched, and screenshots are not possible. A stuck player is opened again.
- **Reboot** works on rooted devices only; on others it restarts the agent and the player.
- **Update client** is not available: install the new APK over the old one (settings and cache are kept). After an
  update the player comes back by itself only if it was on screen, so an update does not interrupt another app. The APK
  must be signed with the same key, `tools\android-release.jks`, which the first build created. Keep a copy of it.
- **Beta builds (1.52.1 and later, for now):** a new install opens its settings with the beta server
  (`https://pipusher.com/pipusherbeta`) and its registration key filled in, *Accept a self-signed server certificate*
  ticked and *Start the player when the device starts* unticked, so a tester only presses Save. Saved settings are
  never changed. The values are `BETA_*` in `android/src/com/pipusher/client/Prefs.java`; reset them when the beta ends.
- **App ID:** `com.pipusher.client` (again since 1.52.0; 1.35.0 to 1.51.0 used `dk.magiske.pipusher`). Android sees
  the two IDs as different apps: on a device with 1.35.0 to 1.51.0, uninstall the old one
  (`adb uninstall dk.magiske.pipusher`), install the new APK and set it up again. A device still on a version before
  1.35.0 is updated in place and keeps its settings.

The release also has `pipusher-android-experimental-<ver>.aab`, the same app as an Android App Bundle for app stores
such as Google Play. It is signed with the same key (as the upload key) and keeps native libraries extracted, which the
agent needs. Devices install the APK; the bundle is only for uploading.

Inside the app, `libpipusher.so` is the Go agent. `arm64-v8a` is built for Android; `armeabi-v7a`, `x86_64` and `x86` are
static Linux builds with the `pipusher_android` tag. The app writes the agent's `pipusher.json` and runs the agent
as a foreground service. That file also sets `control_url`, the app's control port `127.0.0.1:8091` for screenshots,
restarts and reboots, and `dns_file`, because Android has no `/etc/resolv.conf`. **Show log** in the settings shows
the agent's log.

## Web player (no client)

A **web screen** plays in any browser, such as a smart TV, signage browser, PC or tablet, straight from the server, without installing the client and without logging in. It is an ordinary screen in the admin panel: groups, *follow group*, playlists and the *reload* command all work. It cannot take screenshots or reboot.

**Offline copy** (1.57.0 or newer, server on **https**): the web player installs a small service worker (`play-sw.js`) in the browser. It keeps the player page and every file of the screen's content (pictures, videos, HTML content), checked by their sha256, downloads what changes and drops what is no longer used. When the server cannot be reached, the screen keeps playing its playlist from that copy, also after a reload or a browser restart; external web pages (URL media) are skipped while offline. The screen's page shows the state under **Status → Offline cache** (*ready, N files*, *downloading*, or why it is off). Browsers only allow this on https (or `localhost`): on a plain http server the web player works as before and needs the network. The copy lives in the browser's site storage, so clearing the browser's data removes it until the screen is online again. Leave enough free space on the device for the content's videos.

There are two ways to add one:

1. **Screens → Add web screen** creates a screen with its own secret link, `play.php?screen=<token>`, shown on its page. Open that link on the screen and make it full screen (F11 or the browser's kiosk mode). **New link** replaces the token, and the old link stops working.
2. **Settings → Web player → Create link** gives a self-registration link, `play.php?key=<web player key>`. Every browser that opens it adds itself as a new approved web screen with the default group and content. Add `&name=Reception` to name it. A cookie remembers the browser, so opening the link again reuses its screen. Changing or turning off the key does not affect existing web screens.

Keep the links private, because anyone with a link can see that screen's content. Use HTTPS. To revoke a web screen, remove it under Screens.

## Local test without a Pi

```powershell
.\tools\php\php.exe -S 127.0.0.1:8088 -t server            # server  → http://127.0.0.1:8088/
.\dist\pipusher-windows-amd64-<ver>.exe -server http://127.0.0.1:8088/ -data .\testdata   # client  → http://127.0.0.1:8090/
```

## Device API

All device requests send `X-Device-Auth: <uuid>:<secret>`. The device generates both on first start. The server stores a hash of the secret the first time it sees the device and requires it after that.

- `POST api.php?action=sync`: heartbeat and status. Returns `status` (`pending` / `nolayout` / `ready`), `version`, and the full `config` only when the version changed, plus a pending `command` and `previews` (layout ids that need a preview screenshot).
- `GET api.php?action=file&media=<id>&path=<path>`: downloads one media file (approved screens only).
- `POST api.php?action=screenshot` (body: JPEG, max 5 MB): stores the screen's latest screenshot.
- `POST api.php?action=preview&layout=<id>` (body: JPEG, max 5 MB): stores a layout preview. Only accepted for layouts listed in the sync response's `previews`.
- `GET api.php?action=client&os=<goos>&arch=<goarch>&go=<go version>`: the server's client package for this screen, with an `X-PiPusher-Version` header. Used by the `update` command (approved screens only).

## Project layout

```
server/            PHP application (upload this)
  index.php          admin panel (pages in inc/pages/)
  api.php            device API
  preview.php        layout preview using the real player
  media.php          media for previews (admin session)
  inc/totp.php       two-factor authentication (TOTP + recovery codes)
  inc/log.php        server log (data/logs.sqlite; Logs page in inc/pages/logs.php)
  inc/ticker.php     ticker media: design → index.html with the smooth-scrolling engine
  inc/clock.php      clock & weather media: design → index.html (open-meteo, cached offline, scales to the zone)
  inc/samples.php    the samples added at setup
  inc/notify.php     notifications (rules, alerts state, queue, emails); inc/mail.php sends (SMTP or mail())
  cron.php           scheduled check link for notifications (cron.php?key=…)
  inc/tags.php       media tags and show dates; tag zone items expand in layout_data() (inc/payload.php)
  assets/qrcode.js   QR code generator for 2FA setup (qrcode-generator 1.4.4, MIT, Kazuhiko Arase)
  play.php           web player (web screens, no login)
  play-sw.js         web player offline copy (service worker)
  download.php       client packages from downloads/ (admin session or registration key)
  backup.php         backup zip download (admin); restore is on the Settings page (inc/backup.php)
  assets/player/     player.js/css: shared with the client (source of truth)
client/            Go agent (stdlib only)
  web/               embedded player page (player.js/css copied by build.ps1)
  install/           install.sh, pipusher-kiosk.sh, uninstall.sh
android/           Android app (Java, no libraries): manifest, res/, src/com/pipusher/client/
image/             Raspberry Pi DietPi image
  dietpi/            first-boot scripts and pipusher.txt (copied to the boot partition)
  mkimage/           FAT boot partition editor (Go, go-diskfs)
build.ps1          cross-compile + package
build-image.ps1    DietPi SD card images (after build.ps1)
build-android.ps1  Android APK, only when asked (downloads Java 17 + the Android SDK into tools/)
setup-tools.ps1    download Go + PHP into tools/
```
