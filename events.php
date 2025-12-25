<?php
// events.php — JSON‑driven Events & Programs section with auto-split and optional filters
// JSON can be either:
// 1) Single list: { "Events": [ { day, "month-year", ... }, ... ] }
// 2) Two lists (legacy): { "Upcoming Events": [...], "Recent Impact": [...] }
// Place JSON at: /assets/data/events.json (adjust $jsonPath if needed)

$jsonPath = __DIR__ . '/assets/data/events.json';
$tz = new DateTimeZone('Asia/Kolkata');

function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function parseEventDate(string $day, string $monthYear, DateTimeZone $tz): ?DateTime {
  $day = ltrim($day, '0');
  $text = $day . ' ' . $monthYear; // e.g. "31 Oct 2025"
  $dt = DateTime::createFromFormat('j M Y', $text, $tz);
  return $dt ?: null;
}

function parseEventDateFromAny(array $e, DateTimeZone $tz): ?DateTime {
  $date = trim((string)($e['date'] ?? ''));
  if ($date !== '') {
    // Accept common Indian formats: DD/MM/YYYY, DD-MM-YYYY, DD.MM.YYYY
    $dt = DateTime::createFromFormat('!d/m/Y', $date, $tz)
       ?: DateTime::createFromFormat('!d-m-Y', $date, $tz)
       ?: DateTime::createFromFormat('!d.m.Y', $date, $tz);

    if ($dt instanceof DateTime) return $dt;

    // Also accept ISO if someone enters it
    $dtIso = DateTime::createFromFormat('!Y-m-d', $date, $tz);
    if ($dtIso instanceof DateTime) return $dtIso;

    return null; // invalid date string
  }

  // Legacy: day + month-year
  $day = (string)($e['day'] ?? '');
  $my  = (string)($e['month-year'] ?? '');
  if ($day === '' || $my === '') return null;

  $day = ltrim($day, '0');
  $text = $day . ' ' . $my; // e.g. "31 Oct 2025"
  $dt = DateTime::createFromFormat('j M Y', $text, $tz);

  return $dt ?: null;
}

/**
 * Best-effort line/col finder for JSON errors.
 * Returns [line, col] 1-based, or [null, null] if not possible.
 */
function jsonErrorLineCol(string $json): array {
  $errPos = null;

  // PHP doesn't expose error offset; we approximate by re-decoding progressively.
  // For typical config files, this is fast enough.
  $len = strlen($json);
  $step = max(256, (int)($len / 50));

  for ($i = $step; $i <= $len; $i += $step) {
    json_decode(substr($json, 0, $i), true);
    if (json_last_error() !== JSON_ERROR_NONE) { $errPos = $i; break; }
  }

  if ($errPos === null) {
    // Try full length to see if error exists at all
    json_decode($json, true);
    if (json_last_error() === JSON_ERROR_NONE) return [null, null];
    $errPos = $len;
  }

  $before = substr($json, 0, $errPos);
  $line = substr_count($before, "\n") + 1;
  $lastNl = strrpos($before, "\n");
  $col = ($lastNl === false) ? ($errPos + 1) : ($errPos - $lastNl);

  return [$line, $col];
}

function jsonErrorExcerpt(string $json, int $line, int $radiusLines = 2): string {
  $lines = preg_split("/\r\n|\n|\r/", $json);
  $idx = max(0, $line - 1);

  $start = max(0, $idx - $radiusLines);
  $end   = min(count($lines) - 1, $idx + $radiusLines);

  $out = [];
  for ($i = $start; $i <= $end; $i++) {
    $n = $i + 1;
    $prefix = ($n === $line) ? '>> ' : '   ';
    $out[] = $prefix . str_pad((string)$n, 3, ' ', STR_PAD_LEFT) . ' | ' . $lines[$i];
  }
  return implode("\n", $out);
}

function weekdayToIsoN(string $weekday): ?int {
  $map = [
    'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4,
    'friday' => 5, 'saturday' => 6, 'sunday' => 7,
  ];
  $k = strtolower(trim($weekday));
  return $map[$k] ?? null;
}

/**
 * Get the date of the nth weekday in a given month/year.
 * Example: 1st Sunday of Nov 2025.
 */
