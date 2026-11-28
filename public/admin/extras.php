<?php
// The QuartzInk extras section of the admin page: wallpapers, overlays and
// fonts. Everything it adds lives on the server, not in the repo: files go to
// /extras/files/<id>/ and the list to /extras/catalog.json, which the public
// /extras/ page and QuartzInk dashboards read. The deploy only replaces files
// it uploaded itself, so these survive every deploy. Back them up now and then.
//
// Included by index.php; not a page of its own (.htaccess).

declare(strict_types=1);

// A sample of the font as an image, when GD can draw TrueType.
function make_font_preview(string $fontPath, string $family, string $dir): ?string
{
    if (!function_exists('imagettftext')) {
        return null;
    }
    $w = PREVIEW_WIDTH * 2;
    $h = 300;
    $image = imagecreatetruecolor($w, $h);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    $ink = imagecolorallocate($image, 17, 17, 17);
    $lines = [[54, $family], [30, 'The quick brown fox'], [30, 'jumps over the lazy dog.'], [24, 'AaBbCc 0123456789 “!?”']];
    $y = 20;
    foreach ($lines as [$size, $text]) {
        $box = @imagettfbbox($size, 0, $fontPath, $text);
        if (!$box) {
            imagedestroy($image);
            return null;
        }
        $y += $size + 22;
        imagettftext($image, $size, 0, 28, $y, $ink, $fontPath, $text);
    }
    $ok = imagepng($image, $dir . '/preview.png', 9);
    imagedestroy($image);
    return $ok ? 'preview.png' : null;
}

// ---- Actions ----------------------------------------------------------------

