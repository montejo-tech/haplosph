<?php
// Work manual
// Address: /tech/manual

require_tech();

show_header('Work manual', 'tech');
?>
<article class="card prose">
  <h1>Work manual &amp; rules</h1>
  <ol>
    <li><b>Reply fast.</b> Requests expire after <?= (int)setting('accept_timeout_minutes', '15') ?> minutes. After <?= (int)setting('auto_resting_after_missed', '3') ?> missed requests in a row you are set to Resting.</li>
    <li><b>Keep it in the app.</b> Don't share your number or social accounts, and don't take bookings outside HaplosPH.</li>
    <li><b>Tap each step.</b> On the way → Arrived → Start session → Complete. The customer sees each update and it protects you in disputes.</li>
    <li><b>Be on time</b> and bring your own clean towels, oils and tools.</li>
    <li><b>Professional services only.</b> End the session and press SOS if a customer asks for anything inappropriate or you feel unsafe.</li>
    <li><b>Collect payment</b> in cash after the session. The amount is shown on the job page.</li>
    <li><b>Settle weekly.</b> HaplosPH's commission is settled every Monday by GCash.</li>
    <li><b>Photos</b> must be clear, front-facing, neat and modest, with no logos or contact details.</li>
  </ol>
</article>
<?php show_footer('tech');
