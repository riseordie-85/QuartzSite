<?php
// The Stats section of the admin page: the counter's daily totals (see
// /count/hit.php and the public page /counts/), plus each app's GitHub
// download totals.

declare(strict_types=1);

require_once __DIR__ . '/../count/lib/count.php';

const STATS_RANGES = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last year'];
// Apps with downloads on GitHub, in suite order.
const STATS_REPOS = [
    'Quartz Gallery' => 'riseordie-85/QuartzGallery',
    'Quartz Editor' => 'riseordie-85/QuartzEditor',
    'Quartz Launcher' => 'riseordie-85/QuartzLauncher',
    'Quartz Notes' => 'riseordie-85/Quartz-Notes',
    'Quartz Reader' => 'riseordie-85/QuartzReader',
    'QuartzInk' => 'riseordie-85/QuartzInk',
];
const STATS_GITHUB_CACHE = COUNT_DATA_DIR . '/github-downloads.json';

// Each app's downloads across all its releases, cached for an hour.
function stats_github_downloads(): array
{
    if (is_file(STATS_GITHUB_CACHE) && filemtime(STATS_GITHUB_CACHE) > time() - 3600) {
        $cached = json_decode((string)file_get_contents(STATS_GITHUB_CACHE), true);
        if (is_array($cached)) {
            return $cached;
        }
    }
    $out = [];
    foreach (STATS_REPOS as $name => $repo) {
        $headers = ['User-Agent: quartz-site-stats', 'Accept: application/vnd.github+json'];
        if (function_exists('github_token') && github_token()) {
            $headers[] = 'Authorization: Bearer ' . github_token();
        }
        $ch = curl_init("https://api.github.com/repos/$repo/releases?per_page=100");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => $headers]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $releases = $status === 200 ? json_decode((string)$body, true) : null;
        if (!is_array($releases)) {
            $out[$name] = null;
            continue;
        }
        $total = 0;
        $latest = null;
        foreach ($releases as $r) {
            if (!empty($r['draft']) || !empty($r['prerelease'])) {
                continue;
            }
            $sum = 0;
            foreach ($r['assets'] ?? [] as $a) {
                $sum += (int)($a['download_count'] ?? 0);
            }
            $total += $sum;
            $latest = $latest ?? ['tag' => (string)($r['tag_name'] ?? ''), 'downloads' => $sum];
        }
        $out[$name] = ['repo' => $repo, 'total' => $total, 'latest' => $latest];
    }
    // Only remember a complete answer, so a GitHub hiccup is retried on the next visit.
    if (!in_array(null, $out, true) && (is_dir(COUNT_DATA_DIR) || @mkdir(COUNT_DATA_DIR, 0755, true))) {
        @file_put_contents(STATS_GITHUB_CACHE, json_encode($out));
    }
    return $out;
}

function stats_top(array $metric, int $limit = 12, bool $skipStar = true): array
{
    if ($skipStar) {
        unset($metric['*']);
    }
    arsort($metric);
    return array_slice($metric, 0, $limit, true);
}

function stats_label(string $metric, string $key): string
{
    if ($metric === 'countries' || $metric === 'regions') {
        $parts = explode('|', $key, 2);
        return $parts[1] ?? $parts[0];
    }
    if ($metric === 'pages' || $metric === 'landing') {
        return $key === '/' ? 'Home' : $key;
    }
    return $key;
}

// A table of keys with counts and bars showing their share.
function stats_table(string $title, string $metric, array $totals, int $limit = 12, string $empty = 'Nothing yet.'): void
{
    $rows = stats_top($totals[$metric] ?? [], $limit);
    $sum = array_sum($totals[$metric] ?? []) - (int)($totals[$metric]['*'] ?? 0);
    echo '<div class="card st-table"><h3>' . h($title) . '</h3>';
    if (!$rows) {
        echo '<p class="note">' . h($empty) . '</p></div>';
        return;
    }
    echo '<ol>';
    foreach ($rows as $key => $n) {
        $pct = $sum > 0 ? round($n / $sum * 100) : 0;
        echo '<li><span class="st-bar" style="width:' . max(2, $pct) . '%"></span>'
            . '<span class="st-key">' . h(stats_label($metric, (string)$key)) . '</span>'
            . '<span class="st-n">' . number_format($n) . ' <small>' . $pct . '%</small></span></li>';
    }
    echo '</ol></div>';
}

