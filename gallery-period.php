<?php
// gallery_period.php — Full page: last 6 months filter, carousel, captions, bootstrap lightbox

define('APP_RUNNING', true);
include __DIR__ . '/header.php';

/** CONFIG **/
$rootDir    = __DIR__ . '/assets/img/photo-gallery/periodwise'; // where YYYY-MM folders live
$webPrefix  = 'assets/img/photo-gallery/periodwise';
$thumbSize  = 572;
$fullSize   = 1200;
$monthsBack = 6;   // current + previous 5

/** Helpers **/
/** Helpers **/
function monthLabel($ym) { // '2025-09' => 'September 2025'
  $dt = DateTime::createFromFormat('Y-m', $ym, new DateTimeZone('Asia/Kolkata'));
  return $dt ? $dt->format('F Y') : $ym;
}
function prettyFromBase($s) { // filename to nice title
  $t = preg_replace('/[_\-]+/',' ', $s);
  $t = preg_replace('/\s+/', ' ', trim($t));
  return $t ? ucwords(strtolower($t)) : 'Gallery Photo';
}
function readCaptionsMap($folder) {
  $file = $folder . '/captions.json';
  if (!is_file($file)) return [];
  $json = @file_get_contents($file);
  if ($json === false) return [];
  $raw = json_decode($json, true);
  if (!is_array($raw)) return [];

  // Normalize: string -> ['title'=>..., 'description'=>'' ]
  $map = [];
  foreach ($raw as $k => $v) {
    if (is_string($v)) {
      $map[$k] = ['title' => $v, 'description' => ''];
    } elseif (is_array($v)) {
      $map[$k] = [
        'title'       => isset($v['title']) ? (string)$v['title'] : '',
        'description' => isset($v['description']) ? (string)$v['description'] : ''
      ];
    }
  }
  return $map;
}
function captionMeta(array $capMap, string $fileThumb, string $base) {
  // prefer exact filename key (e.g. team-1-572.jpg), else base (e.g. team-1)
  $meta = $capMap[$fileThumb] ?? ($capMap[$base] ?? null);
  if ($meta) {
    $title = $meta['title'] !== '' ? $meta['title'] : prettyFromBase($base);
    $desc  = $meta['description'] ?? '';
  } else {
    $title = prettyFromBase($base);
    $desc  = '';
  }
  return [$title, $desc];
}

/** Build last-6-months period list (newest first) **/
$periods = [];
$now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
for ($i = 0; $i < $monthsBack; $i++) {
  $periods[] = (clone $now)->modify("-$i months")->format('Y-m');
}

/** Collect items from period folders **/
$items = []; // each: period, thumb_jpg, thumb_webp, full_jpg, full_webp, caption, alt, title, category
foreach ($periods as $ym) {
  $dir = $rootDir . '/' . $ym;
  if (!is_dir($dir)) continue;

  $capMap = readCaptionsMap($dir);
  $thumbs = glob($dir . '/*-' . $thumbSize . '.jpg');
  natcasesort($thumbs);

  foreach ($thumbs as $jpgPath) {
    $fileThumb = basename($jpgPath);             // e.g., eventA-572.jpg
    $baseNoExt = pathinfo($fileThumb, PATHINFO_FILENAME); // eventA-572
    $base      = preg_replace('/-\d+$/', '', $baseNoExt); // eventA

    $thumbJpg  = "$webPrefix/$ym/$fileThumb";
    $thumbWebp = is_file("$dir/$base-$thumbSize.webp") ? "$webPrefix/$ym/$base-$thumbSize.webp" : null;

    // Full image (prefer 1200; fallback to thumb)
    $fullJpg   = is_file("$dir/$base-$fullSize.jpg") ? "$webPrefix/$ym/$base-$fullSize.jpg" : $thumbJpg;
    $fullWebp  = is_file("$dir/$base-$fullSize.webp") ? "$webPrefix/$ym/$base-$fullSize.webp" : $thumbWebp;

    // Caption/Title/Desc from captions.json (by filename or by base), else derive
    list($title, $description) = captionMeta($capMap, $fileThumb, $base);
    $alt = $title;

    $items[] = [
      'period'     => $ym,
      'thumb_jpg'  => $thumbJpg,
      'thumb_webp' => $thumbWebp,
      'full_jpg'   => $fullJpg,
      'full_webp'  => $fullWebp,
      'title'      => $title,
      'description'=> $description,
      'alt'        => $alt,
      'category'   => monthLabel($ym),
    ];

  }
}
// newest period first (already), but keep just in case
usort($items, function($a,$b){ return strcmp($b['period'],$a['period']); });
?>

