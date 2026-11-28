<?php
// Shared by the counter (hit.php) and the admin page's Stats section.
//
// Everything is kept as daily totals: one small JSON file per day in data/days/,
// shaped { metric: { key: count } }. Nothing per visitor is ever written.

declare(strict_types=1);

const COUNT_DATA_DIR = __DIR__ . '/../data';
const COUNT_DAYS_DIR = COUNT_DATA_DIR . '/days';
const COUNT_GEO_DB = COUNT_DATA_DIR . '/geo.mmdb';
// Days are counted in Tim's time zone, so "today" in the dashboard matches his day.
const COUNT_TIMEZONE = 'America/Denver';

function count_day(?int $time = null): string
{
    $d = new DateTime('@' . ($time ?? time()));
    $d->setTimezone(new DateTimeZone(COUNT_TIMEZONE));
    return $d->format('Y-m-d');
}

// Adds 1 to each [metric, key] pair in today's file, under a lock.
function count_add(array $pairs): void
{
    if (!$pairs) {
        return;
    }
    if (!is_dir(COUNT_DAYS_DIR) && !@mkdir(COUNT_DAYS_DIR, 0755, true) && !is_dir(COUNT_DAYS_DIR)) {
        return;
    }
    $path = COUNT_DAYS_DIR . '/' . count_day() . '.json';
    $fh = @fopen($path, 'c+');
    if (!$fh) {
        return;
    }
    try {
        if (!flock($fh, LOCK_EX)) {
            return;
        }
        $raw = stream_get_contents($fh);
        $data = $raw ? json_decode($raw, true) : [];
        if (!is_array($data)) {
            $data = [];
        }
        foreach ($pairs as [$metric, $key]) {
            $data[$metric][$key] = (int)($data[$metric][$key] ?? 0) + 1;
        }
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        fflush($fh);
        flock($fh, LOCK_UN);
    } finally {
        fclose($fh);
    }
}

// Sums the daily files for the last $days days (today included).
// Returns ['totals' => {metric: {key: n}}, 'daily' => {date: {metric: {key: n}}}].
function count_load(int $days): array
{
    $totals = [];
    $daily = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $day = count_day(time() - $i * 86400);
        $daily[$day] = [];
        $path = COUNT_DAYS_DIR . '/' . $day . '.json';
        if (!is_file($path)) {
            continue;
        }
        $data = json_decode((string)file_get_contents($path), true);
        if (!is_array($data)) {
            continue;
        }
        $daily[$day] = $data;
        foreach ($data as $metric => $keys) {
            if (!is_array($keys)) {
                continue;
            }
            foreach ($keys as $key => $n) {
                $totals[$metric][$key] = ($totals[$metric][$key] ?? 0) + (int)$n;
            }
        }
    }
    return ['totals' => $totals, 'daily' => $daily];
}

// ---- Sorting a browser's description into broad groups ------------------------

function count_device(string $ua, bool $touch, int $width): string
{
    if (preg_match('~iPad|Tablet|PlayBook|Silk|Kindle|SM-T\d|SM-X\d|Lenovo TB|Nexus (7|9|10)~i', $ua)) {
        return 'Tablet';
    }
    if (preg_match('~Android~i', $ua) && !preg_match('~Mobile~i', $ua)) {
        return 'Tablet';
    }
    if (preg_match('~Mobi|iPhone|iPod|Android.*Mobile|Windows Phone~i', $ua)) {
        // Unfolded foldables report as phones but show a wide, near-square screen.
        return ($touch && $width >= 600) ? 'Foldable (open) or small tablet' : 'Phone';
    }
    // iPads ask for the desktop site but have touch screens.
    if (preg_match('~Macintosh~i', $ua) && $touch) {
        return 'Tablet';
    }
    return 'Desktop';
}

function count_os(string $ua): string
{
    if (preg_match('~Android~i', $ua)) return 'Android';
    if (preg_match('~iPhone|iPad|iPod~i', $ua)) return 'iOS / iPadOS';
    if (preg_match('~CrOS~i', $ua)) return 'ChromeOS';
    if (preg_match('~Windows~i', $ua)) return 'Windows';
    if (preg_match('~Mac OS X|Macintosh~i', $ua)) return 'macOS';
    if (preg_match('~Linux~i', $ua)) return 'Linux';
    return 'Other';
}

function count_browser(string $ua): string
{
    if (preg_match('~SamsungBrowser~i', $ua)) return 'Samsung Internet';
    if (preg_match('~Edg(e|A|iOS)?/~i', $ua)) return 'Edge';
    if (preg_match('~OPR/|Opera~i', $ua)) return 'Opera';
    if (preg_match('~Vivaldi~i', $ua)) return 'Vivaldi';
    if (preg_match('~Brave~i', $ua)) return 'Brave';
    if (preg_match('~Firefox|FxiOS~i', $ua)) return 'Firefox';
    if (preg_match('~Chrome|CriOS~i', $ua)) return 'Chrome';
    if (preg_match('~Safari~i', $ua)) return 'Safari';
    return 'Other';
}

function count_width(int $w): string
{
    if ($w <= 0) return 'Unknown';
    if ($w < 600) return 'Under 600 px';
    if ($w < 900) return '600–899 px';
    if ($w < 1200) return '900–1199 px';
    if ($w < 1600) return '1200–1599 px';
    return '1600 px and up';
}

// Country and state for an address, from the location database on this server.
// The address itself is never written anywhere.
function count_place(string $ip): array
{
    if ($ip === '' || !is_file(COUNT_GEO_DB)) {
        return ['Unknown', null];
    }
    try {
        require_once __DIR__ . '/MaxMind/Db/Reader/InvalidDatabaseException.php';
        require_once __DIR__ . '/MaxMind/Db/Reader/UnsupportedPlatformException.php';
        require_once __DIR__ . '/MaxMind/Db/Reader/Util.php';
        require_once __DIR__ . '/MaxMind/Db/Reader/Decoder.php';
        require_once __DIR__ . '/MaxMind/Db/Reader/Metadata.php';
        require_once __DIR__ . '/MaxMind/Db/Reader.php';
        $reader = new MaxMind\Db\Reader(COUNT_GEO_DB);
        $rec = $reader->get($ip);
        $reader->close();
    } catch (Throwable $e) {
        return ['Unknown', null];
    }
    if (!is_array($rec)) {
        return ['Unknown', null];
    }
    $code = (string)($rec['country']['iso_code'] ?? '');
    $name = (string)($rec['country']['names']['en'] ?? '');
    if ($code === '') {
        return ['Unknown', null];
    }
    $country = $code . '|' . ($name !== '' ? $name : $code);
    $region = (string)($rec['subdivisions'][0]['names']['en'] ?? '');
    return [$country, $region !== '' ? $code . '|' . $region : null];
}