function nthWeekdayOfMonth(int $year, int $month, int $isoWeekday, int $nth, DateTimeZone $tz): ?DateTime {
  if ($nth < 1 || $nth > 5) return null;

  $first = new DateTime(sprintf('%04d-%02d-01', $year, $month), $tz);
  $first->setTime(0, 0, 0);

  $firstIso = (int)$first->format('N'); // 1=Mon .. 7=Sun
  $delta = ($isoWeekday - $firstIso + 7) % 7;
  $dayOfMonth = 1 + $delta + 7 * ($nth - 1);

  $daysInMonth = (int)$first->format('t');
  if ($dayOfMonth > $daysInMonth) return null;

  $dt = new DateTime(sprintf('%04d-%02d-%02d', $year, $month, $dayOfMonth), $tz);
  $dt->setTime(0, 0, 0);
  return $dt;
}

/**
 * Create a stable "unique key" so we can avoid duplicates.
 * Here: date + title (you can tweak).
 */
function eventKey(string $dateDMY, string $title, string $id = ''): string {
  $base = strtolower(trim($dateDMY)) . '|';
  if ($id !== '') return $base . 'id:' . strtolower(trim($id));
  return $base . 't:' . strtolower(trim($title));
}

function formatDMY(DateTime $dt): string { return $dt->format('d/m/Y'); }
function formatDay(DateTime $dt): string { return $dt->format('d'); }
function formatMonthYear(DateTime $dt): string { return $dt->format('M Y'); }

