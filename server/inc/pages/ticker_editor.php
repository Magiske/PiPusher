<?php
/** The ticker editor's form fields, inside media_edit.php's form ($m = the ticker media item). */
$d = ticker_media_design($m);
$opts = function (array $choices, string $current): string {
    $out = '';
    foreach ($choices as $k => $label) {
        $out .= '<option value="' . h((string)$k) . '"' . ((string)$k === $current ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $out;
};
$fonts = text_font_choices();
if (!isset($fonts[$d['font']])) {
    $fonts[$d['font']] = 'Removed font (kept until you choose another)';
}
$pictures = ticker_picture_choices();
if ($d['picture'] && !isset($pictures[$d['picture']])) {
    $pictures[$d['picture']] = 'Deleted picture (kept until you choose another)';
}
?>
<fieldset class="text-group">
  <legend>Messages</legend>
  <textarea name="messages" rows="5" placeholder="One message per line (empty: only the picture scrolls)"><?= h(implode("\n", $d['messages'])) ?></textarea>
  <p class="muted small">One message per line. They scroll past one after another, with the separator between them, and start over.</p>
  <div class="row wrap align-end">
    <label>Separator <select name="separator"><?= $opts(PP_TICKER_SEPARATORS, $d['separator']) ?></select></label>
    <label>Label <input name="label" value="<?= h($d['label']) ?>" maxlength="40" placeholder="Optional, e.g. NEWS"></label>
  </div>
  <p class="muted small">The label stays at the left end of the ticker while the messages scroll past it.</p>
</fieldset>

<fieldset class="text-group">
  <legend>Picture</legend>
  <div class="row wrap align-end">
    <label>Picture <select name="picture"><?= $opts([0 => 'None'] + $pictures, (string)$d['picture']) ?></select></label>
    <label>Height <select name="picture_size"><?= $opts(PP_TICKER_PICTURE_SIZES, (string)(float)$d['picture_size']) ?></select></label>
    <label title="Makes only the picture larger or smaller (25–200 % of its height); it never gets taller than the zone">Scale % <input type="number" name="picture_scale" min="25" max="200" step="5" value="<?= (int)$d['picture_scale'] ?>" style="width:5em"></label>
    <label>Where <select name="picture_at"><?= $opts(PP_TICKER_PICTURE_AT, $d['picture_at']) ?></select></label>
  </div>
  <p class="muted small">A picture from the media library (a logo, a banner, a row of icons) scrolls past with the
    messages. Leave the messages empty to scroll only the picture. A wide picture with a transparent background
    (PNG or SVG) looks best. Scale % here resizes only the picture; Scale % under Look resizes the text and the
    picture together.<?= $pictures ? '' : ' <a href="' . url(['p' => 'media']) . '">Upload a picture</a> first.' ?></p>
</fieldset>

<fieldset class="text-group">
  <legend>Look</legend>
  <div class="row wrap align-end">
    <label>Font <select name="font"><?= $opts($fonts, $d['font']) ?></select></label>
    <label>Text size <select name="size"><?= $opts(PP_TICKER_SIZES, (string)(float)$d['size']) ?></select></label>
    <label title="Makes the text and the picture larger or smaller (25–200 %); they never get taller than the zone">Scale % <input type="number" name="scale" min="25" max="200" step="5" value="<?= (int)$d['scale'] ?>" style="width:5em"></label>
    <label class="check"><input type="checkbox" name="bold" value="1" <?= $d['bold'] ? 'checked' : '' ?>> Bold</label>
  </div>
  <div class="row wrap align-end">
    <label>Text <input type="color" name="color" value="<?= h($d['color']) ?>"></label>
    <label>Background <input type="color" name="background" value="<?= h($d['background']) ?>"></label>
    <label title="Separator and label background">Accent <input type="color" name="accent" value="<?= h($d['accent']) ?>"></label>
    <label class="check"><input type="checkbox" name="transparent" value="1" <?= $d['transparent'] ? 'checked' : '' ?>> No background (show what is under the zone)</label>
  </div>
  <p class="muted small"><a href="<?= url(['p' => 'media', 'type' => 'text']) ?>#fonts">Add your own fonts</a>.</p>
</fieldset>

<fieldset class="text-group">
  <legend>Movement</legend>
  <div class="row wrap align-end">
    <label>Speed <select name="speed"><?= $opts(PP_TICKER_SPEEDS, (string)(float)$d['speed']) ?></select></label>
    <label>Direction <select name="direction"><?= $opts(['left' => 'Right to left ←', 'right' => 'Left to right →'], $d['direction']) ?></select></label>
    <label class="check"><input type="checkbox" name="once" value="1" <?= $d['once'] ? 'checked' : '' ?>> Play once per layout run</label>
  </div>
  <p class="muted small">The speed follows the text size, so the ticker looks the same on every screen. Give the
    ticker a long duration in the playlist (or make it the zone's only item): it then keeps scrolling without restarting.
    Play once: the content scrolls in, through and out one time each time the layout comes on screen, then only the
    background shows until the layout's next run.</p>
</fieldset>
