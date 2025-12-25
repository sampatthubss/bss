<?php
define('APP_RUNNING', true);
include __DIR__ . '/header.php';

// ---------- ver() helper ----------
if (!function_exists('ver')) {
  function ver(string $relPath): string {
    $abs = __DIR__ . '/' . ltrim($relPath, '/');
    $v   = is_file($abs) ? (string)filemtime($abs) : (string)time();
    $sep = (strpos($relPath, '?') !== false) ? '&' : '?';
    return $relPath . $sep . 'v=' . $v;
  }
}

// ---------- Load JSON ----------
$jsonPath = __DIR__ . '/video-gallery.json';
$list = [];
if (is_file($jsonPath)) {
  $raw = file_get_contents($jsonPath);
  $list = json_decode($raw, true);
  if (!is_array($list)) $list = [];
}

// ---------- Build items ----------
$videoTypes = [
  'mp4'  => 'video/mp4',
  'webm' => 'video/webm',
  'ogv'  => 'video/ogg',
  'ogg'  => 'video/ogg',
];
$posterExts = ['webp','jpg','jpeg','png'];

$items = []; // normalized list

foreach ($list as $i => $row) {
  if (!is_array($row)) continue;

  $folder = rtrim($row['folder'] ?? '', '/');
  if ($folder === '') continue;

  $sources = [];
  if (!empty($row['sources']) && is_array($row['sources'])) {
    foreach ($row['sources'] as $nm) {
      $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION));
      if (!isset($videoTypes[$ext])) continue;
      $rel = $folder . '/' . $nm;
      if (is_file(__DIR__ . '/' . $rel)) {
        $sources[] = ['url' => $rel, 'type' => $videoTypes[$ext], 'prio' => array_search($ext, ['mp4','webm','ogv','ogg'], true)];
      }
    }
  } elseif (!empty($row['name'])) {
    $nm  = $row['name'];
    $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION));
    if (isset($videoTypes[$ext])) {
      $rel = $folder . '/' . $nm;
      if (is_file(__DIR__ . '/' . $rel)) {
        $sources[] = ['url' => $rel, 'type' => $videoTypes[$ext], 'prio' => array_search($ext, ['mp4','webm','ogv','ogg'], true)];
      }
      // (Optional) also include sibling formats if they exist
      foreach (['webm','ogv','ogg'] as $alt) {
        $sibling = preg_replace('/\.\w+$/', '.' . $alt, $nm);
        $rel2 = $folder . '/' . $sibling;
        if (is_file(__DIR__ . '/' . $rel2)) {
          $sources[] = ['url' => $rel2, 'type' => $videoTypes[$alt], 'prio' => array_search($alt, ['mp4','webm','ogv','ogg'], true)];
        }
      }
    }
  }

  if (!$sources) continue;
  usort($sources, fn($a,$b) => ($a['prio'] <=> $b['prio']));
  foreach ($sources as &$s) unset($s['prio']);

  // Poster
  $poster = null;
  if (!empty($row['poster'])) {
    $p = $folder . '/' . ltrim($row['poster'], '/');
    if (is_file(__DIR__ . '/' . $p)) $poster = $p;
  } else {
    // try same basename as the first source
    $first = basename($sources[0]['url']);
    $base  = preg_replace('/\.\w+$/', '', $first);
    foreach ($posterExts as $pe) {
      $try = $folder . '/' . $base . '.' . $pe;
      if (is_file(__DIR__ . '/' . $try)) { $poster = $try; break; }
    }
  }

  // Captions
  $captions = null;
  if (!empty($row['captions'])) {
    $c = $folder . '/' . ltrim($row['captions'], '/');
    if (is_file(__DIR__ . '/' . $c)) $captions = $c;
  } else {
    $first = basename($sources[0]['url']);
    $base  = preg_replace('/\.\w+$/', '', $first);
    $try   = $folder . '/' . $base . '.vtt';
    if (is_file(__DIR__ . '/' . $try)) $captions = $try;
  }

  $items[] = [
    'title'       => (string)($row['title'] ?? 'Event Video'),
    'description' => (string)($row['description'] ?? ''),
    'alt'         => (string)($row['alt'] ?? 'Event Video'),
    'poster'      => $poster,
    'captions'    => $captions,
    'sources'     => $sources,
  ];
}