function loadEvents(string $path, DateTimeZone $tz): array {
  $out = ['events' => [], '_error' => null];

  if (!is_file($path)) {
    $out['_error'] = 'events.json not found at: ' . $path;
    return $out;
  }

  $raw = file_get_contents($path);
  if ($raw === false) {
    $out['_error'] = 'Unable to read events.json (file_get_contents failed).';
    return $out;
  }

  // Decode JSON
  $data = json_decode($raw, true);

  if (!is_array($data)) {
    $msg = json_last_error_msg();

    // Get approximate line/column + excerpt for friendlier debugging
    [$line, $col] = jsonErrorLineCol($raw);

    if ($line !== null) {
      $excerpt = jsonErrorExcerpt($raw, (int)$line, 2);
      $out['_error'] =
        "Invalid JSON: {$msg}. Approx at line {$line}, col {$col}.\n" .
        "----\n{$excerpt}\n----\n" .
        "Tip: Common causes are missing commas, extra commas, or unclosed quotes.";
    } else {
      $out['_error'] =
        "Invalid JSON: {$msg}. Tip: Check for missing commas, extra commas, or unclosed quotes.";
    }

    return $out;
  }

  // Accept either:
  // New schema: { "Events": [ ... ] }
  // Legacy schema: { "Upcoming Events": [...], "Recent Impact": [...] }
  $events = [];

  if (isset($data['Events']) && is_array($data['Events'])) {
    $events = $data['Events'];
  } else {
    $u = isset($data['Upcoming Events']) && is_array($data['Upcoming Events']) ? $data['Upcoming Events'] : [];
    $r = isset($data['Recent Impact']) && is_array($data['Recent Impact']) ? $data['Recent Impact'] : [];
    foreach ($u as $e) { if (is_array($e)) { $e['_origin'] = 'upcoming'; $events[] = $e; } }
    foreach ($r as $e) { if (is_array($e)) { $e['_origin'] = 'recent';   $events[] = $e; } }
  }

  // Build a set of keys for existing manual events (prevents duplicates)
  $existingKeys = [];
  foreach ($events as $e) {
    if (!is_array($e)) continue;
    $title = (string)($e['title'] ?? '');
    // Use your existing date parsing (supports DD/MM/YYYY in 'date')
    $dt = parseEventDateFromAny($e, $tz);
    if ($dt instanceof DateTime) {
      $mid = trim((string)($e['id'] ?? ''));
      if ($mid !== '') $existingKeys[eventKey(formatDMY($dt), $title, $mid)] = true;
    }
  }

  $recurrences = (isset($data['Recurrences']) && is_array($data['Recurrences'])) ? $data['Recurrences'] : [];
  $todayTs = (new DateTime('today', $tz))->getTimestamp();
  $now = new DateTime('now', $tz);
  $curYear = (int)$now->format('Y');
  $curMonth = (int)$now->format('m');

  // For each rule, generate upcoming instances (skip past dates)
// For each rule, generate upcoming instances (skip past dates)
foreach ($recurrences as $r) {
  if (!is_array($r)) continue;

  $rid = trim((string)($r['id'] ?? '')); // recommended
  $nth = (int)($r['nth'] ?? 0);
  $isoW = weekdayToIsoN((string)($r['weekday'] ?? ''));
  if ($nth < 1 || $nth > 5 || $isoW === null) continue;

  $monthsAhead = (int)($r['months_ahead'] ?? 3);
  if ($monthsAhead < 1) $monthsAhead = 1;
  if ($monthsAhead > 24) $monthsAhead = 24;

  $title = trim((string)($r['title'] ?? ''));
  if ($title === '') continue;

  $status = trim((string)($r['status'] ?? 'Scheduled'));

  $generated = 0;
  $offset = 0;

  while ($generated < $monthsAhead && $offset < 36) {
    $y = $curYear;
    $m = $curMonth + $offset;
    while ($m > 12) { $m -= 12; $y += 1; }

    $dt = nthWeekdayOfMonth($y, $m, $isoW, $nth, $tz);
    if ($dt instanceof DateTime) {
      $ts = $dt->getTimestamp();

      if ($ts >= $todayTs) {
        $dateDMY = formatDMY($dt);

        // Primary key: recurrence rule id (best) if present, else fallback to title
        $k = eventKey($dateDMY, $title, $rid);

        // Also keep title-based key to avoid duplicates vs manual events
        $kTitle = eventKey($dateDMY, $title);

        if (!isset($existingKeys[$k]) && !isset($existingKeys[$kTitle])) {
          $events[] = [
            'date' => $dateDMY,
            'title' => $title,
            'description' => (string)($r['description'] ?? ''),
            'location' => (string)($r['location'] ?? ''),
            'duration' => (string)($r['duration'] ?? ''),
            'status' => $status,
            '_origin' => 'recurrence',
          ];

          // Mark BOTH keys as existing
          $existingKeys[$k] = true;
          $existingKeys[$kTitle] = true;
        }

        $generated++;
      }
    }

    $offset++;
  }
}

  // Normalize and compute timestamps
  $norm = [];
  foreach ($events as $e) {
    if (!is_array($e)) continue;

    // Date support: either "date":"YYYY-MM-DD" or legacy day + month-year
    $dt  = parseEventDateFromAny($e, $tz);

    // If using ISO "date", optionally auto-fill legacy display fields if missing
    $day = (string)($e['day'] ?? '');
    $my  = (string)($e['month-year'] ?? '');
    if (($day === '' || $my === '') && $dt instanceof DateTime) {
      $day = $dt->format('d');      // "02"
      $my  = $dt->format('M Y');    // "Nov 2025"
    }

    $norm[] = [
      // keep both: ISO date (optional) + legacy display fields
      'date'       => (string)($e['date'] ?? ''), // optional
      'day'        => $day,
      'month-year' => $my,

      'title'       => (string)($e['title'] ?? ''),
      'description' => (string)($e['description'] ?? ''),
      'location'    => (string)($e['location'] ?? ''),
      'duration'    => (string)($e['duration'] ?? ''),
      'status'      => (string)($e['status'] ?? ''),

      '_ts'     => $dt ? $dt->getTimestamp() : null,
      '_date'   => $dt,
      '_origin' => (string)($e['_origin'] ?? ''),
    ];
  }

  $out['events'] = $norm;
  return $out;
}

function getInt(string $key, int $default, int $min = 0, int $max = 1000): int {
  $val = isset($_GET[$key]) ? (int)$_GET[$key] : $default;
  if ($val < $min) $val = $min;
  if ($val > $max) $val = $max;
  return $val;
}

$data = loadEvents($jsonPath, $tz);
$all  = $data['events'];

// Today at midnight (local tz) for consistent comparisons
$today = (new DateTime('today', $tz))->getTimestamp();

$upcoming = [];
$recent   = [];
foreach ($all as $e) {
  $ts = $e['_ts'];
  if ($ts === null) { // undated items treated as upcoming by default
    $upcoming[] = $e;
    continue;
  }
  if ($ts >= $today) $upcoming[] = $e; else $recent[] = $e;
}

// Sort buckets
usort($upcoming, fn($a,$b) => ($a['_ts'] ?? PHP_INT_MAX) <=> ($b['_ts'] ?? PHP_INT_MAX)); // ascending
usort($recent,   fn($a,$b) => ($b['_ts'] ?? -PHP_INT_MAX) <=> ($a['_ts'] ?? -PHP_INT_MAX)); // descending