function add_item(): string
{
    $type = (string)($_POST['type'] ?? '');
    if (!isset(TYPES[$type])) {
        throw new RuntimeException('Choose wallpaper, overlay or font.');
    }
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') {
        throw new RuntimeException('Give it a name.');
    }
    $files = uploaded_files('files');
    if (!$files) {
        throw new RuntimeException('Choose a file to upload.');
    }
    if ($type !== 'font' && count($files) > 1) {
        throw new RuntimeException('Upload one image at a time.');
    }

    $allowed = TYPES[$type]['exts'];
    $limit = $type === 'font' ? MAX_FONT_BYTES : MAX_IMAGE_BYTES;
    foreach ($files as $file) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException($file['name'] . ' ' . upload_error_text($file['error']) . '.');
        }
        $ext = ext_of($file['name']);
        if (!in_array($ext, $allowed, true)) {
            throw new RuntimeException($file['name'] . ': ' . TYPES[$type]['label'] . 's must be ' . implode(', ', $allowed) . '.');
        }
        if ($file['size'] > $limit) {
            throw new RuntimeException($file['name'] . ' is over ' . ($limit >> 20) . ' MB.');
        }
        if ($type === 'font') {
            if (!font_signature_ok($file['tmp'], $ext)) {
                throw new RuntimeException($file['name'] . " doesn't look like a font file.");
            }
        } else {
            $info = @getimagesize($file['tmp']);
            if (!$info || ($type === 'overlay' && $info[2] !== IMAGETYPE_PNG)) {
                throw new RuntimeException($file['name'] . " doesn't look like " . ($type === 'overlay' ? 'a PNG.' : 'an image.'));
            }
        }
    }

    ensure_files_dir();
    $taken = array_column(read_catalog()['items'], 'id');
    $base = slugify($name);
    $id = $base;
    for ($n = 2; in_array($id, $taken, true) || is_dir(FILES_DIR . '/' . $id); $n++) {
        $id = $base . '-' . $n;
    }
    $dir = FILES_DIR . '/' . $id;
    if (!mkdir($dir, 0755)) {
        throw new RuntimeException('Could not create a folder for it.');
    }

    try {
        $stored = [];
        $usedNames = [];
        foreach ($files as $file) {
            $fileName = safe_file_name($file['name']);
            if (strtolower($fileName) === 'preview.jpg' || strtolower($fileName) === 'preview.png') {
                $fileName = 'file-' . $fileName;
            }
            while (isset($usedNames[strtolower($fileName)])) {
                $fileName = '_' . $fileName;
            }
            $usedNames[strtolower($fileName)] = true;
            if (!move_uploaded_file($file['tmp'], $dir . '/' . $fileName)) {
                throw new RuntimeException('Could not save ' . $file['name'] . '.');
            }
            $stored[] = $fileName;
        }

        $item = [
            'id' => $id,
            'type' => $type,
            'name' => $name,
            'credit' => trim((string)($_POST['credit'] ?? '')),
            'creditUrl' => trim((string)($_POST['creditUrl'] ?? '')),
            'license' => trim((string)($_POST['license'] ?? '')),
            'added' => gmdate('Y-m-d'),
            'preview' => null,
            'files' => [],
        ];
        if ($item['creditUrl'] !== '' && !preg_match('#^https?://#i', $item['creditUrl'])) {
            $item['creditUrl'] = 'https://' . $item['creditUrl'];
        }

        if ($type === 'font') {
            // The device installs fonts by family folder, named [A-Za-z0-9_-].
            $family = trim((string)($_POST['family'] ?? '')) ?: $name;
            $item['family'] = (string)preg_replace('/[^A-Za-z0-9_-]/', '_', $family);
            $sample = null;
            foreach ($stored as $fileName) {
                if (in_array(ext_of($fileName), ['ttf', 'otf'], true) && $sample === null) {
                    $sample = $fileName;
                }
            }
            if ($sample !== null) {
                $preview = make_font_preview($dir . '/' . $sample, $name, $dir);
                $item['preview'] = $preview ? catalog_url($id, $preview) : null;
            }
        } else {
            $info = getimagesize($dir . '/' . $stored[0]);
            $item['width'] = $info[0];
            $item['height'] = $info[1];
            $preview = make_image_preview($dir . '/' . $stored[0], $dir, $type === 'overlay');
            $item['preview'] = $preview ? catalog_url($id, $preview) : null;
        }
        foreach ($stored as $fileName) {
            $item['files'][] = [
                'name' => $fileName,
                'url' => catalog_url($id, $fileName),
                'size' => filesize($dir . '/' . $fileName),
                'format' => ext_of($fileName),
            ];
        }

        update_catalog(function (array $items) use ($item) {
            array_unshift($items, $item);
            return $items;
        });
    } catch (Throwable $e) {
        remove_dir($dir);
        throw $e;
    }

    // The X3 needs .cpfont files; make them unless they came with the upload.
    $hasCpfont = in_array('cpfont', array_column($item['files'], 'format'), true);
    if ($type === 'font' && !$hasCpfont && font_sources($item) && github_token() !== null) {
        try {
            start_conversion($item);
            return 'Added ' . $name . '. Converting it for the X3; this takes a few minutes.';
        } catch (Throwable $e) {
            return 'Added ' . $name . ', but ' . lcfirst($e->getMessage());
        }
    }
    return 'Added ' . $name . '.';
}

function convert_item(): string
{
    $id = (string)($_POST['id'] ?? '');
    foreach (read_catalog()['items'] as $item) {
        if ($item['id'] === $id) {
            start_conversion($item);
            return 'Converting ' . $item['name'] . ' for the X3; this takes a few minutes.';
        }
    }
    throw new RuntimeException('That item is gone.');
}