// Visits as bars and page views as a line, one column per day.
function stats_chart(array $daily): void
{
    $days = array_keys($daily);
    $visits = array_map(fn($d) => (int)($daily[$d]['visits']['*'] ?? 0), $days);
    $views = array_map(fn($d) => (int)($daily[$d]['views']['*'] ?? 0), $days);
    $max = max(1, max($views ?: [0]), max($visits ?: [0]));
    $n = count($days);
    $w = 900;
    $h = 220;
    $pad = 28;
    $col = ($w - $pad * 2) / max(1, $n);
    $y = fn($v) => $h - $pad - ($v / $max) * ($h - $pad * 2);
    echo '<svg class="st-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Visits and page views per day">';
    foreach ([0.25, 0.5, 0.75, 1] as $g) {
        $gy = $y($max * $g);
        echo '<line x1="' . $pad . '" x2="' . ($w - $pad) . '" y1="' . $gy . '" y2="' . $gy . '" class="st-grid"/>';
        echo '<text x="' . ($pad - 6) . '" y="' . ($gy + 4) . '" class="st-axis" text-anchor="end">' . round($max * $g) . '</text>';
    }
    $points = [];
    foreach ($days as $i => $d) {
        $x = $pad + $i * $col;
        $bh = ($visits[$i] / $max) * ($h - $pad * 2);
        echo '<rect x="' . ($x + $col * 0.18) . '" y="' . ($h - $pad - $bh) . '" width="' . max(1, $col * 0.64) . '" height="' . $bh . '" rx="2" class="st-visit"><title>' . h($d) . ': ' . $visits[$i] . ' visits, ' . $views[$i] . ' page views</title></rect>';
        $points[] = round($x + $col / 2, 1) . ',' . round($y($views[$i]), 1);
        if ($n <= 31 || $i % (int)ceil($n / 12) === 0) {
            $label = (new DateTime($d))->format($n <= 31 ? 'j' : 'M j');
            echo '<text x="' . ($x + $col / 2) . '" y="' . ($h - 8) . '" class="st-axis" text-anchor="middle">' . h($label) . '</text>';
        }
    }
    echo '<polyline points="' . implode(' ', $points) . '" class="st-views"/>';
    echo '</svg>';
}

