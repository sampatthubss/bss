<?php
// photo-gallery.php (PHP-driven)

// --- NEW: cache-busting helper (safe to define if not already) ---
if (!function_exists('ver')) {
  /**
   * Append ?v=filemtime to a relative asset URL for cache-busting.
   * Use only when OUTPUTTING the URL (not for filesystem checks).
   */
  function ver(string $relPath): string {
    $abs = __DIR__ . '/' . ltrim($relPath, '/');
    $v   = is_file($abs) ? (string)filemtime($abs) : (string)time();
    $sep = (strpos($relPath, '?') !== false) ? '&' : '?';
    return $relPath . $sep . 'v=' . $v;
  }
}

// Folder paths
$galleryDirFs  = __DIR__ . '/assets/img/photo-gallery';      // filesystem path
$galleryDirUrl = 'assets/img/photo-gallery';                 // URL path (relative)

// Discover images and group by basename (prefer WEBP, else JPG/JPEG)
$items = []; // [basename => ['webp' => 'file.webp', 'jpeg' => 'file.jpg']]
if (is_dir($galleryDirFs)) {
  foreach (scandir($galleryDirFs) as $fn) {
    if ($fn === '.' || $fn === '..') continue;
    $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
    if (!in_array($ext, ['webp', 'jpg', 'jpeg'], true)) continue;

    $base = pathinfo($fn, PATHINFO_FILENAME);
    $bucket = ($ext === 'webp') ? 'webp' : 'jpeg';

    if (!isset($items[$base])) $items[$base] = ['webp' => null, 'jpeg' => null];
    $items[$base][$bucket] = $fn;
  }
}

// Natural sort by base name
uksort($items, fn($a, $b) => strnatcasecmp($a, $b));

// Helper to make a human alt from filename
$altFromBase = function(string $base): string {
  $clean = preg_replace('/[-_](\d{3,4}|[1-9]\d{2,3}p?)$/i', '', $base);
  $clean = preg_replace('/[-_]\d+$/', '', $clean);
  $clean = trim(preg_replace('/[-_]+/', ' ', $clean));
  return $clean !== '' ? ucwords($clean) : 'Gallery Image';
};
?>

<!-- Services 2 Section -->
<section id="services-2" class="services-2 section dark-background">
  <!-- Section Title -->
  <div class="container section-title" data-aos="fade-up">
    <h2>Our Photo Gallery</h2>
    <p>All events captured for posterity</p>
  </div><!-- End Section Title -->

  <div class="services-carousel-wrap">
    <div class="container">
      <div class="swiper init-swiper">
        <script type="application/json" class="swiper-config">
          {
            "loop": true,
            "speed": 600,
            "autoplay": { "delay": 5000 },
            "slidesPerView": "auto",
            "pagination": { "el": ".swiper-pagination", "type": "bullets", "clickable": true },
            "navigation": { "nextEl": ".js-custom-next", "prevEl": ".js-custom-prev" },
            "breakpoints": {
              "320":  { "slidesPerView": 1, "spaceBetween": 40 },
              "1200": { "slidesPerView": 3, "spaceBetween": 40 }
            }
          }
        </script>

        <button class="navigation-prev js-custom-prev">
          <i class="bi bi-arrow-left-short"></i>
        </button>
        <button class="navigation-next js-custom-next">
          <i class="bi bi-arrow-right-short"></i>
        </button>

        <div class="swiper-wrapper">
          <?php if (!empty($items)): ?>
            <?php foreach ($items as $base => $formats): ?>
              <?php
                $alt = htmlspecialchars($altFromBase($base), ENT_QUOTES, 'UTF-8');
                $webp = $formats['webp'] ? "$galleryDirUrl/{$formats['webp']}" : null;
                $jpeg = $formats['jpeg'] ? "$galleryDirUrl/{$formats['jpeg']}" : null;

                // Choose primary src for <img> (prefer webp else jpeg)
                $primarySrc = $webp ?: $jpeg;
                if (!$primarySrc) continue; // nothing valid; skip

                // --- NEW: versioned URLs for OUTPUT only ---
                $webpOut = $webp ? ver($webp) : null;
                $jpegOut = $jpeg ? ver($jpeg) : null;
                $primaryOut = ver($primarySrc);
              ?>
              <div class="swiper-slide">
                <div class="service-item">
                  <div class="service-item-contents">
                    <a href="#">
                      <span class="service-item-category"></span>
                      <h2 class="service-item-title"></h2>
                    </a>
                  </div>

                  <?php if ($webpOut && $jpegOut): ?>
                    <picture>
                      <source srcset="<?= htmlspecialchars($webpOut, ENT_QUOTES, 'UTF-8'); ?>" type="image/webp">
                      <img
                        src="<?= htmlspecialchars($jpegOut, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?= $alt; ?>"
                        class="img-fluid"
                        loading="lazy"
                        decoding="async">
                    </picture>
                  <?php else: ?>
                    <img
                      src="<?= htmlspecialchars($primaryOut, ENT_QUOTES, 'UTF-8'); ?>"
                      alt="<?= $alt; ?>"
                      class="img-fluid"
                      loading="lazy"
                      decoding="async">
                  <?php endif; ?>

                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <!-- Optional: friendly empty state -->
            <div class="swiper-slide">
              <div class="service-item">
                <div class="service-item-contents">
                  <span class="text-muted">No images found in <code>assets/img/photo-gallery</code>.</span>
                </div>
              </div>
            </div>
          <?php endif; ?>
        </div>

        <div class="swiper-pagination"></div>
      </div>
    </div>
  </div>
</section><!-- /Services 2 Section -->
