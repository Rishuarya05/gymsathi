<?php
/** @var ?array $plan null = choose a list; otherwise what would be added */
$fields = ['name' => 'Name', 'phone' => 'Phone', 'plan' => 'Plan', 'expires' => 'Valid till', 'start' => 'Start', 'joined' => 'Joined', 'dues' => 'Dues', 'email' => 'Email', 'gender' => 'Gender', 'dob' => 'Birthday', 'address' => 'Address'];
?>
<div class="crumbs"><a href="<?= url('/members') ?>">Members</a><?= icon('chevron-right') ?>Import</div>
<div class="page-head" style="margin-top:4px">
  <div>
    <h1><?= $plan ? 'Check before adding' : 'Bring in your members' ?></h1>
    <p><?= $plan ? 'Nothing is saved yet.' : 'From Excel, CSV, or copied from any sheet. No typing them again.' ?></p>
  </div>
</div>

<?php if (!$plan): ?>
  <div class="grid grid-main">
    <form class="card" method="post" action="<?= url('/members/import') ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <div class="card-body stack">
        <div class="field">
          <label class="label" for="file">Excel or CSV file</label>
          <input class="input" type="file" id="file" name="file" accept=".xlsx,.xls,.csv,.tsv,.txt,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" style="padding:9px 12px">
          <?= field_error('file') ?>
        </div>
        <div class="field">
          <label class="label" for="pasted">Or paste the rows here</label>
          <textarea class="textarea mono" id="pasted" name="pasted" rows="9" placeholder="Name&#9;Phone&#9;Plan&#9;Expiry&#9;Dues&#10;Rahul Kumar&#9;98765 43210&#9;Monthly&#9;15/01/2027&#9;0"><?= e(old('pasted')) ?></textarea>
          <span class="hint">In Excel or Google Sheets: select the rows with their headings, copy, and paste.</span>
        </div>
      </div>
      <div class="card-foot row"><button class="btn btn-primary btn-lg" type="submit" style="margin-left:auto">Check the list <?= icon('arrow-right') ?></button></div>
    </form>

    <div class="card" style="align-self:start">
      <div class="card-head"><h2>What you need</h2></div>
      <div class="card-body">
        <p class="muted"><strong>Name</strong> and <strong>Phone</strong> are enough. These are used too if you have them, in any order:</p>
        <div class="var-chips mt-2"><?php foreach (array_slice($fields, 2) as $f): ?><span class="chip"><?= e($f) ?></span><?php endforeach; ?></div>
        <ul class="small muted mt-3 dots">
          <li>With an expiry date, reminders start by themselves.</li>
          <li>With plan and start date, we work out the expiry.</li>
          <li>People you already have are skipped.</li>
          <li>Old payments aren’t added to your collection. Only dues still owed are.</li>
        </ul>
      </div>
    </div>
  </div>

<?php else: $n = count($plan['ready']); $look = array_values(array_filter($plan['ready'], static fn($r) => (bool) $r['note'])); // rows with a doubt come first ?>
  <section class="card stats mb-3">
    <div class="stat"><div class="stat-label">Will be added</div><div class="stat-value"><?= $n ?></div><div class="stat-meta"><?= count(array_filter($plan['ready'], static fn($r) => $r['expires'] !== null)) ?> with a running or past plan</div></div>
    <div class="stat"><div class="stat-label">Already here</div><div class="stat-value"><?= $plan['duplicates'] ?></div><div class="stat-meta">Skipped</div></div>
    <div class="stat"><div class="stat-label">Can’t be added</div><div class="stat-value"><?= count($plan['problems']) ?></div><div class="stat-meta">Listed below</div></div>
    <div class="stat"><div class="stat-label">Dues</div><div class="stat-value"><?= money_short(array_sum(array_column($plan['ready'], 'dues'))) ?></div><div class="stat-meta">Still owed to you</div></div>
  </section>

  <?php if ($plan['problems']): ?>
    <div class="card mb-3">
      <div class="card-head"><div><h2>These rows need a fix</h2><p>The others can be added now. Fix these in your sheet and import it again; nobody is added twice.</p></div></div>
      <div class="list mt-2" style="max-height:260px;overflow:auto">
        <?php foreach (array_slice($plan['problems'], 0, 100) as $p): ?>
          <div class="list-item"><span class="chip">Row <?= (int) $p['line'] ?></span><div class="list-main"><span class="list-title"><?= e($p['name']) ?></span><div class="list-sub"><?= e($p['why']) ?></div></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-head"><div><h2><?= !$n ? 'No one to add' : ($look ? count($look) . ' ' . plural(count($look), 'row') . ' to look at first' : 'First ' . min(10, $n) . ' of ' . $n) ?></h2><p>We read: <?= e(implode(', ', array_map(static fn($k, $h) => $fields[$k] . ' from “' . $h . '”', array_keys($plan['columns']), $plan['columns']))) ?></p></div></div>
    <?php if ($n): ?>
      <div class="table-wrap mt-2">
        <table class="table table-cards">
          <thead><tr><th>Member</th><th>Plan</th><th>From</th><th>Valid till</th><th class="num">Dues</th></tr></thead>
          <tbody>
          <?php foreach (array_slice([...$look, ...array_filter($plan['ready'], static fn($r) => !$r['note'])], 0, max(10, count($look))) as $r): ?>
            <tr>
              <td class="cell-first"><span class="strong"><?= e($r['name']) ?></span><div class="small subtle"><?= e(fmt_phone($r['phone'])) ?></div></td>
              <td data-label="Plan"><?= e($r['plan'] ?: '—') ?></td>
              <td data-label="From"><?= fmt_date($r['start'] ?? $r['joined']) ?></td>
              <td data-label="Valid till"><?= fmt_date($r['expires']) ?><?php if ($r['note']): ?><div class="small text-warn"><?= e($r['note']) ?></div><?php endif; ?></td>
              <td class="num"><?= $r['dues'] > 0 ? money($r['dues']) : '—' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <div class="card-foot row">
      <a class="btn btn-ghost" href="<?= url('/members/import') ?>"><?= icon('arrow-left') ?> Choose another list</a>
      <?php if ($n): ?>
        <form method="post" action="<?= url('/members/import/save') ?>" style="margin-left:auto"><?= csrf_field() ?><button class="btn btn-primary btn-lg" type="submit"><?= icon('check') ?> Add <?= $n ?> <?= plural($n, 'member') ?></button></form>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
