<?php
// Home page
// Address: /

$loc = my_location();
$counts = get_all("SELECT c.group_name, COUNT(DISTINCT t.id) n FROM technicians t JOIN technician_services ts ON ts.technician_id = t.id
                JOIN services s ON s.id = ts.service_id JOIN service_categories c ON c.id = s.category_id
                WHERE t.status = 'approved' GROUP BY c.group_name");
$n = array_column($counts, 'n', 'group_name');

show_header('Explore');
?>
<?php location_bar($loc); ?>
<h1 class="sr-only">Explore</h1>
<div class="hero-cards">
  <a class="hero wellness" href="/technicians?group=wellness">
    <div><h2>Wellness at Home</h2><p>Oil, Thai, aroma, foot and neck &amp; shoulder massage</p><span class="muted-light"><?= (int)($n['wellness'] ?? 0) ?> technician<?= (int)($n['wellness'] ?? 0) === 1 ? '' : 's' ?></span></div>
    <span class="arrow">→</span>
  </a>
  <a class="hero beauty" href="/technicians?group=beauty">
    <div><h2>Beauty at Home</h2><p>Nails, waxing and body scrub</p><span class="muted-light"><?= (int)($n['beauty'] ?? 0) ?> technician<?= (int)($n['beauty'] ?? 0) === 1 ? '' : 's' ?></span></div>
    <span class="arrow">→</span>
  </a>
</div>
<section class="how card">
  <h2>How HaplosPH works</h2>
  <ol>
    <li><b>Choose a technician</b> near you by service, rating and earliest time.</li>
    <li><b>Book a time</b>. The technician confirms within <?= (int)setting('accept_timeout_minutes', '15') ?> minutes.</li>
    <li><b>Relax at home</b>. Track their arrival and chat inside the app.</li>
    <li><b>Rate your session</b> and add a tip if you like.</li>
  </ol>
</section>
<?php if (!current_user()): ?>
  <p class="center"><a href="/register?as=technician">Apply as a technician →</a></p>
<?php endif; ?>
<?php show_footer();
