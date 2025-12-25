<!-- Carousel (scoped test, no .hero styles) -->
<?php
  // --- Prepare slides BEFORE rendering ---
  $cfgPath = __DIR__ . '/assets/img/hero/hero-slides.json';
  $slides  = [];

  if (is_file($cfgPath)) {
    $json = file_get_contents($cfgPath);
    $slides = json_decode($json, true);
    if (!is_array($slides)) $slides = [];
  }

  // helper: check if a file exists relative to web root
  function file_exists_public(string $relPath): bool {
    $abs = __DIR__ . '/' . ltrim($relPath, '/');
    return is_file($abs);
  }

  // breakpoints (filenames must exist)
  $widths = [640, 1280, 1920];
?>
<section id="banner" class="section dark-background">
  <div id="bannerCarousel" class="carousel slide carousel-fade" data-bs-ride="carousel" data-bs-interval="10000">
    <div class="carousel-inner">
      <?php
        $i = 0;
        foreach ($slides as $s):
          $folder = rtrim($s['folder'] ?? 'assets/img/hero', '/');
          $name   = $s['name']   ?? '';
          $title  = $s['title']  ?? '';
          $desc   = $s['description'] ?? '';
          $alt    = $s['alt']    ?? $title;
          if ($name === '') continue;

          // Build srcsets; only include sizes that exist
          $webpSet = []; $jpegSet = [];
          foreach ($widths as $w) {
            $webp = "{$folder}/{$name}-{$w}.webp";
            $jpeg = "{$folder}/{$name}-{$w}.jpg";
            if (file_exists_public($webp)) $webpSet[] = $webp . " {$w}w";
            if (file_exists_public($jpeg)) $jpegSet[] = $jpeg . " {$w}w";
          }

          // Choose default src
          $defaultSrc = "{$folder}/{$name}-1280.jpg";
          if (!file_exists_public($defaultSrc)) {
            $found = null;
            foreach (array_reverse($widths) as $w) {
              $try = "{$folder}/{$name}-{$w}.jpg"; if (file_exists_public($try)) { $found = $try; break; }
            }
            if (!$found) {
              foreach (array_reverse($widths) as $w) {
                $try = "{$folder}/{$name}-{$w}.webp"; if (file_exists_public($try)) { $found = $try; break; }
              }
            }
            if ($found) $defaultSrc = $found;
          }

          $isActive = ($i === 0);
          $loading  = $isActive ? 'eager' : 'lazy';
          $priority = $isActive ? ' fetchpriority="high"' : '';
      ?>
      <div class="carousel-item<?= $isActive ? ' active' : '' ?> banner-item">
        <picture>
          <?php if ($webpSet): ?>
            <source type="image/webp" srcset="<?= htmlspecialchars(implode(', ', $webpSet)) ?>" sizes="100vw" />
          <?php endif; ?>
          <?php if ($jpegSet): ?>
            <source type="image/jpeg" srcset="<?= htmlspecialchars(implode(', ', $jpegSet)) ?>" sizes="100vw" />
          <?php endif; ?>
          <img
            src="<?= htmlspecialchars($defaultSrc) ?>"
            width="1920" height="818"
            alt="<?= htmlspecialchars($alt) ?>"
            class="banner-img"
            decoding="async"
            loading="<?= $loading ?>"<?= $priority ?> />
        </picture>

        <div class="banner-caption">
          <?php if ($title): ?><h2 class="banner-title"><?= htmlspecialchars($title) ?></h2><?php endif; ?>
          <?php if ($desc):  ?><p class="banner-sub"><?=  htmlspecialchars($desc)  ?></p><?php endif; ?>
        </div>
      </div>
      <?php
          $i++;
        endforeach;

        // Optional: fallback if no slides
        if ($i === 0):
      ?>
        <div class="carousel-item active banner-item">
          <img src="https://via.placeholder.com/1920x818?text=No+slides+found" class="banner-img" alt="Placeholder">
          <div class="banner-caption"><h2 class="banner-title">Welcome</h2><p class="banner-sub">Add slides to assets/img/hero/hero-slides.json</p></div>
        </div>
      <?php endif; ?>
    </div>

    <button class="carousel-control-prev" type="button" data-bs-target="#bannerCarousel" data-bs-slide="prev">
      <span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span>
    </button>
    <button class="carousel-control-next" type="button" data-bs-target="#bannerCarousel" data-bs-slide="next">
      <span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span>
    </button>

    <!-- <div class="carousel-indicators"></div> -->
  </div>
</section>
