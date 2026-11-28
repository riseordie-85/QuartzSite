<?php
// The Quartz Launcher themes section of the admin page. A theme is the file
// Quartz saves under Settings > Themes > Save your look as a theme
// ("quartz-launcher-theme"), with a name, an optional description and credit,
// and optional screenshots. Files go to /themes/files/<id>/ and the list to
// /themes/catalog.json, which the public /themes/ page reads. Like the extras,
// they live only on the server: the deploy never touches them.
//
// Included by index.php; not a page of its own (.htaccess).

declare(strict_types=1);

const THEME_FORMAT = 'quartz-launcher-theme';
const THEME_CATALOG_FORMAT = 'quartz-launcher-themes';
const MAX_THEME_BYTES = 24 * 1024 * 1024;
const MAX_SHOTS = 6;
const SHOT_WIDTH = 720;
const THEME_WALL_WIDTH = 600;

function read_themes(): array
{
    return read_catalog_at(THEME_CATALOG_PATH, THEME_CATALOG_FORMAT);
}

function update_themes(callable $change): void
{
    update_catalog_at(THEME_CATALOG_PATH, THEME_CATALOG_FORMAT, $change);
}

function theme_url(string $id, string $file): string
{
    return 'files/' . rawurlencode($id) . '/' . rawurlencode($file);
}

// An Android color (a signed 32-bit ARGB number, as Quartz stores it) as #rrggbb.
function android_hex($value): ?string
{
    if (!is_numeric($value)) {
        return null;
    }
    return sprintf('#%06x', ((int)$value) & 0xFFFFFF);
}

// Reads an uploaded theme file and checks it's one: returns the decoded JSON.
function read_theme_upload(array $file): array
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException($file['name'] . ' ' . upload_error_text($file['error']) . '.');
    }
    if ($file['size'] > MAX_THEME_BYTES) {
        throw new RuntimeException($file['name'] . ' is over ' . (MAX_THEME_BYTES >> 20) . ' MB.');
    }
    $json = json_decode((string)file_get_contents($file['tmp']), true, 64);
    if (!is_array($json)) {
        throw new RuntimeException($file['name'] . " isn't a theme file (it isn't JSON).");
    }
    $format = (string)($json['format'] ?? '');
    if ($format === 'quartz-launcher-settings') {
        throw new RuntimeException($file['name'] . " is a full backup, not a theme. In Quartz, use Settings > Themes > Save your look as a theme.");
    }
    if ($format !== THEME_FORMAT) {
        throw new RuntimeException($file['name'] . " isn't a Quartz Launcher theme file.");
    }
    if (!empty($json['assetImages']) || !empty($json['assetFonts'])) {
        throw new RuntimeException($file['name'] . " is one of the app's built-in copies, which leaves its photo and fonts out. Upload the file Quartz saves instead.");
    }
    return $json;
}