// What the item list says about a font's .cpfont files.
function conversion_status(array $item, array $conversions): ?array
{
    if ($item['type'] !== 'font' || !font_sources($item)) {
        return null;
    }
    $hasCpfont = in_array('cpfont', array_column($item['files'], 'format'), true);
    $conversion = $conversions[$item['id']] ?? null;
    if ($conversion && $conversion['state'] === 'running' && time() - $conversion['at'] < CONVERT_STALE_SECONDS) {
        return ['text' => 'Converting for the X3…', 'class' => 'pending', 'button' => null];
    }
    if ($conversion && $conversion['state'] === 'failed') {
        return ['text' => $conversion['message'] ?: 'Conversion failed.', 'class' => 'bad', 'button' => 'Try again'];
    }
    if ($conversion && $conversion['state'] === 'running') {
        return ['text' => 'The conversion never reported back.', 'class' => 'bad', 'button' => 'Try again'];
    }
    if ($hasCpfont) {
        return ['text' => 'Ready for the X3', 'class' => 'good', 'button' => 'Reconvert'];
    }
    return ['text' => 'No X3 version yet', 'class' => 'bad', 'button' => 'Convert for the X3'];
}

function edit_item(): string
{
    $id = (string)($_POST['id'] ?? '');
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') {
        throw new RuntimeException('The name cannot be empty.');
    }
    $found = false;
    update_catalog(function (array $items) use ($id, $name, &$found) {
        foreach ($items as &$item) {
            if ($item['id'] !== $id) {
                continue;
            }
            $found = true;
            $item['name'] = $name;
            $item['credit'] = trim((string)($_POST['credit'] ?? ''));
            $url = trim((string)($_POST['creditUrl'] ?? ''));
            $item['creditUrl'] = ($url !== '' && !preg_match('#^https?://#i', $url)) ? 'https://' . $url : $url;
            $item['license'] = trim((string)($_POST['license'] ?? ''));
        }
        return $items;
    });
    if (!$found) {
        throw new RuntimeException('That item is gone.');
    }
    return 'Saved ' . $name . '.';
}

function delete_item(): string
{
    $id = (string)($_POST['id'] ?? '');
    $name = null;
    update_catalog(function (array $items) use ($id, &$name) {
        return array_filter($items, function ($item) use ($id, &$name) {
            if ($item['id'] === $id) {
                $name = $item['name'];
                return false;
            }
            return true;
        });
    });
    if ($name === null) {
        throw new RuntimeException('That item is gone.');
    }
    if (preg_match('/^[a-z0-9-]+$/', $id)) {
        remove_dir(FILES_DIR . '/' . $id);
    }
    update_conversions(function (array &$conversions) use ($id) {
        unset($conversions[$id]);
    });
    return 'Deleted ' . $name . '.';
}

// ---- The section --------------------------------------------------------------

