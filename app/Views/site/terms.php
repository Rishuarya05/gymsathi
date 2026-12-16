<?php require APP_PATH . '/Views/site/_doc_top.php'; $app = e(config('app_name')); ?>
<main class="doc">
  <h1>Terms</h1>
  <p class="muted">Last changed <?= date('j F Y', filemtime(__FILE__)) ?>. The rules for using <?= $app ?>, in plain words.</p>
  <h2>The service</h2>
  <p><?= $app ?> helps a gym keep its members, plans, payments and visits in order. You can try it free for <?= (int) config('trial_days', 14) ?> days. After that it is a paid plan; the price is shown before you pay.</p>
  <h2>Your account</h2>
  <p>Keep your password to yourself and give staff their own logins. You are responsible for what is done from your account.</p>
  <h2>Your data</h2>
  <p>Your gym’s data is yours. You can download it as Excel any time. If you stop paying, your data stays safe and readable for a while, but nothing can be changed until you renew.</p>
  <h2>Fair use</h2>
  <p>Don’t use <?= $app ?> to send messages people did not agree to, to store data you have no right to, or to try to break into other gyms’ data.</p>
  <h2>Payments to the gym</h2>
  <p>Members pay the gym directly. <?= $app ?> is not a party to those payments and can’t refund them.</p>
  <h2>If something goes wrong</h2>
  <p>We work hard to keep the service running and your data backed up, but we can’t promise it will never stop. We are not liable for losses beyond the amount you paid us in the last three months.</p>
  <h2>Changes</h2>
  <p>If these terms change in a way that matters, we will tell you inside the app first.</p>
</main>