// What the gallery shows about a theme without opening it: the wallpaper (its
// photo, made small, or its colors), a few of its colors, and its fonts.
function theme_details(array $json, string $dir): array
{
    $settings = is_array($json['settings'] ?? null) ? $json['settings'] : [];
    $main = is_array($json['wallpaper']['main'] ?? null) ? $json['wallpaper']['main'] : [];

    $colors = [];
    foreach ((array)($main['colors'] ?? []) as $c) {
        if (($hex = android_hex($c)) !== null) {
            $colors[] = $hex;
        }
    }
    $wall = [
        'kind' => (string)($main['kind'] ?? 'GRADIENT'),
        'solid' => android_hex($main['solid'] ?? null),
        'colors' => array_slice($colors, 0, 5),
        'angle' => (int)($main['angle'] ?? 135),
    ];

    // The photo, if it has one: a small JPEG for the gallery
    $photo = null;
    $image = (string)($main['image'] ?? '');
    $images = is_array($json['images'] ?? null) ? $json['images'] : [];
    // (A gradient or color wallpaper can still carry the photo it had before: only a photo wallpaper shows it)
    if (($main['kind'] ?? '') === 'IMAGE' && $image !== '' && isset($images[$image]) && is_string($images[$image])) {
        $bytes = base64_decode($images[$image], true);
        $tmp = tempnam(sys_get_temp_dir(), 'qwall');
        if ($bytes !== false && $bytes !== '' && $tmp !== false) {
            file_put_contents($tmp, $bytes);
            if (@getimagesize($tmp)) {
                $photo = make_image_preview($tmp, $dir, false, THEME_WALL_WIDTH, 'wallpaper.jpg');
            }
        }
        if ($tmp !== false) {
            @unlink($tmp);
        }
    }

    $palette = [];
    foreach (['look.panelColor', 'widget.color', 'widget.accent', 'look.iconBgColor', 'dock.color2'] as $key) {
        $hex = isset($settings[$key]) ? android_hex($settings[$key]) : null;
        if ($hex !== null && !in_array($hex, $palette, true)) {
            $palette[] = $hex;
        }
    }

    $fonts = [];
    // Fonts named, not carried: one from the maker's list on the phone it was made on ("phone:"), which other
    // phones may not have, and one you added ("user:") when the file holds no fonts at all
    $phoneFonts = [];
    $hasFontFiles = is_array($json['fonts'] ?? null) && count($json['fonts']) > 0;
    foreach (['font.home', 'font.dock', 'font.drawer', 'font.widgets'] as $key) {
        $id = (string)($settings[$key] ?? '');
        if (preg_match('/^(user|family|phone):(.+)$/', $id, $m)) {
            $name = $m[2];
            if ($m[1] === 'phone' || ($m[1] === 'user' && !$hasFontFiles)) {
                $phoneFonts[] = (string)preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name);
            }
        } elseif ($id === 'outfit') {
            $name = 'Outfit';
        } else {
            continue; // The phone's own font
        }
        // A font's family name can run its words together ("PoetsenOne"): spaced for reading
        $name = (string)preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name);
        if (!in_array($name, $fonts, true)) {
            $fonts[] = $name;
        }
    }

    return [
        'wall' => $wall,
        'wallpaper' => $photo,
        'palette' => $palette,
        'fonts' => $fonts,
        'phoneFonts' => array_values(array_unique($phoneFonts)),
        'cover' => isset($json['wallpaper']['cover']),
    ];
}

// Screenshots: each becomes a JPEG up to 720 wide. Returns [file name, width, height] for each.
function save_shots(array $files, string $dir): array
{
    if (count($files) > MAX_SHOTS) {
        throw new RuntimeException('Up to ' . MAX_SHOTS . ' screenshots.');
    }
    $shots = [];
    try {
        foreach ($files as $i => $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException($file['name'] . ' ' . upload_error_text($file['error']) . '.');
            }
            if ($file['size'] > MAX_IMAGE_BYTES || !@getimagesize($file['tmp'])) {
                throw new RuntimeException($file['name'] . " doesn't look like an image (or is over " . (MAX_IMAGE_BYTES >> 20) . ' MB).');
            }
            $name = make_image_preview($file['tmp'], $dir, false, SHOT_WIDTH, 'shot-' . ($i + 1) . '-' . bin2hex(random_bytes(3)) . '.jpg');
            if ($name === null) {
                throw new RuntimeException($file['name'] . " couldn't be read (JPG, PNG or WebP up to 40 megapixels work).");
            }
            $info = getimagesize($dir . '/' . $name);
            $shots[] = [$name, (int)$info[0], (int)$info[1]];
        }
    } catch (Throwable $e) {
        // None of this set is kept when one of them fails
        foreach ($shots as $s) {
            @unlink($dir . '/' . $s[0]);
        }
        throw $e;
    }
    return $shots;
}

