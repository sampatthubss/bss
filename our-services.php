      <!-- Recent Posts Section -->
      <section id="recent-posts" class="recent-posts section custom-services-bg">
        <!-- Section Title -->
        <div class="container section-title" data-aos="fade-up">
          <h2>Our Services</h2>
          <p>Comprehensive programs designed to create lasting impact</p>
        </div>
        <!-- End Section Title -->

        <div class="container">
          <div class="row gy-5">

            <?php
              // CONFIG
              $jsonFile   = __DIR__ . '/assets/img/blog/services.json';
              $fallbackW  = 1200;  // width/height attrs for layout stability (matches your largest)
              $fallbackH  = 512;
              $sizesAttr  = '(min-width:1200px) 33vw, (min-width:768px) 50vw, 100vw';
              $widths     = [1200, 800, 480];  // must match the sizes you generate

              // Load data
              $cards = [];
              if (is_file($jsonFile)) {
                $data = json_decode(file_get_contents($jsonFile), true);
                if (is_array($data)) { $cards = $data; }
              }

              // helper: check file existence by web path
              function file_exists_public_rel($rel) {
                return is_file(__DIR__ . '/' . ltrim($rel, '/'));
              }

              // Render
              foreach ($cards as $idx => $c):
                $folder = rtrim($c['folder'] ?? 'assets/img/blog', '/');
                $name   = $c['name']   ?? '';
                $title  = $c['title']  ?? '';
                $desc   = $c['description'] ?? '';
                $alt    = $c['alt']    ?? ($title ?: 'Service image');
                $href   = $c['href']   ?? '';

                if ($name === '') continue;

                // Build responsive sources (include only sizes that exist)
                $webpSet = [];
                $jpegSet = [];
                foreach ($widths as $w) {
                  $wWebp = "{$folder}/{$name}-{$w}.webp";
                  $wJpg  = "{$folder}/{$name}-{$w}.jpg";
                  if (file_exists_public_rel($wWebp)) $webpSet[] = $wWebp . " {$w}w";
                  if (file_exists_public_rel($wJpg))  $jpegSet[] = $wJpg  . " {$w}w";
                }

                // Default src: prefer 800.jpg then largest available
                $defaultSrc = "{$folder}/{$name}-800.jpg";
                if (!file_exists_public_rel($defaultSrc)) {
                  $found = null;
                  foreach ($widths as $w) {
                    $try = "{$folder}/{$name}-{$w}.jpg";
                    if (file_exists_public_rel($try)) { $found = $try; break; }
                  }
                  if (!$found) {
                    foreach ($widths as $w) {
                      $try = "{$folder}/{$name}-{$w}.webp";
                      if (file_exists_public_rel($try)) { $found = $try; break; }
                    }
                  }
                  if ($found) $defaultSrc = $found;
                }

                // Optional: compute real dimensions for width/height if you want
                $wAttr = $fallbackW; $hAttr = $fallbackH;
                if ($defaultSrc) {
                  $info = @getimagesize(__DIR__ . '/' . $defaultSrc);
                  if ($info && isset($info[0], $info[1])) { $wAttr = $info[0]; $hAttr = $info[1]; }
                }

                // AOS delay stagger: 100, 200, 300...
                $delay = 100 + ($idx % 3) * 100;
            ?>
              <div class="col-xl-4 col-md-6">
                <div class="post-item position-relative h-100" style="background-color: #F0F0F0;padding: 4px;" data-aos="fade-up" data-aos-delay="<?php echo (int)$delay; ?>">
                  <div class="post-img position-relative overflow-hidden">
                    <picture>
                      <?php if ($webpSet): ?>
                        <source type="image/webp" srcset="<?php echo htmlspecialchars(implode(', ', $webpSet)); ?>" sizes="<?php echo htmlspecialchars($sizesAttr); ?>" />
                      <?php endif; ?>
                      <?php if ($jpegSet): ?>
                        <source type="image/jpeg" srcset="<?php echo htmlspecialchars(implode(', ', $jpegSet)); ?>" sizes="<?php echo htmlspecialchars($sizesAttr); ?>" />
                      <?php endif; ?>
                      <img
                        src="<?php echo htmlspecialchars($defaultSrc); ?>"
                        width="<?php echo (int)$wAttr; ?>" height="<?php echo (int)$hAttr; ?>"
                        alt="<?php echo htmlspecialchars($alt); ?>"
                        class="img-fluid"
                        decoding="async"
                        loading="lazy"
                        style="object-fit:cover" />
                    </picture>
                  </div>

                  <div class="post-content d-flex flex-column">
                    <h3 style="margin-top:15px;" class="post-title"><?php echo htmlspecialchars($title); ?></h3>
                    <div class="d-flex align-items-center">
                      <div class="d-flex align-items-center text-justify">
                        <p class="ps-2 mb-0 text-justify"><?php echo htmlspecialchars($desc); ?></p>
                      </div>
                    </div>

                    <?php if (!empty($href)): ?>
                      <a href="<?php echo htmlspecialchars($href); ?>" class="readmore stretched-link">
                        <span>Read More</span><i class="bi bi-arrow-right"></i>
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>

          </div>
        </div>
      </section>
      <!-- /Recent Posts Section -->
