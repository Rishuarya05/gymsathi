<?php
/** @var array $plans @var bool $signedIn @var string $home */
$app = e(config('app_name'));
$trial = (int) config('trial_days', 14);
$start = url($signedIn ? $home : '/signup');
$startLabel = $signedIn ? 'Open my gym' : 'Start free for ' . $trial . ' days';
$img = static fn(string $n): string => asset('img/photos/' . $n . '.jpg');
$steps = [
    ['red', 25, 'Renewal reminders', 'A few days before a plan ends, the member gets a note on their phone with the amount and a pay button. For WhatsApp the message is already written. You only tap send.'],
    ['blue', 20, 'UPI payments', 'Members pay your own UPI ID. When your bank’s message reaches the gym phone, the payment is matched and confirmed. Nobody types a reference number.'],
    ['yellow', 15, 'Receipts and dues', 'Every payment makes a numbered receipt and moves the plan’s last day. Paid only half? The rest is kept as dues, with the date they promised.'],
    ['green', 10, 'Attendance', 'A small free program at your desk sees which members’ phones are on the gym Wi-Fi. Walking in is enough. No card, no machine, no scanning.'],
    ['white', 5, 'Safe records', 'Payments can be cancelled with a reason, never deleted. You hear about big discounts at once, and your full data is saved as Excel every day.'],
];
?>
<header class="lx-top" data-lx-top>
  <?php $class = ''; require APP_PATH . '/Views/partials/brand.php'; ?>
  <nav class="hide-sm"><a href="#story">What it does</a><a href="#members">For members</a><a href="#tools">All tools</a><a href="#price">Price</a></nav>
  <div class="row" style="gap:4px">
    <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle aria-label="Light or dark"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
    <?php if (!$signedIn): ?><a class="btn btn-ghost hide-sm" href="<?= url('/login') ?>">Sign in</a><?php endif; ?>
    <a class="btn btn-ink" href="<?= $start ?>" data-magnet><?= $signedIn ? 'Open my gym' : 'Start free' ?></a>
  </div>
</header>