// ---------- Render ----------
?>
<section id="portfolio" class="portfolio section">
  <div class="container section-title" data-aos="fade-up">
    <h2>Our Video Gallery</h2>
    <p>Highlights and memories from our events</p>
  </div>

  <div class="container" data-aos="fade-up" data-aos-delay="100">
    <div class="isotope-layout" data-default-filter="*" data-layout="fitRows" data-sort="original-order">
      <div class="row gy-4 portfolio-grid isotope-container" data-aos="fade-up" data-aos-delay="200">

        <?php if ($items): ?>
<?php foreach ($items as $it): ?>
  <?php
    $title  = htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8');
    $desc   = htmlspecialchars($it['description'], ENT_QUOTES, 'UTF-8');
    $alt    = htmlspecialchars($it['alt'], ENT_QUOTES, 'UTF-8');
    $poster = $it['poster']   ? ver($it['poster']) : null;
    $cap    = $it['captions'] ? ver($it['captions']) : null;

    // NEW: choose a primary playable source and put it on the <video src="">
    $firstSrcUrl = null; $firstSrcType = null;
    if (!empty($it['sources'])) {
      $firstSrcUrl  = ver($it['sources'][0]['url']);             // cache-busted
      $firstSrcType = $it['sources'][0]['type'];                  // e.g., video/mp4
    }
  ?>
  <div class="col-lg-6 col-md-6 portfolio-item isotope-item">
    <div class="portfolio-card">
      <div class="image-container">
        <video
          class="w-100"
          style="border-radius:12px;display:block"
          controls
          preload="metadata"
          playsinline
          <?= $poster ? 'poster="'.htmlspecialchars($poster, ENT_QUOTES, 'UTF-8').'"' : '' ?>
          <?= $firstSrcUrl ? 'src="'.htmlspecialchars($firstSrcUrl, ENT_QUOTES, 'UTF-8').'"' : '' ?>  <!-- NEW -->
        >
          <?php if ($firstSrcUrl && $firstSrcType): ?>
            <!-- NEW: also include the first source explicitly (some browsers prefer sources list) -->
            <source src="<?= htmlspecialchars($firstSrcUrl, ENT_QUOTES, 'UTF-8') ?>" type="<?= htmlspecialchars($firstSrcType, ENT_QUOTES, 'UTF-8') ?>">
          <?php endif; ?>

          <?php if (!empty($it['sources'])): ?>
            <?php foreach (array_slice($it['sources'], 1) as $s): // other formats as fallbacks ?>
              <?php $srcOut = ver($s['url']); ?>
              <source src="<?= htmlspecialchars($srcOut, ENT_QUOTES, 'UTF-8') ?>" type="<?= htmlspecialchars($s['type'], ENT_QUOTES, 'UTF-8') ?>">
            <?php endforeach; ?>
          <?php endif; ?>

          <?php if ($cap): ?>
            <track src="<?= htmlspecialchars($cap, ENT_QUOTES, 'UTF-8') ?>" kind="captions" srclang="en" label="English">
          <?php endif; ?>

          Your browser does not support the video tag.
        </video>
      </div>
      <div class="content">
        <h3><?= $title ?></h3>
        <?php if ($desc): ?><p><?= $desc ?></p><?php endif; ?>
      </div>
    </div>
    
  </div>
<?php endforeach; ?>

          <?php else: ?>
          <div class="col-12">
            <div class="alert alert-info mb-0">No videos listed in <code>video-gallery.json</code>.</div>
          </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>
