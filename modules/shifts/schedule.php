<?php
login_required();
if (!can('shift.assign')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

/* --- Filters: user + month --- */
$selectedUser = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$month = $_GET['month'] ?? date('Y-m'); // 'YYYY-MM'
if (!preg_match('/^\d{4}\-\d{2}$/', $month)) $month = date('Y-m');

// Load users (simple: all active users; adjust to your system if you have departments)
$users = $pdo->query("SELECT id, full_name FROM users ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

// month range
$start = $month . '-01';
$daysInMonth = (int)date('t', strtotime($start));

/* --- Save (bulk upsert) --- */
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_all'])) {
  $selectedUser = (int)($_POST['user_id'] ?? 0);
  $month = $_POST['month'] ?? $month;
  $start = $month . '-01';
  $daysInMonth = (int)date('t', strtotime($start));

  if ($selectedUser > 0) {
    $ins = $pdo->prepare("
      INSERT INTO planned_shifts (user_id, work_date, planned_start, planned_end, planned_break_min, note)
      VALUES (?,?,?,?,?,?)
      ON DUPLICATE KEY UPDATE
        planned_start = VALUES(planned_start),
        planned_end = VALUES(planned_end),
        planned_break_min = VALUES(planned_break_min),
        note = VALUES(note),
        updated_at = CURRENT_TIMESTAMP
    ");

    $del = $pdo->prepare("DELETE FROM planned_shifts WHERE user_id=? AND work_date=?");

    for ($d=1; $d <= $daysInMonth; $d++) {
      $wd = sprintf('%s-%02d', $month, $d);
      $st = trim($_POST['start'][$d] ?? '');
      $en = trim($_POST['end'][$d] ?? '');
      $br = trim($_POST['break'][$d] ?? '');
      $note = trim($_POST['note'][$d] ?? '');

      // if all empty -> consider clear (delete)
      if ($st==='' && $en==='' && $br==='' && $note==='') {
        $del->execute([$selectedUser, $wd]);
        continue;
      }

      // basic sanity for time fields (HH:MM)
      $st = preg_match('/^\d{2}:\d{2}$/', $st) ? $st : null;
      $en = preg_match('/^\d{2}:\d{2}$/', $en) ? $en : null;
      $br = ($br !== '' && is_numeric($br)) ? (int)$br : null;

      // require both start & end to save row
      if ($st && $en) {
        $ins->execute([$selectedUser, $wd, $st, $en, $br, $note ?: null]);
      }
    }
    $flash = ['type'=>'ok','text'=>'განრიგი შენახულია.'];
  } else {
    $flash = ['type'=>'error','text'=>'აირჩიეთ თანამშრომელი.'];
  }
}

/* --- Load current month plan for selected user --- */
$plan = [];
if ($selectedUser > 0) {
  $st = $pdo->prepare("SELECT work_date, planned_start, planned_end, planned_break_min, note
                       FROM planned_shifts
                       WHERE user_id=? AND work_date BETWEEN ? AND ?
                       ORDER BY work_date");
  $to = date('Y-m-t', strtotime($start));
  $st->execute([$selectedUser, $start, $to]);
  foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $day = (int)substr($r['work_date'], -2);
    $plan[$day] = $r;
  }
}

/* --- helpers --- */
function dayName($ymd) {
  $map = ['კვ', 'ორ', 'სამ', 'ოთხ', 'ხუთ', 'პარ', 'შაბ'];
  $w = (int)date('w', strtotime($ymd)); // 0=Sun
  return $map[$w];
}
?>
<h2 class="m0 mb12">ცვლების განრიგი (Planner)</h2>

<?php if ($flash): ?>
  <div class="alert" style="<?= $flash['type']==='ok' ? 'background:#ecfdf5;border-color:#bbf7d0;color:#065F46' : '' ?>">
    <?=htmlspecialchars($flash['text'])?>
  </div>
<?php endif; ?>

<form method="get" class="row" style="margin-bottom:10px">
  <input type="hidden" name="page" value="shifts">
  <input type="hidden" name="tab" value="schedule">
  <div class="col">
    <label>თანამშრომელი</label>
    <select name="user_id" required>
      <option value="0">(აირჩიე)</option>
      <?php foreach ($users as $u): ?>
        <option value="<?=$u['id']?>" <?= $selectedUser===$u['id']?'selected':'' ?>>
          <?=htmlspecialchars($u['full_name'] ?: ('#'.$u['id']))?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col">
    <label>თვე</label>
    <input type="month" name="month" value="<?=htmlspecialchars($month)?>">
  </div>
  <div class="col" style="align-self:end">
    <button type="submit">გახსნა</button>
  </div>
</form>

<?php if ($selectedUser>0): ?>
  <form method="post">
    <input type="hidden" name="page" value="shifts">
    <input type="hidden" name="tab" value="schedule">
    <input type="hidden" name="user_id" value="<?=$selectedUser?>">
    <input type="hidden" name="month" value="<?=htmlspecialchars($month)?>">

    <div class="card" style="margin-bottom:8px; display:flex; gap:8px; align-items:center; flex-wrap:wrap">
      <button type="button" onclick="copyTemplate()">Mon–Fri შაბლონი</button>
      <div class="muted">შენიშვნა: ცარიელი სტრიქონი = Clear იმ დღის ჩანაწერი</div>
    </div>

    <div class="card" style="padding:0">
      <table class="table">
        <thead>
          <tr>
            <th style="width:88px">დღე</th>
            <th>Start (HH:MM)</th>
            <th>End (HH:MM)</th>
            <th>Break (min)</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php for ($d=1; $d <= $daysInMonth; $d++):
            $wd = sprintf('%s-%02d', $month, $d);
            $day = $plan[$d]['work_date'] ?? $wd;
            $st  = $plan[$d]['planned_start'] ?? '';
            $en  = $plan[$d]['planned_end'] ?? '';
            $br  = isset($plan[$d]['planned_break_min']) ? (int)$plan[$d]['planned_break_min'] : '';
            $nt  = $plan[$d]['note'] ?? '';
            $dow = dayName($wd);
          ?>
          <tr>
            <td><b><?=sprintf('%02d', $d)?></b> <span class="muted">(<?= $dow ?>)</span></td>
            <td><input name="start[<?=$d?>]" value="<?=htmlspecialchars($st)?>" placeholder="09:00"></td>
            <td><input name="end[<?=$d?>]"   value="<?=htmlspecialchars($en)?>" placeholder="18:00"></td>
            <td><input name="break[<?=$d?>]" value="<?=htmlspecialchars($br)?>" placeholder="60"></td>
            <td><input name="note[<?=$d?>]"  value="<?=htmlspecialchars($nt)?>" placeholder=""></td>
          </tr>
          <?php endfor; ?>
        </tbody>
      </table>
    </div>

    <div class="row" style="margin-top:8px">
      <div class="col">
        <button type="submit" name="save_all" value="1">Save All</button>
      </div>
    </div>
  </form>

  <script>
    function copyTemplate(){
      const st = prompt('Template Start (HH:MM), ex: 09:00');
      if (!st) return;
      const en = prompt('Template End (HH:MM), ex: 18:00');
      if (!en) return;
      const br = prompt('Break minutes (optional), ex: 60', '');
      const rows = document.querySelectorAll('tbody tr');
      rows.forEach((tr,idx)=>{
        // day of week is printed in first cell "(ორ/სამ/...)" — approximate Mon–Fri as index 1..5
        const dayCell = tr.children[0].innerText || '';
        // naive: skip weekend if text contains 'შაბ' or 'კვ'
        if (dayCell.includes('შაბ') || dayCell.includes('კვ')) return;
        tr.querySelector('input[name^="start"]').value = st;
        tr.querySelector('input[name^="end"]').value   = en;
        tr.querySelector('input[name^="break"]').value = br || '';
      });
    }
  </script>
<?php else: ?>
  <div class="card">აირჩიეთ თანამშრომელი და თვე.</div>
<?php endif; ?>