<section id="gallery-period" class="services-2 section dark-background">
  <div class="container section-title" data-aos="fade-up">
    <h2>Photo Gallery</h2>
    <p>Recent events (last 6 months)</p>
  </div>

  <div class="services-carousel-wrap">
    <div class="container">

      <div class="swiper init-swiper">
        <script type="application/json" class="swiper-config">
          {
            "loop": false,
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

        <button class="navigation-prev js-custom-prev"><i class="bi bi-arrow-left-short"></i></button>
        <button class="navigation-next js-custom-next"><i class="bi bi-arrow-right-short"></i></button>

        <div class="swiper-wrapper">
          <?php foreach ($items as $it): ?>
            <div class="swiper-slide" data-period="<?php echo htmlspecialchars($it['period']); ?>">
              <figure class="service-item m-0">
                <div class="service-item-contents">
                  <span class="service-item-category"><?php echo htmlspecialchars($it['category']); ?></span>
                  <h2 class="service-item-title"><?php echo htmlspecialchars($it['title']); ?></h2>
                </div>

                <a href="#"
                  class="gallery-open"
                  data-full-jpg="<?php echo htmlspecialchars($it['full_jpg']); ?>"
                  data-full-webp="<?php echo htmlspecialchars($it['full_webp'] ?? ''); ?>"
                  data-title="<?php echo htmlspecialchars($it['title']); ?>"
                  data-description="<?php echo htmlspecialchars($it['description']); ?>">
                  <picture>
                    <?php if (!empty($it['thumb_webp'])): ?>
                      <source type="image/webp" srcset="<?php echo htmlspecialchars($it['thumb_webp']); ?>" />
                    <?php endif; ?>
                    <img
                      src="<?php echo htmlspecialchars($it['thumb_jpg']); ?>"
                      width="<?php echo $thumbSize; ?>" height="<?php echo $thumbSize; ?>"
                      alt="<?php echo htmlspecialchars($it['alt']); ?>"
                      class="img-fluid"
                      decoding="async"
                      loading="lazy"
                      style="object-fit:cover" />
                  </picture>
                </a>

                <figcaption class="small text-center mt-2" style="min-height:2.8em">
                  <strong><?php echo htmlspecialchars($it['title']); ?></strong>
                  <?php if (!empty($it['description'])): ?>
                    <div class="text-white-50"><?php echo htmlspecialchars($it['description']); ?></div>
                  <?php endif; ?>
                </figcaption>
              </figure>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- <div class="swiper-pagination"></div> -->
      </div>
      <!-- Filter bar BELOW the slider -->
      <div class="text-center mt-3">
        <div class="d-inline-flex flex-wrap gap-2 justify-content-center">
          <button class="btn btn-outline-dark btn-sm px-3 active" data-filter="all">All</button>
          <?php foreach ($periods as $ym): ?>
            <button class="btn btn-outline-dark btn-sm px-3" data-filter="<?php echo htmlspecialchars($ym); ?>">
              <?php echo htmlspecialchars(monthLabel($ym)); ?>
            </button>
          <?php endforeach; ?>
        </div>

        <!-- No events message -->
        <div id="noEventsMsg" class="text-muted mt-3" style="display:none;">
          No events in <span id="noEventsPeriod"></span>.
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Bootstrap lightbox modal -->
<div class="modal fade" id="galleryLightbox" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content bg-dark text-white">
      <div class="modal-body p-0">
        <picture id="lightboxPicture">
          <img id="lightboxImg" src="" alt="" class="w-100 d-block" style="object-fit:contain; max-height:80vh" />
        </picture>
      </div>
      <div class="modal-footer justify-content-between">
        <div id="lightboxCaption" class="small">
          <div id="lbTitle" class="fw-semibold"></div>
          <div id="lbDesc" class="text-white-50"></div>
        </div>
        <button type="button" class="btn btn-outline-light btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const swiperEl = document.querySelector('#gallery-period .swiper');
  const barWrap  = document.querySelector('#gallery-period .text-center .d-inline-flex');
  const noMsg    = document.getElementById('noEventsMsg');
  const noMsgLbl = document.getElementById('noEventsPeriod');

  // Build a YM -> "Month YYYY" map for the "no events" message
  const periodLabels = <?php
    $labels = [];
    foreach ($periods as $ym) { $labels[$ym] = monthLabel($ym); }
    echo json_encode($labels, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  ?>;

  function applyFilter(val) {
    const slides = document.querySelectorAll('#gallery-period .swiper-slide');
    let visible = 0;
    slides.forEach(s => {
      const p = s.getAttribute('data-period');
      const show = (val === 'all' || val === p);
      s.style.display = show ? '' : 'none';
      if (show) visible++;
    });

    // Update swiper if present
    if (swiperEl && swiperEl.swiper) {
      swiperEl.swiper.update();
      swiperEl.swiper.slideTo(0);
    }

    // Toggle "No events" message
    if (noMsg) {
      if (visible === 0 && val !== 'all') {
        noMsgLbl.textContent = periodLabels[val] || val;
        noMsg.style.display = '';
      } else {
        noMsg.style.display = 'none';
      }
    }
  }

  // Initial filter = All (or choose a default month if you prefer)
  applyFilter('all');

  // Attach click handler regardless of swiper init state
  if (barWrap) {
    barWrap.addEventListener('click', (e) => {
      const btn = e.target.closest('button[data-filter]');
      if (!btn) return;
      barWrap.querySelectorAll('button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      applyFilter(btn.getAttribute('data-filter'));
    });
  }

  // Lightbox
  const modalEl = document.getElementById('galleryLightbox');
  const Modal = window.bootstrap?.Modal;
  const modal = modalEl && Modal ? new Modal(modalEl) : null;

  const lbPic  = document.getElementById('lightboxPicture');
  const lbTitle = document.getElementById('lbTitle');
  const lbDesc  = document.getElementById('lbDesc');

  document.querySelectorAll('#gallery-period a.gallery-open').forEach(a => {
    a.addEventListener('click', (e) => {
      e.preventDefault();
      if (!modal) return;
      const fullJpg  = a.getAttribute('data-full-jpg') || '';
      const fullWebp = a.getAttribute('data-full-webp') || '';
      const title    = a.getAttribute('data-title') || '';
      const desc     = a.getAttribute('data-description') || '';

      // rebuild <picture>
      lbPic.innerHTML = '';
      if (fullWebp) {
        const s = document.createElement('source');
        s.type = 'image/webp';
        s.srcset = fullWebp;
        lbPic.appendChild(s);
      }
      const img = document.createElement('img');
      img.src = fullJpg || fullWebp;
      img.alt = title;
      img.className = 'w-100 d-block';
      img.style = 'object-fit:contain; max-height:80vh';
      lbPic.appendChild(img);

      // set caption
      lbTitle.textContent = title;
      lbDesc.textContent  = desc;
      modal.show();
    });
  });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
