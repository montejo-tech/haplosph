<?php
// About us
// Address: /about

show_header('About us');
?>
<article class="card prose">
  <h1>About HaplosPH</h1>
  <p>HaplosPH brings trusted massage and beauty technicians to your home. Every technician's identity, clearance and photos are checked by our team before they can take bookings.</p>
  <p><b>This system is owned and operated by Montejo Technology Inc.</b></p>
  <p>Contact: <a href="mailto:<?= e(setting('support_email')) ?>"><?= e(setting('support_email')) ?></a></p>
</article>
<?php show_footer();
