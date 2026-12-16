<?php require APP_PATH . '/Views/site/_doc_top.php'; $app = e(config('app_name')); ?>
<main class="doc">
  <h1>Privacy</h1>
  <p class="muted">Last changed <?= date('j F Y', filemtime(__FILE__)) ?>. In plain words: what is stored, why, and who can see it.</p>
  <h2>Who is who</h2>
  <p>Each gym that uses <?= $app ?> owns its own data: its members, payments and visits. <?= $app ?> stores it for the gym and does not use it for anything else. We do not sell or share data, and we do not show ads.</p>
  <h2>What a gym stores about a member</h2>
  <p>Name, mobile number, and what the member or gym chooses to add: photo, date of birth, address, emergency contact, blood group, health notes, plans, payments and visits. Health notes are only there so trainers can keep the member safe.</p>
  <h2>Who can see it</h2>
  <p>Only that gym’s owner and the staff the owner gives a login to. Each role sees only what it needs; for example, a trainer cannot see the gym’s income. The member sees their own page through a private link that only they and the gym have.</p>
  <h2>Payments</h2>
  <p>Members pay the gym directly by UPI, cash or card. <?= $app ?> never holds a member’s money and never asks for bank or card details.</p>
  <h2>Automatic attendance</h2>
  <p>If the gym turns it on, a program at the gym’s desk sees which connected phones are on the gym’s Wi-Fi. Only a one-way code of the phone is sent, never its real address, and only for members who connected their phone themselves.</p>
  <h2>Messages</h2>
  <p>Reminders go out as phone notifications or email, or the gym sends them on WhatsApp from its own phone. <?= $app ?> does not send WhatsApp messages on its own.</p>
  <h2>Keeping and removing data</h2>
  <p>A gym can download all its data as Excel at any time. Removed members are hidden; payment records are kept because the law and honest accounts need them. To have your data removed, ask your gym, or write to us.</p>
  <h2>Cookies</h2>
  <p>We use only what is needed: one to keep you signed in, one against fake form posts, and two that remember light or dark and your language.</p>
  <h2>Contact</h2>
  <p><?= e(config('support_name')) ?><?= config('support_email') ? ', ' . e(config('support_email')) : '' ?>.</p>
</main>
