<?php require_once __DIR__ . '/includes/helpers.php'; ?>

<?php
$iniPath = __DIR__ . '/assets/content/vision-mission.ini';

$fallback = [
  'section' => [
    'title' => 'Bharath Seva Sangh',
    'subtitle' => 'Our Vision & Mission Just Checking',
    'p1' => 'To nurture underprivileged children as responsible citizens & inspire them to give back to the society.',
    'p2' => 'To lend a helping hand to needy and under privileged children of our society.',
    'p3' => "At Sampattu, we believe in 'Vasudhaiva Kutumbakam' - the world is one family. The core values which guide this family are -",
    'b1' => 'Compassion',
    'b2' => 'Faith',
    'b3' => 'Team work',
    'b4' => 'Confidence',
  ]
];

$ini = load_ini($iniPath, $fallback);
$sec = is_array($ini['section'] ?? null) ? $ini['section'] : $fallback['section'];

$title = is_string($sec['title'] ?? null) ? $sec['title'] : $fallback['section']['title'];
$subtitle = is_string($sec['subtitle'] ?? null) ? $sec['subtitle'] : $fallback['section']['subtitle'];

$paragraphs = extract_numbered($sec, 'p');
$bullets = extract_numbered($sec, 'b');

if (empty($paragraphs)) $paragraphs = extract_numbered($fallback['section'], 'p');
if (empty($bullets)) $bullets = extract_numbered($fallback['section'], 'b');

?>

<!-- About 3 Section -->
      <section id="about-3" class="about-3 section">
        <!-- Section Title -->
        <div class="container section-title" data-aos="fade-up">
          <h2><?= e($title) ?></h2>
          <p><?= e($subtitle) ?></p>
        </div>
        <!-- End Section Title -->
        <div class="container">
          <div class="row gy-4 justify-content-between align-items-center">
            <div
              class="col-lg-6 order-lg-2 position-relative"
              data-aos="zoom-out"
            >
              <?php
              function ver(string $relPath): string {
                  $abs = __DIR__ . '/' . ltrim($relPath, '/');
                  $v = is_file($abs) ? (string)filemtime($abs) : (string)time();
                  $sep = (strpos($relPath, '?') !== false) ? '&' : '?';
                  return $relPath . $sep . 'v=' . $v;
                }

                // Auto image loader for Vision & Mission
                $folderRel = 'assets/img/visionmission';
                $folderAbs = __DIR__ . '/' . $folderRel;

                // Preferred names (made by the script)
                $sizes = [640, 1280]; // add 1920 if you generate it
                $webpSrcsetParts = [];
                $jpegSrcsetParts = [];
                foreach ($sizes as $w) {
                  $webp = "$folderRel/VisionMission-$w.webp";
                  $jpg  = "$folderRel/VisionMission-$w.jpg";
                  if (is_file(__DIR__ . '/' . $webp)) $webpSrcsetParts[] = ver($webp) . "$webp {$w}w";
                  if (is_file(__DIR__ . '/' . $jpg))  $jpegSrcsetParts[] = ver($jpg)  . "$jpg {$w}w";
                }

                // Choose default fallback src
                $defaultSrc = null;
                // Prefer 1280 JPG, then 1280 WebP, else the largest available, else newest file in folder
                $pref = ["$folderRel/VisionMission-1280.jpg", "$folderRel/VisionMission-1280.webp"];
                foreach ($pref as $p) {
                  if (is_file(__DIR__ . '/' . $p)) { $defaultSrc = $p; break; }
                }
                if (!$defaultSrc) {
                  foreach (array_reverse($sizes) as $w) {
                    $tryJ = "$folderRel/VisionMission-$w.jpg";
                    $tryW = "$folderRel/VisionMission-$w.webp";
                    if (is_file(__DIR__ . '/' . $tryJ)) { $defaultSrc = $tryJ; break; }
                    if (is_file(__DIR__ . '/' . $tryW)) { $defaultSrc = $tryW; break; }
                  }
                }
                if (!$defaultSrc) {
                  // Fallback to newest file in folder if no optimized outputs yet
                  $cands = glob($folderAbs . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE);
                  usort($cands, fn($a,$b) => filemtime($b) <=> filemtime($a));
                  if (!empty($cands)) {
                    $defaultSrc = $folderRel . '/' . basename($cands[0]);
                  }
                }

                // Dimensions for layout stability
                $wAttr = 1280; $hAttr = 720; // safe defaults
                if ($defaultSrc) {
                  $info = @getimagesize(__DIR__ . '/' . $defaultSrc);
                  if ($info && isset($info[0], $info[1])) { $wAttr = $info[0]; $hAttr = $info[1]; }
                }

                // Alt text
                $alt = 'Vision & Mission';

                // Sizes (image is in a 2-column layout on lg+)
                $sizesAttr = '(min-width: 992px) 50vw, 100vw';

                // Prepare the versioned default src for OUTPUT only
                $defaultSrcOut = $defaultSrc ? ver($defaultSrc) : ($folderRel . '/placeholder.jpg');

              ?>
              <picture>
                <?php if (!empty($webpSrcsetParts)): ?>
                  <source type="image/webp" srcset="<?php echo htmlspecialchars(implode(', ', $webpSrcsetParts)); ?>" sizes="<?php echo htmlspecialchars($sizesAttr); ?>" />
                <?php endif; ?>
                <?php if (!empty($jpegSrcsetParts)): ?>
                  <source type="image/jpeg" srcset="<?php echo htmlspecialchars(implode(', ', $jpegSrcsetParts)); ?>" sizes="<?php echo htmlspecialchars($sizesAttr); ?>" />
                <?php endif; ?>
                <img
                  src="<?php echo htmlspecialchars($defaultSrc ?: $folderRel . '/placeholder.jpg'); ?>"
                  width="<?php echo (int)$wAttr; ?>" height="<?php echo (int)$hAttr; ?>"
                  alt="<?php echo htmlspecialchars($alt); ?>"
                  class="img-fluid"
                  decoding="async"
                  loading="lazy"
                  style="object-fit:cover" />
              </picture>

            </div>
            <div
              class="col-lg-5 order-lg-1"
              data-aos="fade-up"
              data-aos-delay="100"
            >
  <?php foreach ($paragraphs as $p): ?>
    <?php if (is_string($p) && trim($p) !== ''): ?>
      <p class="mb-2"><?= nl2br(e($p)) ?></p>
    <?php endif; ?>
  <?php endforeach; ?>

  <?php
    // Render bullets only if there are non-empty strings
    $cleanBullets = array_values(array_filter($bullets, fn($x) => is_string($x) && trim($x) !== ''));
  ?>
  <?php if (!empty($cleanBullets)): ?>
    <ul class="list-unstyled list-check">
      <?php foreach ($cleanBullets as $li): ?>
        <li><?= e($li) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

            </div>
          </div>
        </div>
      </section>
      <!-- /About 3 Section -->