<main class="lx">
  <div class="lx-zone" id="top">
    <canvas class="lx-stage" data-lib="<?= asset('js/barbell.js') ?>" aria-hidden="true"></canvas>

    <section class="lx-hero">
      <div class="lx-hero-copy">
        <h1 data-kinetic>Gym software that does the <span data-strong>heavy lifting.</span></h1>
        <p class="lx-lead">Members, fees, reminders and attendance for your gym, in one place. Most of it runs by itself, so you can be on the floor and not behind a register.</p>
        <div class="row wrap lx-cta">
          <a class="btn btn-plate btn-lg" href="<?= $start ?>" data-magnet><?= $startLabel ?></a>
          <a class="btn btn-line btn-lg" href="#story" data-magnet>Watch it lift</a>
        </div>
        <p class="lx-fine">No card needed. Your members pay straight into your own UPI ID.</p>
      </div>
      <a class="lx-cue" href="#story" aria-label="Scroll down"><i></i></a>
    </section>

    <section class="lx-story" id="story" data-scrub="story">
      <div class="lx-pin">
        <div class="lx-wash" aria-hidden="true"><?php foreach ($steps as [$c]): ?><i class="w-<?= $c ?>"></i><?php endforeach; ?></div>
        <div class="lx-open"><h2>Five jobs weigh on every gym owner.</h2><p>Keep scrolling. We load them one by one, and then we lift them for you.</p></div>
        <div class="lx-steps">
          <?php foreach ($steps as [$c, $kg, $h, $p]): ?>
            <article class="lx-step plate-<?= $c ?>" data-kg="<?= $kg ?>"><span class="lx-kg"><?= $kg ?><small>kg</small></span><h2><?= $h ?></h2><p><?= $p ?></p></article>
          <?php endforeach; ?>
        </div>
        <div class="lx-uis" aria-hidden="true">
          <div class="lx-ui"><span class="ico info"><?= icon('bell-ring') ?></span><div><b>Aman, your plan ends in 3 days</b><small>Monthly, ₹800. Tap to renew by UPI.</small></div></div>
          <div class="lx-ui"><span class="ico good"><?= icon('indian-rupee') ?></span><div><b>₹800 received from Aman</b><small>Matched with the bank message</small></div><em class="lx-tick"><?= icon('check') ?></em></div>
          <div class="lx-ui lx-ui-bill"><div class="row-between"><b>Receipt #482</b><small>16 Dec</small></div><div class="row-between"><span>Monthly plan</span><span>₹800</span></div><div class="row-between"><span>Valid till</span><b>15 Jan</b></div></div>
          <div class="lx-ui"><span class="lx-ping"><i></i><i></i><?= icon('smartphone') ?></span><div><b>Aman walked in</b><small>12th visit this month</small></div></div>
          <div class="lx-ui"><span class="ico warn"><?= icon('shield-check') ?></span><div><b>Receipt #471 was cancelled</b><small>By Riya. Reason: entered twice.</small></div></div>
        </div>
        <div class="lx-done"><h2>And up it goes.</h2><p>Your whole day’s load, off your shoulders.</p></div>
        <div class="lx-load" aria-hidden="true"><b><span data-kg>0</span> kg</b><div><?php foreach ($steps as [$c]): ?><i class="plate-<?= $c ?>"></i><?php endforeach; ?></div></div>
      </div>
    </section>
  </div>

  <section class="lx-board-sec" data-scrub="board">
    <div class="lx-pin">
      <div class="lx-board-head"><h2>Open it in the morning. Know everything.</h2><p>Who to call, who paid, who is inside, and how the month is going.</p></div>
      <div class="lx-board" role="img" aria-label="An example of the Today page with made-up numbers">
        <div class="lx-board-bar"><i></i><i></i><i></i><span>Example gym, made-up numbers</span></div>
        <div class="lx-board-in">
          <div class="lx-b-hello">
            <div><b>Good morning, Ravi</b><small>9 things to do today</small></div>
            <svg class="lx-dial" viewBox="0 0 200 200" aria-hidden="true">
              <?php $usual = [0, 0, 0, 0, 0, 34, 62, 78, 58, 34, 16, 8, 6, 5, 6, 10, 28, 56, 84, 100, 88, 50, 18, 0];
              foreach ($usual as $hr => $v): $len = 8 + $v * .38; ?><line x1="100" y1="<?= 46 ?>" x2="100" y2="<?= round(46 - $len, 1) ?>" style="--h:<?= $hr ?>" class="<?= $hr === 19 ? 'is-peak' : '' ?>"/><?php endforeach; ?>
              <circle cx="100" cy="100" r="46"/><text x="100" y="98"><tspan data-roll="23">0</tspan></text><text class="s" x="100" y="116">inside now</text>
            </svg>
          </div>
          <div class="lx-b-kpis">
            <div class="plate-blue"><small>Received today</small><b data-roll="8400" data-pre="₹">₹0</b></div>
            <div class="plate-green"><small>Active members</small><b data-roll="146">0</b></div>
            <div class="plate-yellow"><small>Ending this week</small><b data-roll="9">0</b></div>
            <div class="plate-red"><small>Dues</small><b data-roll="6250" data-pre="₹">₹0</b></div>
          </div>
          <div class="lx-b-chart"><small>Money received, 30 days</small><div><?php foreach ([22, 34, 18, 46, 30, 12, 8, 40, 52, 36, 60, 44, 20, 14, 48, 66, 54, 70, 58, 26, 18, 62, 74, 56, 82, 68, 30, 24, 78, 100] as $i => $h): ?><i style="--h:<?= $h ?>%;--i:<?= $i ?>"></i><?php endforeach; ?></div></div>
          <div class="lx-b-todo"><small>To do today</small>
            <?php foreach ([['AM', 'Aman Singh', 'Plan ends in 3 days', 'Remind'], ['PK', 'Priya Kumari', 'Says they paid ₹2,100', 'Confirm'], ['NS', 'Nisha Sah', 'Wants to join', 'Open'], ['RJ', 'Rohit Jha', 'Promised to pay today', 'Collect']] as $i => [$in, $n, $s, $b]): ?>
              <div style="--i:<?= $i ?>"><span class="avatar avatar-sm tone-<?= $i + 1 ?>"><?= $in ?></span><span><b><?= $n ?></b><small><?= $s ?></small></span><em><?= $b ?></em></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="lx-phone-sec" id="members" data-scrub="phone">
    <div class="lx-pin">
      <div class="lx-says">
        <h2>Every member gets a page of their own.</h2>
        <div class="lx-say-list"><?php foreach ([['They open a link', 'It comes on WhatsApp. No app to install, no password to remember.'], ['They pay from it', 'The right amount is filled in. Any UPI app works, and the money lands in your account.'], ['The receipt appears', 'The moment the payment reaches you, their plan moves ahead on their screen.'], ['They keep coming', 'Their visits, workout, class seats and a link to bring a friend.']] as [$h, $p]): ?>
          <div class="lx-say"><h3><?= $h ?></h3><p><?= $p ?></p></div>
        <?php endforeach; ?></div>
      </div>
      <div class="lx-phone-wrap" aria-hidden="true"><div class="lx-halo"><?php foreach ($steps as [$c]): ?><i class="plate-<?= $c ?>"></i><?php endforeach; ?></div><div class="lx-phone"><div class="lx-phone-body">
        <div class="lx-notch"></div>
        <div class="lx-reel">
        <div class="lx-screen">
          <div class="mcard is-premium is-expiring"><span class="mcard-chip"><i></i></span><div class="row"><span class="avatar avatar-lg tone-4">AS</span><div><div class="mcard-name">Aman Singh</div><div class="small subtle">Member since Mar 2026</div></div></div><div class="mcard-plan"><div><span>Plan</span><b>Monthly</b></div><div><span>Valid till</span><b>16 Dec</b></div><div><span>Visits</span><b>11</b></div></div><div class="meter"><span style="width:12%"></span></div><div class="small">Ends in 3 days</div></div>
          <div class="lx-row"><?= icon('bell-ring') ?> Reminders are on</div><div class="lx-row"><?= icon('dumbbell') ?> Your workout</div>
        </div>
        <div class="lx-screen lx-s-pay"><h4>Renew your plan</h4><div class="lx-opt is-on"><span>Monthly<small>1 month</small></span><b>₹800</b></div><div class="lx-opt"><span>Quarterly<small>3 months</small></span><b>₹2,100</b></div><div class="lx-opt"><span>Yearly<small>12 months</small></span><b>₹7,000</b></div><div class="lx-paybtn">Pay ₹800 by UPI</div></div>
        <div class="lx-screen lx-s-done"><svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="52" pathLength="1"/><path d="M38 62l15 15 30-33" pathLength="1"/></svg><h4>₹800 received</h4><p>Receipt #482<br>Valid till 15 Jan</p><?php for ($i = 0; $i < 14; $i++): ?><i style="--i:<?= $i ?>"></i><?php endfor; ?></div>
        <div class="lx-screen"><h4>Your visits</h4><div class="lx-cal"><?php for ($i = 0; $i < 84; $i++): ?><i class="<?= in_array(($i * 7 + intdiv($i, 5)) % 11, [0, 2, 3, 6, 8], true) ? 'on' : '' ?>" style="--i:<?= $i ?>"></i><?php endfor; ?></div><div class="lx-row"><?= icon('calendar-days') ?> Zumba tomorrow, 6:30 pm <em>Book</em></div><div class="lx-row"><?= icon('gift') ?> Bring a friend</div></div>
        </div>
      </div></div></div>
    </div>
  </section>

  <section class="lx-tools" id="tools" data-scrub="tools">
    <div class="lx-pin"><div class="lx-track">
      <div class="lx-tools-head"><h2>And everything else a gym needs.</h2><p>All of it is included. Use what you like.</p></div>
      <article class="lx-tool is-photo" style="--photo:url('<?= $img('treadmills') ?>')"><h3>A screen for your gym</h3><p>Who came in, birthdays, top visitors and today’s classes, on any TV.</p></article>
      <article class="lx-tool plate-yellow"><div class="lx-art lx-voice" aria-hidden="true"><?php for ($i = 0; $i < 17; $i++): ?><i style="--i:<?= $i ?>"></i><?php endfor; ?><b>“Rohit ne pandrah sau cash diye”</b></div><h3>Say a payment</h3><p>Speak in Hinglish. It finds the member and fills the form.</p></article>
      <article class="lx-tool plate-red"><div class="lx-art lx-poster" aria-hidden="true"><span>Happy<br>Holi</span><span>20%<br>off</span><span>Join<br>now</span></div><h3>Posters in seconds</h3><p>Festival wishes and offers with your gym’s name, ready for WhatsApp status.</p></article>
      <article class="lx-tool is-photo" style="--photo:url('<?= $img('deadlift') ?>')"><h3>Workout and diet plans</h3><p>Write one once, give it to any member. They read it on their phone.</p></article>
      <article class="lx-tool plate-green"><div class="lx-art lx-cash" aria-hidden="true"><span>Should be<b>₹4,300</b></span><span>Counted<b>₹4,300</b></span><em><?= icon('check') ?></em></div><h3>Cash count at closing</h3><p>Count the box, type the number. You know at once if it matches.</p></article>
      <article class="lx-tool is-photo" style="--photo:url('<?= $img('gym-floor') ?>')"><h3>Your gym’s own website</h3><p>Plans, timings, map and a joining form, on a free page.</p></article>
      <article class="lx-tool plate-blue"><div class="lx-art lx-report" aria-hidden="true"><svg viewBox="0 0 240 120"><path class="a" d="M0 120V92C30 84 44 70 70 72s40 18 66-4 44-44 104-52v104z"/><path class="l" d="M0 92C30 84 44 70 70 72s40 18 66-4 44-44 104-52" pathLength="1"/></svg></div><h3>The month on one page</h3><p>Income, costs, GST and profit. Print it or send the Excel to your accountant.</p></article>
      <article class="lx-tool is-more"><h3>Also inside</h3><p>Offers, dues dates, plan pause, family numbers, enquiries, holidays, classes, lockers, machine stickers, a small shop, staff roles.</p></article>
    </div></div>
  </section>

  <section class="lx-price" id="price">
    <div class="pub-wrap">
      <h2 data-reveal>One simple price.</h2>
      <p class="lx-sub" data-reveal>Free for <?= $trial ?> days with everything open. Then pay by the month, and stop any time.</p>
      <div class="lx-plans">
        <?php foreach ($plans as $i => $p): $pro = $i === count($plans) - 1; ?>
          <div class="lx-plan<?= $pro ? ' is-pro' : '' ?>" data-reveal data-tilt>
            <b><?= e($p['name']) ?></b><p><?= e($p['description']) ?></p>
            <div class="lx-amt"><?= money($p['price_monthly']) ?><small>a month</small></div>
            <ul><li><?= icon('check') ?> <?= $p['max_members'] ? 'Up to ' . (int) $p['max_members'] . ' members' : 'Any number of members' ?></li><li><?= icon('check') ?> Up to <?= (int) $p['max_staff'] ?> staff logins</li><li><?= icon('check') ?> Every tool on this page</li></ul>
            <a class="btn <?= $pro ? 'btn-white' : 'btn-ink' ?> btn-lg btn-block" href="<?= url('/signup') ?>">Start free</a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="lx-faq" id="faq"><div class="pub-wrap">
    <h2 data-reveal>Good questions.</h2>
    <div>
    <?php foreach ([
        ['Do members need an app?', 'No. They get a link on WhatsApp that opens in any phone browser.'],
        ['Does the money come to you?', 'No. Members pay your own UPI ID, straight into your bank. We never hold your money.'],
        ['Do you send WhatsApp messages for me?', 'Reminders go out by themselves as phone notifications or email. For WhatsApp, the message opens ready on your phone and you tap send. This keeps it free.'],
        ['What if the internet or the computer is off?', 'It works from a phone too. Staff can mark a visit with one tap, and a payment can be entered later with its real date.'],
        ['Can my staff see my income?', 'Only if you make them a manager. Receptionists and trainers see what they need for their work.'],
        ['Can I take my data out?', 'Yes, any time, as an Excel file. A copy is also saved every day.'],
    ] as [$q, $a]): ?>
      <details data-reveal><summary><?= $q ?><i aria-hidden="true"></i></summary><p><?= $a ?></p></details>
    <?php endforeach; ?>
    </div>
  </div></section>

  <section class="lx-final" style="--photo:url('<?= $img('dumbbell-rack') ?>')">
    <div class="lx-rings" aria-hidden="true"><?php foreach ($steps as [$c]): ?><i class="plate-<?= $c ?>"></i><?php endforeach; ?></div>
    <div data-reveal><h2>Your turn to rest between sets.</h2><p>Two minutes to start. Free for <?= $trial ?> days.</p><a class="btn btn-white btn-lg" href="<?= $start ?>" data-magnet><?= $startLabel ?></a></div>
  </section>
</main>
<footer class="lx-foot"><div class="pub-wrap row-between wrap small"><span>© <?= date('Y') ?> <?= $app ?>. Made in Bhagalpur, Bihar. Photos from Unsplash.</span><span class="row"><a href="<?= url('/privacy') ?>">Privacy</a><a href="<?= url('/terms') ?>">Terms</a><a href="<?= url('/login') ?>">Sign in</a></span></div></footer>