function extras_view(): void
{
    $catalog = read_catalog();
    $conversions = read_conversions();
    $canConvert = github_token() !== null;
    $maxUpload = (string)ini_get('upload_max_filesize');
    ?>
  <form class="card" method="post" enctype="multipart/form-data">
    <h2>Add to the gallery</h2>
    <label for="type">Type</label>
    <select id="type" name="type">
      <option value="wallpaper">Wallpaper (JPG, PNG, WebP or BMP)</option>
      <option value="overlay">Overlay (transparent PNG, 480 × 800 works on every device)</option>
      <option value="font">Font (TTF or OTF)</option>
    </select>
    <div class="grid2">
      <div>
        <label for="name">Name</label>
        <input type="text" id="name" name="name" required maxlength="80">
      </div>
      <div id="familyField" hidden>
        <label for="family">Family name on the device</label>
        <input type="text" id="family" name="family" maxlength="40" placeholder="Same as the name" pattern="[A-Za-z0-9_\- ]*">
      </div>
    </div>
    <div class="grid2">
      <div>
        <label for="credit">Credit (artist or designer)</label>
        <input type="text" id="credit" name="credit" maxlength="80">
      </div>
      <div>
        <label for="creditUrl">Credit link</label>
        <input type="url" id="creditUrl" name="creditUrl" maxlength="200" placeholder="https://">
      </div>
    </div>
    <label for="license">License</label>
    <input type="text" id="license" name="license" maxlength="80" placeholder="e.g. SIL Open Font License, CC BY 4.0, Used with permission">
    <label for="files">File<span id="filesPlural" hidden>s</span></label>
    <input type="file" id="files" name="files[]" required>
    <p class="note" id="fileNote">Upload the full-size image; each device resizes it for its own screen. Up to <?= h($maxUpload) ?> per file on this server.</p>
    <input type="hidden" name="action" value="add">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="section" value="extras">
    <div class="actions"><button class="primary">Add</button></div>
  </form>

  <section class="card">
    <h2><?= count($catalog['items']) ?> in the gallery</h2>
    <div class="items">
      <?php foreach ($catalog['items'] as $item): ?>
        <article class="item">
          <?php if (!empty($item['preview'])): ?>
            <img class="thumb" src="/extras/<?= h($item['preview']) ?>" alt="">
          <?php else: ?>
            <div class="thumb none">No preview</div>
          <?php endif; ?>
          <div>
            <strong><?= h($item['name']) ?></strong><span class="tag"><?= h(TYPES[$item['type']]['label'] ?? $item['type']) ?></span>
            <p class="note">
              <?= h($item['credit'] ? 'By ' . $item['credit'] : 'No credit') ?><?= $item['license'] ? ' · ' . h($item['license']) : '' ?> · added <?= h($item['added']) ?>
              · <?= h(implode(', ', array_column($item['files'], 'name'))) ?>
            </p>
            <?php $status = conversion_status($item, $conversions); ?>
            <?php if ($status): ?>
              <form method="post" class="convert">
                <span class="status <?= h($status['class']) ?>"><?= h($status['text']) ?></span>
                <?php if ($status['button'] && $canConvert): ?>
                  <input type="hidden" name="id" value="<?= h($item['id']) ?>">
                  <input type="hidden" name="action" value="convert">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="section" value="extras">
                  <button><?= h($status['button']) ?></button>
                <?php endif; ?>
              </form>
            <?php endif; ?>
            <details>
              <summary>Edit</summary>
              <form method="post">
                <div class="grid2">
                  <div><label>Name</label><input type="text" name="name" value="<?= h($item['name']) ?>" required maxlength="80"></div>
                  <div><label>License</label><input type="text" name="license" value="<?= h($item['license']) ?>" maxlength="80"></div>
                  <div><label>Credit</label><input type="text" name="credit" value="<?= h($item['credit']) ?>" maxlength="80"></div>
                  <div><label>Credit link</label><input type="url" name="creditUrl" value="<?= h($item['creditUrl']) ?>" maxlength="200"></div>
                </div>
                <input type="hidden" name="id" value="<?= h($item['id']) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="section" value="extras">
                <div class="actions">
                  <button class="primary" name="action" value="edit">Save</button>
                  <button class="danger" name="action" value="delete" formnovalidate onclick="return confirm('Delete <?= h(addslashes($item['name'])) ?> from the gallery?')">Delete</button>
                </div>
              </form>
            </details>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
  <script>
    // Fonts take several files (styles, and .cpfont packs for the X3).
    const type = document.getElementById('type');
    const files = document.getElementById('files');
    const accept = { wallpaper: '.jpg,.jpeg,.png,.webp,.bmp', overlay: '.png', font: '.ttf,.otf,.cpfont' };
    const notes = {
      wallpaper: 'Upload the full-size image; each device resizes it for its own screen.',
      overlay: 'A transparent PNG. Made at 480 × 800 it fits the X4, X4 Pro and Picco and stretches to the X3.',
      font: <?= json_encode($canConvert
        ? 'Choose all the styles at once (Regular, Bold, Italic…). The X3 version (.cpfont) is made automatically.'
        : 'Choose all the styles at once (Regular, Bold, Italic…). Add .cpfont files too so it installs on the X3.') ?>,
    };
    function syncType() {
      const font = type.value === 'font';
      files.multiple = font;
      files.accept = accept[type.value];
      document.getElementById('familyField').hidden = !font;
      document.getElementById('filesPlural').hidden = !font;
      document.getElementById('fileNote').textContent = notes[type.value] + ' Up to <?= h($maxUpload) ?> per file on this server.';
    }
    type.addEventListener('change', syncType);
    syncType();
  </script>
<?php
}