// Optional filters via query string (?next=5&past=10). 0 means show all.
$nextLimit = getInt('next', 0, 0, 500);
$pastLimit = getInt('past', 0, 0, 500);
if ($nextLimit > 0) { $upcoming = array_slice($upcoming, 0, $nextLimit); }
if ($pastLimit > 0) { $recent   = array_slice($recent,   0, $pastLimit); }

// Helper to render one card
function renderCard(array $ev, bool $isRecent = false): void {
  $day   = esc((string)($ev['day'] ?? ''));
  $my    = esc((string)($ev['month-year'] ?? ''));
  $title = esc((string)($ev['title'] ?? ''));
  $desc  = esc((string)($ev['description'] ?? ''));
  $loc   = esc((string)($ev['location'] ?? ''));
  $dur   = esc((string)($ev['duration'] ?? ''));
  $status= trim((string)($ev['status'] ?? ($isRecent ? 'Completed' : '')));
  ?>
  <div class="event-card mb-4">
    <div class="d-flex">
      <div class="event-date"<?= $isRecent ? ' style="background: var(--accent-color)"' : '' ?>>
        <div class="day"><?= $day ?></div>
        <div class="month"><?= $my ?></div>
      </div>
      <div class="p-4 flex-grow-1">
        <h5 class="mb-2" style="color: var(--primary-color)"><?= $title ?></h5>
        <?php if ($desc !== ''): ?><p class="text-muted mb-2"><?= $desc ?></p><?php endif; ?>
        <small class="text-muted d-block">
          <?php if ($loc !== ''): ?><i class="bi bi-geo-alt me-1"></i><?= $loc ?><?php endif; ?>
          <?php if ($dur !== ''): ?><i class="bi bi-clock ms-3 me-1"></i><?= $dur ?><?php endif; ?>
        </small>
        <?php if ($status !== ''): ?>
          <small class="<?= $isRecent ? 'text-success' : 'text-info' ?> d-block mt-1">
            <i class="bi <?= $isRecent ? 'bi-check-circle' : 'bi-info-circle' ?> me-1"></i><?= esc($status) ?>
          </small>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php
}
?>

<!-- Events Section -->
<section id="eventsrp" class="py-5">
  <div class="container">
    <div class="section-title d-flex flex-wrap align-items-end justify-content-between gap-3">
      <div>
        <h2>Events &amp; Programs</h2>
        <p class="lead text-muted mb-0">Join us in our upcoming events and see how we're making a difference</p>
      </div>
      <!-- Simple filter UI (GET) -->
      <!-- <form method="get" class="d-flex align-items-center gap-2">
        <label class="form-label mb-0 small">Next
          <input type="number" min="0" step="1" name="next" class="form-control form-control-sm d-inline-block" style="width:6rem" value="<?= esc((string)$nextLimit) ?>">
        </label>
        <label class="form-label mb-0 small">Past
          <input type="number" min="0" step="1" name="past" class="form-control form-control-sm d-inline-block" style="width:6rem" value="<?= esc((string)$pastLimit) ?>">
        </label>
        <button class="btn btn-sm btn-primary" type="submit">Apply</button>
        <a class="btn btn-sm btn-outline-secondary" href="<?= esc(strtok($_SERVER['REQUEST_URI'],'?')) ?>">Reset</a>
      </form> -->
    </div>

    <?php if (!empty($data['_error'])): ?>
      <div class="alert alert-warning small mt-3"><pre class="mb-0"><?= esc($data['_error']) ?></pre></div>
    <?php endif; ?>

    <div class="row mt-4">
      <!-- Upcoming -->
      <div class="col-lg-6 mb-4">
        <h4 class="mb-4" style="color: var(--primary-color)">Upcoming Events</h4>
        <?php if (empty($upcoming)): ?>
          <div class="text-muted">No upcoming events listed.</div>
        <?php else: foreach ($upcoming as $ev) { renderCard($ev, false); } endif; ?>
      </div>

      <!-- Recent Impact -->
      <div class="col-lg-6">
        <h4 class="mb-4" style="color: var(--primary-color)">Recent Impact</h4>
        <?php if (empty($recent)): ?>
          <div class="text-muted">No recent items listed.</div>
        <?php else: foreach ($recent as $ev) { renderCard($ev, true); } endif; ?>
      </div>
    </div>
  </div>
</section>