function credit_link(string $url): string
{
    $url = trim($url);
    return ($url !== '' && !preg_match('#^https?://#i', $url)) ? 'https://' . $url : $url;
}

function theme_add(): array
{
    $themeFiles = uploaded_files('theme');
    if (!$themeFiles) {
        throw new RuntimeException('Choose the theme file.');
    }
    $json = read_theme_upload($themeFiles[0]);
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') {
        $name = trim((string)($json['name'] ?? ''));
    }
    if ($name === '') {
        throw new RuntimeException('Give it a name.');
    }
    $name = mb_substr($name, 0, 60);

    ensure_files_dir(THEME_FILES_DIR);
    $taken = array_column(read_themes()['items'], 'id');
    $base = slugify($name);
    $id = $base;
    for ($n = 2; in_array($id, $taken, true) || is_dir(THEME_FILES_DIR . '/' . $id); $n++) {
        $id = $base . '-' . $n;
    }
    $dir = THEME_FILES_DIR . '/' . $id;
    if (!mkdir($dir, 0755)) {
        throw new RuntimeException('Could not create a folder for it.');
    }

    try {
        // The file keeps the name you give it, so it reads well in Downloads
        $json['name'] = $name;
        $fileName = $id . '.quartz-theme.json';
        if (file_put_contents($dir . '/' . $fileName, json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) {
            throw new RuntimeException('Could not save the theme file.');
        }
        $details = theme_details($json, $dir);
        $shots = save_shots(uploaded_files('shots'), $dir);
        $item = [
            'id' => $id,
            'name' => $name,
            'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 800),
            'credit' => trim((string)($_POST['credit'] ?? '')),
            'creditUrl' => credit_link((string)($_POST['creditUrl'] ?? '')),
            'added' => gmdate('Y-m-d'),
            'updated' => gmdate('Y-m-d'),
            'file' => ['name' => $fileName, 'url' => theme_url($id, $fileName), 'size' => filesize($dir . '/' . $fileName)],
            'shots' => array_map(function ($s) use ($id) {
                return ['url' => theme_url($id, $s[0]), 'width' => $s[1], 'height' => $s[2]];
            }, $shots),
            'wallpaper' => $details['wallpaper'] ? theme_url($id, $details['wallpaper']) : null,
            'wall' => $details['wall'],
            'palette' => $details['palette'],
            'fonts' => $details['fonts'],
            'phoneFonts' => $details['phoneFonts'],
            'cover' => $details['cover'],
        ];
        // New themes go at the end; Move up puts one earlier
        update_themes(function (array $items) use ($item) {
            $items[] = $item;
            return $items;
        });
    } catch (Throwable $e) {
        remove_dir($dir);
        throw $e;
    }
    return [
        'Added ' . $name . '.' . font_warning($item['phoneFonts']),
        (bool)$item['phoneFonts'],
    ];
}

