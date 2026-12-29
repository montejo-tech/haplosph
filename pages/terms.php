<?php
// Terms and policies
// Address: /terms

show_header('Terms and policies');
?>
<article class="card prose">
  <h1>Terms and policies</h1>
  <p class="muted">Draft for review by Montejo Technology Inc. and its lawyer before launch.</p>
  <h2>Bookings</h2>
  <p>A booking is confirmed only when the technician accepts it. If no one accepts within <?= (int)setting('accept_timeout_minutes', '15') ?> minutes, the request is cancelled and you are not charged.</p>
  <h2>Cancellations and refunds</h2>
  <p>You can cancel for free before the technician starts travelling. After that, please contact support. Online payments for bookings that do not happen are refunded in full.</p>
  <h2>Safety and conduct</h2>
  <p>HaplosPH offers professional wellness and beauty services only. Any request for services outside the booked service, harassment or unsafe behaviour leads to an immediate ban. Technicians may end a session if they feel unsafe.</p>
  <h2>Privacy</h2>
  <p>We hide phone numbers and full addresses until a booking is confirmed. By booking you allow us to share your number with your technician if you cannot be reached in the app.</p>
  <h2>Payments</h2>
  <p>Prices shown include the technician's service price and a travel fee. HaplosPH keeps a commission from the service price.</p>
</article>
<?php show_footer();