function stats_view(): void
{
    $range = (int)($_GET['range'] ?? 30);
    if (!isset(STATS_RANGES[$range])) {
        $range = 30;
    }
    $data = count_load($range);
    $t = $data['totals'];
    $visits = (int)($t['visits']['*'] ?? 0);
    $views = (int)($t['views']['*'] ?? 0);
    $clicks = (int)($t['clicks']['*'] ?? 0);
    $hasGeo = is_file(COUNT_GEO_DB);
    $us = array_filter($t['regions'] ?? [], fn($k) => strpos((string)$k, 'US|') === 0, ARRAY_FILTER_USE_KEY);
    $other = array_filter($t['regions'] ?? [], fn($k) => !strpos((string)$k, 'US|') === 0, ARRAY_FILTER_USE_KEY);
    ?>
    <style>
      .st-ranges { display: flex; gap: 0.4rem; flex-wrap: wrap; margin-bottom: 1rem; }
      .st-ranges a { text-decoration: none; padding: 0.35rem 0.85rem; border-radius: 999px; border: 1px solid var(--line); color: var(--muted); font-size: 0.9rem; }
      .st-ranges a[aria-current] { color: var(--text); border-color: var(--stone); background: rgb(179 156 240 / 0.15); }
      .st-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.75rem; margin-bottom: 1.25rem; }
      .st-kpis div { background: var(--raised); border: 1px solid var(--line); border-radius: 16px; padding: 0.9rem 1rem; }
      .st-kpis b { display: block; font-size: 1.7rem; font-weight: 450; }
      .st-kpis span { color: var(--muted); font-size: 0.85rem; }
      .st-chart { width: 100%; height: auto; display: block; }
      .st-grid { stroke: var(--line); }
      .st-axis { fill: var(--muted); font-size: 11px; }
      .st-visit { fill: #b39cf0; opacity: 0.85; }
      .st-views { fill: none; stroke: #f2c66d; stroke-width: 2.5; stroke-linejoin: round; }
      .st-legend { display: flex; gap: 1.2rem; font-size: 0.85rem; color: var(--muted); margin-top: 0.4rem; }
      .st-legend i { display: inline-block; width: 0.8rem; height: 0.8rem; border-radius: 3px; margin-right: 0.35rem; vertical-align: -1px; }
      .st-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 1.25rem; }
      .st-table h3 { font-weight: 450; font-size: 1.05rem; margin: 0 0 0.6rem; }
      .st-table ol { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.3rem; }
      .st-table li { position: relative; display: flex; justify-content: space-between; gap: 1rem; padding: 0.35rem 0.6rem; border-radius: 8px; overflow: hidden; font-size: 0.92rem; }
      .st-bar { position: absolute; inset: 0 auto 0 0; background: rgb(179 156 240 / 0.16); border-radius: 8px; }
      .st-key, .st-n { position: relative; }
      .st-key { overflow-wrap: anywhere; }
      .st-n { white-space: nowrap; }
      .st-n small { color: var(--muted); margin-left: 0.3rem; }
      .st-dl { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
      .st-dl td, .st-dl th { padding: 0.45rem 0.4rem; border-bottom: 1px solid var(--line); text-align: left; }
      .st-dl th { color: var(--muted); font-weight: 400; }
      .st-dl td.n { text-align: right; }
      @media (max-width: 700px) { .st-kpis { grid-template-columns: 1fr 1fr; } .st-grid2 { grid-template-columns: 1fr; } }
    </style>

    <nav class="st-ranges" aria-label="Range">
      <?php foreach (STATS_RANGES as $days => $label): ?>
        <a href="?section=stats&amp;range=<?= $days ?>"<?= $days === $range ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="st-kpis">
      <div><b><?= number_format($visits) ?></b><span>Visits</span></div>
      <div><b><?= number_format($views) ?></b><span>Page views</span></div>
      <div><b><?= $visits ? number_format($views / $visits, 1) : '0' ?></b><span>Pages per visit</span></div>
      <div><b><?= number_format($clicks) ?></b><span>Button clicks</span></div>
    </div>

    <div class="card">
      <?php stats_chart($data['daily']); ?>
      <div class="st-legend"><span><i style="background:#b39cf0"></i>Visits</span><span><i style="background:#f2c66d"></i>Page views</span></div>
    </div>

    <div class="st-grid2">
      <?php stats_table('Pages', 'pages', $t); ?>
      <?php stats_table('Where visits start', 'landing', $t); ?>
      <?php stats_table('Buttons', 'clicks', $t, 20, 'No clicks yet.'); ?>
      <?php stats_table('Came from', 'referrers', $t); ?>
      <?php stats_table('Countries', 'countries', $t, 12, $hasGeo ? 'Nothing yet.' : 'The location database isn\'t on the server yet. The next deploy adds it.'); ?>
      <?php stats_table('US states', 'regions', ['regions' => $us], 12); ?>
      <?php stats_table('Devices', 'devices', $t); ?>
      <?php stats_table('Systems', 'systems', $t); ?>
      <?php stats_table('Browsers', 'browsers', $t); ?>
      <?php stats_table('Screen widths', 'widths', $t); ?>
      <?php if ($other): stats_table('Other regions', 'regions', ['regions' => $other], 12); endif; ?>
    </div>

    <div class="card">
      <h2>App downloads on GitHub</h2>
      <table class="st-dl">
        <tr><th>App</th><th>Latest release</th><th class="n">Latest</th><th class="n">All time</th></tr>
        <?php foreach (stats_github_downloads() as $name => $info): ?>
          <tr>
            <td><?= h($name) ?></td>
            <?php if ($info === null): ?>
              <td colspan="3" class="note">Couldn't reach GitHub.</td>
            <?php elseif (!$info['latest']): ?>
              <td colspan="3" class="note">No release yet.</td>
            <?php else: ?>
              <td><?= h($info['latest']['tag']) ?></td>
              <td class="n"><?= number_format($info['latest']['downloads']) ?></td>
              <td class="n"><?= number_format($info['total']) ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </table>
      <p class="note">Every release file, from GitHub's own counts. Updated hourly.</p>
    </div>

    <p class="note">
      Only daily totals are kept, with no cookies and no addresses. Browsers that ask not to be tracked aren't counted.
      Visitors can read exactly what's counted at <a href="/counts/">/counts/</a>.
      Days are counted in Mountain time. <a href="https://db-ip.com">IP Geolocation by DB-IP</a>.
    </p>
    <?php
}