function theme_edit(): array
{
    $id = (string)($_POST['id'] ?? '');
    if (!preg_match('/^[a-z0-9-]+$/', $id) || !is_dir(THEME_FILES_DIR . '/' . $id)) {
        throw new RuntimeException('That theme is gone.');
    }
    $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60);
    if ($name === '') {
        throw new RuntimeException('The name cannot be empty.');
    }
    $dir = THEME_FILES_DIR . '/' . $id;

    // A new theme file or new screenshots, if any were chosen; written first, so a bad upload changes nothing
    $newTheme = null;
    $themeFiles = uploaded_files('theme');
    if ($themeFiles) {
        $json = read_theme_upload($themeFiles[0]);
        $json['name'] = $name;
        $newTheme = $json;
    }
    $shotFiles = uploaded_files('shots');
    $newShots = $shotFiles ? save_shots($shotFiles, $dir) : null;
    $dropShots = !empty($_POST['dropShots']);

    $found = false;
    $oldShots = [];
    update_themes(function (array $items) use ($id, $name, $dir, $newTheme, $newShots, $dropShots, &$found, &$oldShots) {
        foreach ($items as &$item) {
            if ($item['id'] !== $id) {
                continue;
            }
            $found = true;
            $renamed = $item['name'] !== $name;
            $item['name'] = $name;
            $item['description'] = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 800);
            $item['credit'] = trim((string)($_POST['credit'] ?? ''));
            $item['creditUrl'] = credit_link((string)($_POST['creditUrl'] ?? ''));
            $path = $dir . '/' . $item['file']['name'];
            if ($newTheme !== null) {
                if (file_put_contents($path, json_encode($newTheme, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) {
                    throw new RuntimeException('Could not save the new theme file.');
                }
                @unlink($dir . '/wallpaper.jpg');
                $details = theme_details($newTheme, $dir);
                $item['wallpaper'] = $details['wallpaper'] ? theme_url($id, $details['wallpaper']) . '?v=' . time() : null;
                $item['wall'] = $details['wall'];
                $item['palette'] = $details['palette'];
                $item['fonts'] = $details['fonts'];
                $item['phoneFonts'] = $details['phoneFonts'];
                $item['cover'] = $details['cover'];
                $item['updated'] = gmdate('Y-m-d');
            } elseif ($renamed) {
                // The name inside the file follows, so Quartz shows the new one when it's loaded
                $json = json_decode((string)file_get_contents($path), true);
                if (is_array($json)) {
                    $json['name'] = $name;
                    file_put_contents($path, json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                }
                $item['updated'] = gmdate('Y-m-d');
            }
            clearstatcache(true, $path);
            $item['file']['size'] = filesize($path);
            if ($newShots !== null || $dropShots) {
                $oldShots = $item['shots'];
                $item['shots'] = array_map(function ($s) use ($id) {
                    return ['url' => theme_url($id, $s[0]), 'width' => $s[1], 'height' => $s[2]];
                }, $newShots ?? []);
            }
        }
        return $items;
    });
    if (!$found) {
        // The screenshots just made have nowhere to go
        foreach ($newShots ?? [] as $s) {
            @unlink($dir . '/' . $s[0]);
        }
        throw new RuntimeException('That theme is gone.');
    }
    foreach ($oldShots as $shot) {
        $file = basename(rawurldecode((string)$shot['url']));
        if (preg_match('/^shot-[0-9a-z-]+\.jpg$/', $file)) {
            @unlink($dir . '/' . $file);
        }
    }
    $phoneFonts = [];
    foreach (read_themes()['items'] as $item) {
        if ($item['id'] === $id) {
            $phoneFonts = $item['phoneFonts'] ?? [];
        }
    }
    return ['Saved ' . $name . '.' . ($newTheme !== null ? font_warning($phoneFonts) : ''), $newTheme !== null && count($phoneFonts) > 0];
}

function theme_move(): string
{
    $id = (string)($_POST['id'] ?? '');
    $up = ($_POST['dir'] ?? '') === 'up';
    update_themes(function (array $items) use ($id, $up) {
        $items = array_values($items);
        foreach ($items as $i => $item) {
            if ($item['id'] === $id) {
                $j = $up ? $i - 1 : $i + 1;
                if ($j >= 0 && $j < count($items)) {
                    [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
                }
                break;
            }
        }
        return $items;
    });
    return 'Moved.';
}

function theme_delete(): string
{
    $id = (string)($_POST['id'] ?? '');
    $name = null;
    update_themes(function (array $items) use ($id, &$name) {
        return array_filter($items, function ($item) use ($id, &$name) {
            if ($item['id'] === $id) {
                $name = $item['name'];
                return false;
            }
            return true;
        });
    });
    if ($name === null) {
        throw new RuntimeException('That theme is gone.');
    }
    if (preg_match('/^[a-z0-9-]+$/', $id)) {
        remove_dir(THEME_FILES_DIR . '/' . $id);
    }
    return 'Deleted ' . $name . '.';
}

// What the admin page says when a theme names fonts it doesn't carry.
function font_warning(array $names): string
{
    if (!$names) {
        return '';
    }
    $list = implode(', ', $names);
    return ' Heads up: it uses ' . $list . ', which ' . (count($names) === 1 ? "isn't" : "aren't") . ' inside the file. '
        . "Phones without it show the default font instead. To fix that, add the font under Quartz's Fonts › Your fonts, "
        . 'choose it there, then save the theme again.';
}

/** @return string|array{0: string, 1: bool} a message, or a message and whether it's a warning */
function themes_action(string $action)
{
    switch ($action) {
        case 'add':
            return theme_add();
        case 'edit':
            return theme_edit();
        case 'move':
            return theme_move();
        case 'delete':
            return theme_delete();
    }
    throw new RuntimeException('Unknown action.');
}

// How the gallery draws a theme with no photo or screenshot: its wallpaper colors.
function theme_wall_css(array $item): string
{
    $wall = $item['wall'] ?? [];
    $colors = array_values(array_filter((array)($wall['colors'] ?? []), function ($c) {
        return is_string($c) && preg_match('/^#[0-9a-f]{6}$/', $c);
    }));
    if (($wall['kind'] ?? '') === 'SOLID' && !empty($wall['solid']) && preg_match('/^#[0-9a-f]{6}$/', $wall['solid'])) {
        return $wall['solid'];
    }
    if (count($colors) >= 2) {
        return 'linear-gradient(' . (int)($wall['angle'] ?? 135) . 'deg, ' . implode(', ', $colors) . ')';
    }
    return $colors[0] ?? '#27223a';
}

// ---- The section --------------------------------------------------------------

function themes_view(): void
{
    $catalog = read_themes();
    $count = count($catalog['items']);
    $maxUpload = (string)ini_get('upload_max_filesize');
    ?>
  <form class="card" method="post" enctype="multipart/form-data">
    <h2>Add a theme</h2>
    <label for="theme">Theme file</label>
    <input type="file" id="theme" name="theme[]" accept=".json,application/json" required>
    <p class="note">The file Quartz saves under Settings › Themes › Save your look as a theme. Its photo and fonts come with it.</p>
    <div class="grid2">
      <div>
        <label for="tname">Name</label>
        <input type="text" id="tname" name="name" maxlength="60" placeholder="The name in the file">
      </div>
      <div></div>
      <div>
        <label for="tcredit">Credit (designer)</label>
        <input type="text" id="tcredit" name="credit" maxlength="80">
      </div>
      <div>
        <label for="tcreditUrl">Credit link</label>
        <input type="url" id="tcreditUrl" name="creditUrl" maxlength="200" placeholder="https://">
      </div>
    </div>
    <label for="tdescription">Description <span class="optional">(optional)</span></label>
    <textarea id="tdescription" name="description" maxlength="800" rows="3" placeholder="What it's like, where the wallpaper's from, what goes well with it…"></textarea>
    <label for="shots">Screenshots <span class="optional">(optional, up to <?= MAX_SHOTS ?>)</span></label>
    <input type="file" id="shots" name="shots[]" accept="image/*" multiple>
    <p class="note">Your home screen with the theme on. The first one leads in the gallery; without any, it shows the theme's wallpaper. Up to <?= h($maxUpload) ?> per file on this server.</p>
    <input type="hidden" name="action" value="add">
    <input type="hidden" name="section" value="themes">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div class="actions"><button class="primary">Add theme</button></div>
  </form>

  <section class="card">
    <h2><?= $count ?> theme<?= $count === 1 ? '' : 's' ?> in the gallery</h2>
    <p class="note" style="margin:-0.5rem 0 1rem">In this order on the site.</p>
    <div class="items">
      <?php foreach ($catalog['items'] as $i => $item): ?>
        <?php
          $thumb = $item['shots'][0]['url'] ?? ($item['wallpaper'] ?? null);
        ?>
        <article class="item">
          <?php if ($thumb): ?>
            <img class="thumb photo" src="/themes/<?= h($thumb) ?>" alt="">
          <?php else: ?>
            <div class="thumb photo" style="background: <?= h(theme_wall_css($item)) ?>"></div>
          <?php endif; ?>
          <div>
            <strong><?= h($item['name']) ?></strong>
            <?php if (!empty($item['palette'])): ?>
              <span class="swatches"><?php foreach ($item['palette'] as $c): ?><i style="background: <?= h($c) ?>"></i><?php endforeach; ?></span>
            <?php endif; ?>
            <p class="note">
              <?= h(!empty($item['credit']) ? 'By ' . $item['credit'] : 'No credit') ?>
              · added <?= h($item['added']) ?><?= ($item['updated'] ?? $item['added']) !== $item['added'] ? ', updated ' . h($item['updated']) : '' ?>
              · <?= h($item['file']['size'] >= 1048576 ? number_format($item['file']['size'] / 1048576, 1) . ' MB' : max(1, (int)round($item['file']['size'] / 1024)) . ' KB') ?>
              · <?= count($item['shots']) ?> screenshot<?= count($item['shots']) === 1 ? '' : 's' ?>
              <?= !empty($item['fonts']) ? ' · ' . h(implode(', ', $item['fonts'])) : '' ?>
            </p>
            <?php if (!empty($item['phoneFonts'])): ?>
              <p class="warn">Uses <?= h(implode(', ', $item['phoneFonts'])) ?>, which <?= count($item['phoneFonts']) === 1 ? "isn't" : "aren't" ?> inside the file: phones without it show the default font.</p>
            <?php endif; ?>
            <?php if (!empty($item['description'])): ?><p class="desc"><?= h($item['description']) ?></p><?php endif; ?>
            <form method="post" class="inline">
              <input type="hidden" name="id" value="<?= h($item['id']) ?>">
              <input type="hidden" name="action" value="move">
              <input type="hidden" name="section" value="themes">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <button name="dir" value="up" <?= $i === 0 ? 'disabled' : '' ?>>Move up</button>
              <button name="dir" value="down" <?= $i === $count - 1 ? 'disabled' : '' ?>>Move down</button>
            </form>
            <details>
              <summary>Edit</summary>
              <form method="post" enctype="multipart/form-data">
                <div class="grid2">
                  <div><label>Name</label><input type="text" name="name" value="<?= h($item['name']) ?>" required maxlength="60"></div>
                  <div></div>
                  <div><label>Credit</label><input type="text" name="credit" value="<?= h($item['credit'] ?? '') ?>" maxlength="80"></div>
                  <div><label>Credit link</label><input type="url" name="creditUrl" value="<?= h($item['creditUrl'] ?? '') ?>" maxlength="200"></div>
                </div>
                <label>Description <span class="optional">(optional)</span></label>
                <textarea name="description" maxlength="800" rows="3"><?= h($item['description'] ?? '') ?></textarea>
                <label>New theme file <span class="optional">(optional: replaces this one)</span></label>
                <input type="file" name="theme[]" accept=".json,application/json">
                <label>New screenshots <span class="optional">(optional: replace these)</span></label>
                <input type="file" name="shots[]" accept="image/*" multiple>
                <?php if ($item['shots']): ?>
                  <label class="check"><input type="checkbox" name="dropShots" value="1"> Remove the screenshots</label>
                <?php endif; ?>
                <input type="hidden" name="id" value="<?= h($item['id']) ?>">
                <input type="hidden" name="section" value="themes">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <div class="actions">
                  <button class="primary" name="action" value="edit">Save</button>
                  <button class="danger" name="action" value="delete" formnovalidate onclick="return confirm(<?= h(json_encode('Delete ' . $item['name'] . ' from the gallery?')) ?>)">Delete</button>
                </div>
              </form>
            </details>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
<?php
}
