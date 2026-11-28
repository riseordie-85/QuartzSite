<?php
// The site's counter. Pages send a tiny note here when they're viewed and when
// a named button is used. Only daily totals are kept (see lib/count.php and the
// public page /counts/). No cookies, no addresses, nothing per visitor.

declare(strict_types=1);

require __DIR__ . '/lib/count.php';

header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=utf-8');

function done(int $code = 204): void
{
    http_response_code($code);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    done(405);
}
// Browsers asking not to be tracked aren't counted at all.
if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1') {
    done();
}
// Only this site's own pages can report here.
$host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$from = (string)($_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
if ($host === '' || strtolower((string)parse_url($from, PHP_URL_HOST)) !== preg_replace('~:\d+$~', '', $host)) {
    done();
}
$ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
if ($ua === '' || preg_match('~bot|crawl|spider|slurp|preview|headless|lighthouse|pagespeed|pingdom|uptime|monitor|curl|wget|python|java/|httpclient|okhttp|go-http~i', $ua)) {
    done();
}

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 2048), true);
if (!is_array($in)) {
    done(400);
}

$pairs = [];
$type = (string)($in['t'] ?? '');

if ($type === 'view') {
    $path = (string)parse_url((string)($in['p'] ?? '/'), PHP_URL_PATH);
    $path = strtolower(substr($path, 0, 100));
    if (!preg_match('~^/[a-z0-9/_.\-]*$~', $path)) {
        done(400);
    }
    $pairs[] = ['views', '*'];
    $pairs[] = ['pages', $path];

    // The first page of a visit also records where it came from and what it was viewed on.
    if (!empty($in['v'])) {
        $pairs[] = ['visits', '*'];
        $pairs[] = ['landing', $path];

        $ref = strtolower((string)($in['r'] ?? ''));
        $ref = preg_replace('~^www\.~', '', $ref);
        $pairs[] = ['referrers', preg_match('~^[a-z0-9.\-]{1,100}$~', $ref) ? $ref : '(direct or unknown)'];

        $width = max(0, min(10000, (int)($in['w'] ?? 0)));
        $touch = !empty($in['touch']);
        $pairs[] = ['devices', count_device($ua, $touch, $width)];
        $pairs[] = ['systems', count_os($ua)];
        $pairs[] = ['browsers', count_browser($ua)];
        $pairs[] = ['widths', count_width($width)];

        [$country, $region] = count_place((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        $pairs[] = ['countries', $country];
        if ($region !== null) {
            $pairs[] = ['regions', $region];
        }
    }
} elseif ($type === 'click') {
    $name = strtolower((string)($in['n'] ?? ''));
    if (!preg_match('~^[a-z0-9][a-z0-9:._\-]{0,79}$~', $name)) {
        done(400);
    }
    $pairs[] = ['clicks', '*'];
    $pairs[] = ['clicks', $name];
} else {
    done(400);
}

count_add($pairs);
done();
