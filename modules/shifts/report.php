<?php
login_required();
$pdo = db();

$canFull = can('shift.report.full');
$canTeam = can('shift.report.team');
if (!$canFull && !$canTeam) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

/* --- Helpers (local) --- */
function col_exists(PDO $pdo, string $table, string $col): bool {
  $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  $st->execute([$table, $col]);
  return (bool)$st->fetchColumn();
}
function dt($s){ return date('Y-m-d', strtotime($s)); }
function hm($s){ return $s ? substr($s,0,5) : '—'; }

/* UI badge helper (Phase 11) */
function shifts_badge(string $kind, string $text): string {
  $palette = [
    'ok'        => 'background:#ecfdf5;color:#065f46;border:1px solid #bbf7d0;',
    'violation' => 'background:#fef2f2;color:#7f1d1d;border:1px solid #fecaca;',
    'excused'   => 'background:#fffbeb;color:#78350f;border:1px solid #fde68a;',
    'absent'    => 'background:#fee2e2;color:#7f1d1d;border:1px solid #fecaca;',
    'off'       => 'background:#f8fafc;color:#334155;border:1px solid #e2e8f0;',
  ];
  $style = $palette[$kind] ?? $palette['off'];
  return '<span style="display:inline-block;padding:3px 8px;border-radius:999px;font-size:12px;line-height:1;'.$style.'">'.htmlspecialchars($text).'</span>';
}

/* Break duration helper (Phase 12) */
function compute_break_minutes(array $events): int {
  $minutes = 0;
  $open = null; // timestamp of last break_start
  foreach ($events as $ev) {
    if ($ev['action'] === 'break_start') {
      if ($open === null) $open = strtotime($ev['ts']);
    } elseif ($ev['action'] === 'break_end') {
      if ($open !== null) {
        $end = strtotime($ev['ts']);
        if ($end > $open) {
          $minutes += (int) floor( ($end - $open) / 60 );
        }
        $open = null;
      }
    }
  }
  return $minutes; // dangling start ignored (no end)
}

$hasDept = col_exists($pdo, 'users', 'department_id');

/* --- Safe name expression depending on columns that actually exist --- */
$hasFullName = col_exists($pdo,'users','full_name');
$hasUsername = col_exists($pdo,'users','username');
$hasEmail    = col_exists($pdo,'users','email');

$nameParts = [];
if ($hasFullName) $nameParts[] = 'u.full_name';
if ($hasUsername) $nameParts[] = 'u.username';
if ($hasEmail)    $nameParts[] = 'u.email';

$nameExpr = $nameParts ? ('COALESCE('.implode(',', $nameParts).', CONCAT("User#",u.id))')
                       : 'CONCAT("User#",u.id)';

/* --- Filters --- */
$month = $_GET['month'] ?? date('Y-m'); // YYYY-MM
if (!preg_match('/^\d{4}\-\d{2}$/', $month)) $month = date('Y-m');

$from = $_GET['from'] ?? ($month.'-01');
$to   = $_GET['to']   ?? date('Y-m-t', strtotime($from));

$selectedDept = $hasDept ? (int)($_GET['department_id'] ?? 0) : 0;
$selectedUser = (int)($_GET['user_id'] ?? 0);

/* Scope (HR sees all; Manager sees team/department) */
$current = current_user();
$scopeWhere = "1=1";
$scopeParams = [];

if (!$canFull && $canTeam) {
  if ($hasDept && !empty($current['department_id'])) {
    $scopeWhere = "u.department_id = ?";
    $scopeParams = [$current['department_id']];
  } else {
    // fallback: only self if no dept column
    $scopeWhere = "u.id = ?";
    $scopeParams = [$current['id']];
  }
}

/* Optional filter overrides (only if HR/full OR within team scope) */
if ($hasDept && $selectedDept > 0) {
  $scopeWhere .= " AND u.department_id = ?";
  $scopeParams[] = $selectedDept;
}
if ($selectedUser > 0) {
  $scopeWhere .= " AND u.id = ?";
  $scopeParams[] = $selectedUser;
}

/* --- Load user list per scope --- */
$sqlUsers = "SELECT u.id, {$nameExpr} AS full_name"
          . ($hasDept ? ", u.department_id" : "")
          . " FROM users u WHERE {$scopeWhere} ORDER BY full_name";
$stUsers = $pdo->prepare($sqlUsers);
$stUsers->execute($scopeParams);
$users = $stUsers->fetchAll(PDO::FETCH_ASSOC);
$userIds = array_column($users, 'id');

/* Dept list (if exists) */
$depts = [];
if ($hasDept) {
  // naive: read distinct from current scope
  $dsql = "SELECT DISTINCT u.department_id AS id FROM users u WHERE {$scopeWhere} AND u.department_id IS NOT NULL ORDER BY id";
  $ds = $pdo->prepare($dsql);
  $ds->execute($scopeParams);
  $depts = $ds->fetchAll(PDO::FETCH_ASSOC);
}

/* If no users in scope -> empty page */
if (!$userIds) {
  ?>
  <h2 class="m0 mb12">დასწრების რეპორტი</h2>
  <div class="card">ამ ფილტრებით თანამშრომლები ვერ მოიძებნა.</div>
  <?php
  return;
}

/* --- Fetch planned shifts for range --- */
$inUsers = implode(',', array_fill(0, count($userIds), '?'));
$paramsPS = array_merge($userIds, [$from, $to]);
$ps = $pdo->prepare("SELECT user_id, work_date, planned_start, planned_end, planned_break_min
                     FROM planned_shifts
                     WHERE user_id IN ($inUsers) AND work_date BETWEEN ? AND ?
                     ORDER BY user_id, work_date");
$ps->execute($paramsPS);
$planned = [];
while ($r = $ps->fetch(PDO::FETCH_ASSOC)) {
  $planned[$r['user_id']][$r['work_date']] = $r;
}

/* --- Fetch logs for range (min in / max out / breaks count) --- */
$paramsLG = array_merge($userIds, [$from, $to]);
$lg = $pdo->prepare("
  SELECT user_id, work_date,
         MIN(CASE WHEN action='clock_in'  THEN ts END) AS first_in,
         MAX(CASE WHEN action='clock_out' THEN ts END) AS last_out,
         SUM(CASE WHEN action='break_start' THEN 1 ELSE 0 END) AS br_starts,
         SUM(CASE WHEN action='break_end'   THEN 1 ELSE 0 END) AS br_ends
    FROM shift_logs
   WHERE user_id IN ($inUsers) AND work_date BETWEEN ? AND ?
   GROUP BY user_id, work_date
   ORDER BY user_id, work_date
");
$lg->execute($paramsLG);
$logs = [];
while ($r = $lg->fetch(PDO::FETCH_ASSOC)) {
  $logs[$r['user_id']][$r['work_date']] = $r;
}

/* --- Fetch raw break events and compute minutes per user/day (Phase 12) --- */
$paramsBE = array_merge($userIds, [$from, $to]);
$be = $pdo->prepare("
  SELECT user_id, work_date, action, ts
    FROM shift_logs
   WHERE user_id IN ($inUsers)
     AND work_date BETWEEN ? AND ?
     AND action IN ('break_start','break_end')
   ORDER BY user_id, work_date, ts
");
$be->execute($paramsBE);

$breakMin = [];           // [uid][date] = minutes
$bucket = [];             // temp events for current uid/date
$curUid = null; $curDate = null;

while ($r = $be->fetch(PDO::FETCH_ASSOC)) {
  $uid = (int)$r['user_id'];
  $wd  = $r['work_date'];
  if ($curUid !== $uid || $curDate !== $wd) {
    if ($curUid !== null && $curDate !== null) {
      $breakMin[$curUid][$curDate] = compute_break_minutes($bucket);
    }
    $curUid = $uid; $curDate = $wd; $bucket = [];
  }
  $bucket[] = ['action'=>$r['action'], 'ts'=>$r['ts']];
}
// flush last bucket
if ($curUid !== null && $curDate !== null) {
  $breakMin[$curUid][$curDate] = compute_break_minutes($bucket);
}
unset($bucket);

/* --- Excused map load (Phase 6) --- */
$ex = [];
$exStmt = $pdo->prepare("SELECT user_id, work_date, excused, reason FROM shift_excused WHERE user_id IN ($inUsers) AND work_date BETWEEN ? AND ?");
$exStmt->execute(array_merge($userIds, [$from, $to]));
while ($r = $exStmt->fetch(PDO::FETCH_ASSOC)) {
  $ex[$r['user_id']][$r['work_date']] = $r;
}

/* --- Handle Excused toggle (POST) --- */
$flashExc = null;
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['__exc_act'])) {
  // allow only HR full (or add || $canTeam to allow managers too)
  if ($canFull /* || $canTeam */) {
    $act   = $_POST['__exc_act'];                // 'mark' | 'unmark'
    $uidP  = (int)($_POST['uid'] ?? 0);
    $dateP = $_POST['date'] ?? '';
    $reason= trim($_POST['reason'] ?? '');

    if ($uidP && preg_match('/^\d{4}\-\d{2}\-\d{2}$/', $dateP)) {
      if ($act === 'mark') {
        $q = $pdo->prepare("INSERT INTO shift_excused (user_id, work_date, excused, reason, updated_by)
                            VALUES (?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE excused=VALUES(excused), reason=VALUES(reason), updated_by=VALUES(updated_by)");
        $q->execute([$uidP, $dateP, 1, $reason ?: null, (int)$current['id']]);
        $flashExc = ['type'=>'ok','text'=>'დღე მონიშნულია საპატიოდ.'];
      } elseif ($act === 'unmark') {
        $q = $pdo->prepare("INSERT INTO shift_excused (user_id, work_date, excused, reason, updated_by)
                            VALUES (?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE excused=0, reason=NULL, updated_by=VALUES(updated_by)");
        $q->execute([$uidP, $dateP, 0, null, (int)$current['id']]);
        $flashExc = ['type'=>'ok','text'=>'საპატიო სტატუსი მოხსნილია.'];
      }
      // refresh excused map
      $exStmt->execute(array_merge($userIds, [$from, $to]));
      $ex = [];
      while ($r = $exStmt->fetch(PDO::FETCH_ASSOC)) {
        $ex[$r['user_id']][$r['work_date']] = $r;
      }
    } else {
      $flashExc = ['type'=>'error','text'=>'არასწორი მონაცემებია excused მოქმედებისთვის.'];
    }
  } else {
    $flashExc = ['type'=>'error','text'=>'ნებართვა არ გაქვთ excused სტატუსის ცვლილებაზე.'];
  }
}

/* --- Grace minutes setting (Phase 8): read & save inline (HR only saves) --- */
$graceMin = 5;
try {
  $qg = $pdo->prepare("SELECT sval FROM app_settings WHERE skey='shift_grace_min' LIMIT 1");
  $qg->execute();
  $val = $qg->fetchColumn();
  if ($val !== false && is_numeric($val)) $graceMin = (int)$val;
} catch (Throwable $e) {
  // ignore; fallback 5
}

$flashGrace = null;
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['__save_grace']) && $canFull) {
  $newGrace = (int)$_POST['grace_min'];
  if ($newGrace < 0) $newGrace = 0;
  $up = $pdo->prepare("INSERT INTO app_settings (skey, sval) VALUES ('shift_grace_min', ?)
                       ON DUPLICATE KEY UPDATE sval=VALUES(sval), updated_at=CURRENT_TIMESTAMP");
  $up->execute([ (string)$newGrace ]);
  $graceMin = $newGrace;
  $flashGrace = ['type'=>'ok','text'=>'Grace minutes განახლდა.'];
}
$graceSec = $graceMin * 60;

/* --- per-day calc (status, late/early, excused) --- */
function calc_status($pRow, $lRow, $excRow, int $graceSec): array {
  // returns [icon, status, first_in, last_out, excReason]
  if (!$pRow) return ['⚪','off', null, null, null];

  $first_in = $lRow['first_in'] ?? null;
  $last_out = $lRow['last_out'] ?? null;

  if (!$first_in && !$last_out) {
    if ($excRow && !empty($excRow['excused'])) return ['🟡','excused', null, null, $excRow['reason'] ?? null];
    return ['🔴','absent', null, null, null];
  }

  $late = $early = false;
  if ($first_in) {
    $pi = strtotime($first_in);
    $ps = strtotime(substr($first_in,0,10).' '.($pRow['planned_start'] ?? '00:00'));
    $late = ($pi > $ps + $graceSec);
  } else {
    $late = true; // planned but no in
  }
  if ($last_out) {
    $po = strtotime($last_out);
    $pe = strtotime(substr($last_out,0,10).' '.($pRow['planned_end'] ?? '23:59'));
    $early = ($po < $pe - $graceSec);
  } else {
    $early = true; // planned but no out
  }

  if ($late || $early) {
    if ($excRow && !empty($excRow['excused'])) return ['🟡','excused', $first_in, $last_out, $excRow['reason'] ?? null];
    return ['🔴','violation', $first_in, $last_out, null];
  }
  return ['🟢','ok', $first_in, $last_out, null];
}

/* --- Export handlers (CSV + XLS) --- */
$export = $_GET['export'] ?? '';

if ($export === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=attendance_'.$from.'_'.$to.'.csv');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['User','Date','Planned Start','Planned End','First In','Last Out','Break (min)','Status','Excuse Reason','Grace (min)']);
  foreach ($users as $u) {
    $uid = (int)$u['id'];
    $date = $from;
    while ($date <= $to) {
      $pRow = $planned[$uid][$date] ?? null;
      $lRow = $logs[$uid][$date] ?? null;
      $exc  = $ex[$uid][$date] ?? null;
      [$icon,$st,$fi,$lo,$excReason] = calc_status($pRow,$lRow,$exc, $graceSec);
      $bm = (int)($breakMin[$uid][$date] ?? 0);
      fputcsv($out, [
        $u['full_name'],
        $date,
        $pRow['planned_start'] ?? '',
        $pRow['planned_end']   ?? '',
        $fi ?: '',
        $lo ?: '',
        $bm,
        $st,
        $excReason ?: '',
        $graceMin
      ]);
      $date = date('Y-m-d', strtotime($date.' +1 day'));
    }
  }
  fclose($out);
  exit;
}

if ($export === 'xls') {
  header('Content-Type: application/vnd.ms-excel; charset=utf-8');
  header('Content-Disposition: attachment; filename=attendance_'.$from.'_'.$to.'.xls');
  echo "<table border='1'>";
  echo "<tr>
          <th>User</th>
          <th>Date</th>
          <th>Planned Start</th>
          <th>Planned End</th>
          <th>First In</th>
          <th>Last Out</th>
          <th>Break (min)</th>
          <th>Status</th>
          <th>Reason</th>
          <th>Grace (min)</th>
        </tr>";
  foreach ($users as $u) {
    $uid = (int)$u['id'];
    $date = $from;
    while ($date <= $to) {
      $pRow = $planned[$uid][$date] ?? null;
      $lRow = $logs[$uid][$date] ?? null;
      $exc  = $ex[$uid][$date] ?? null;
      [$icon,$st,$fi,$lo,$excReason] = calc_status($pRow,$lRow,$exc, $graceSec);
      $bm = (int)($breakMin[$uid][$date] ?? 0);

      echo "<tr>";
      echo "<td>".htmlspecialchars($u['full_name'])."</td>";
      echo "<td>".htmlspecialchars($date)."</td>";
      echo "<td>".htmlspecialchars($pRow['planned_start'] ?? '')."</td>";
      echo "<td>".htmlspecialchars($pRow['planned_end'] ?? '')."</td>";
      echo "<td>".htmlspecialchars($fi ? substr($fi,11,5) : '')."</td>";
      echo "<td>".htmlspecialchars($lo ? substr($lo,11,5) : '')."</td>";
      echo "<td>".(int)$bm."</td>";
      echo "<td>".htmlspecialchars($st)."</td>";
      echo "<td>".htmlspecialchars($excReason ?? '')."</td>";
      echo "<td>".(int)$graceMin."</td>";
      echo "</tr>";

      $date = date('Y-m-d', strtotime($date.' +1 day'));
    }
  }
  echo "</table>";
  exit;
}

?>
<h2 class="m0 mb12">დასწრების რეპორტი</h2>

<?php if (!empty($flashExc)): ?>
  <div class="alert" style="<?= $flashExc['type']==='ok' ? 'background:#ecfdf5;border-color:#bbf7d0;color:#065F46' : '' ?>">
    <?=htmlspecialchars($flashExc['text'])?>
  </div>
<?php endif; ?>

<?php if (!empty($flashGrace)): ?>
  <div class="alert" style="<?= $flashGrace['type']==='ok' ? 'background:#ecfdf5;border-color:#bbf7d0;color:#065F46' : '' ?>">
    <?=htmlspecialchars($flashGrace['text'])?>
  </div>
<?php endif; ?>

<form method="get" class="row" style="margin-bottom:10px">
  <input type="hidden" name="page" value="shifts">
  <input type="hidden" name="tab" value="report">
  <div class="col">
    <label>თვე</label>
    <input type="month" name="month" value="<?=htmlspecialchars($month)?>" onchange="
      const m=this.value||'<?=htmlspecialchars($month)?>';
      const f=document.querySelector('input[name=from]'); const t=document.querySelector('input[name=to]');
      f.value=m+'-01'; t.value=(new Date(m+'-01').toISOString().slice(0,7)+'-'+new Date(new Date(m+'-01').getFullYear(), new Date(m+'-01').getMonth()+1,0).getDate().toString().padStart(2,'0'));
    ">
  </div>
  <div class="col">
    <label>From</label>
    <input type="date" name="from" value="<?=htmlspecialchars($from)?>">
  </div>
  <div class="col">
    <label>To</label>
    <input type="date" name="to" value="<?=htmlspecialchars($to)?>">
  </div>
  <?php if ($hasDept): ?>
  <div class="col">
    <label>დეპარტამენტი</label>
    <input type="number" name="department_id" value="<?= $selectedDept ?: '' ?>" placeholder="ID">
  </div>
  <?php endif; ?>
  <div class="col">
    <label>თანამშრომელი (ID)</label>
    <input type="number" name="user_id" value="<?= $selectedUser ?: '' ?>" placeholder="ID">
  </div>
  <div class="col" style="align-self:end">
    <button type="submit" title="განაახლე რეპორტი">ნახვა</button>
    <a class="btn" title="CSV ექსპორტი (ფილტრების მიხედვით)" href="?page=shifts&tab=report&from=<?=htmlspecialchars($from)?>&to=<?=htmlspecialchars($to)?>&user_id=<?=$selectedUser?>&department_id=<?=$selectedDept?>&export=csv">Export CSV</a>
    <a class="btn" title="Excel ექსპორტი (ფილტრების მიხედვით)" href="?page=shifts&tab=report&from=<?=htmlspecialchars($from)?>&to=<?=htmlspecialchars($to)?>&user_id=<?=$selectedUser?>&department_id=<?=$selectedDept?>&export=xls">Export XLS</a>
  </div>

  <?php if ($hasDept && !$canFull && $canTeam && !empty($current['department_id'])): ?>
    <div class="col" style="align-self:end">
      <a class="btn" href="?page=shifts&tab=report&from=<?=htmlspecialchars($from)?>&to=<?=htmlspecialchars($to)?>&department_id=<?=(int)$current['department_id']?>" title="ჩემი გუნდის სწრაფი ფილტრი">ჩემი გუნდი</a>
    </div>
  <?php endif; ?>
</form>

<?php if ($canFull): ?>
  <div class="card" style="margin-bottom:12px; display:flex; gap:12px; align-items:end; flex-wrap:wrap">
    <form method="post" class="row" style="gap:8px; align-items:end">
      <input type="hidden" name="page" value="shifts">
      <input type="hidden" name="tab" value="report">
      <input type="hidden" name="__save_grace" value="1">
      <div class="col">
        <label>Grace minutes (დაგვიანება/ადრე წასვლა)</label>
        <input type="number" min="0" name="grace_min" value="<?= (int)$graceMin ?>" style="width:120px">
      </div>
      <div>
        <button type="submit" title="შეინახე ახალი Grace">Save</button>
      </div>
      <div class="muted">ეს მნიშვნელობა მოქმედებს სტატუსის კალკულაციაზე და ექსპორტზე.</div>
    </form>
  </div>
<?php endif; ?>

<div class="card" style="padding:0; overflow:auto">
  <table class="table">
    <thead style="position:sticky;top:0;background:#fff;z-index:1">
      <tr>
        <th>თანამშრომელი</th>
        <th>თარიღი</th>
        <th>გეგმური</th>
        <th>ფაქტი</th>
        <th>Break (min)</th>
        <th>სტატუსი</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): 
        $uid = (int)$u['id'];
        $date = $from;
        while ($date <= $to):
          $pRow = $planned[$uid][$date] ?? null;
          $lRow = $logs[$uid][$date] ?? null;
          $exc  = $ex[$uid][$date] ?? null;
          [$icon,$st,$fi,$lo,$excReason] = calc_status($pRow,$lRow,$exc, $graceSec);
          $planStr = $pRow ? (hm($pRow['planned_start']).'–'.hm($pRow['planned_end'])) : '—';
          $factStr = ($fi?substr($fi,11,5):'—').'–'.($lo?substr($lo,11,5):'—');
          $bm = (int)($breakMin[$uid][$date] ?? 0);

          $kindMap = [
            'ok'        => ['ok','სტაბილური'],
            'violation' => ['violation','დარღვევა'],
            'absent'    => ['absent','არ გამოცხადდა'],
            'off'       => ['off','დასვენება'],
            'excused'   => ['excused','საპატიო'],
          ];
          $km = $kindMap[$st] ?? ['off','დასვენება'];
      ?>
      <tr>
        <td><?=htmlspecialchars($u['full_name'])?></td>
        <td><?=htmlspecialchars($date)?></td>
        <td><?=htmlspecialchars($planStr)?></td>
        <td><?=htmlspecialchars($factStr)?></td>
        <td><?= $bm ?></td>
        <td>
          <?= shifts_badge($km[0], $km[1]) ?>
          <?php if ($st==='excused' && !empty($excReason)): ?>
            <span title="მიზეზი: <?=htmlspecialchars($excReason)?>" style="margin-left:6px;cursor:help">ℹ️</span>
          <?php endif; ?>

          <?php if ($canFull /* || $canTeam */): ?>
            <form method="post" style="margin-top:4px; display:flex; gap:4px; align-items:center">
              <input type="hidden" name="page" value="shifts">
              <input type="hidden" name="tab" value="report">
              <input type="hidden" name="uid" value="<?=$uid?>">
              <input type="hidden" name="date" value="<?=htmlspecialchars($date)?>">
              <?php if ($st!=='excused'): ?>
                <input type="hidden" name="__exc_act" value="mark">
                <input type="text" name="reason" placeholder="მიზეზი..." style="width:140px" title="მოკლე ახსნა-განმარტება">
                <button class="btn" title="მონიშვნა საპატიოდ">Mark</button>
              <?php else: ?>
                <input type="hidden" name="__exc_act" value="unmark">
                <button class="btn" title="საპატიო სტატუსის მოხსნა">Unmark</button>
              <?php endif; ?>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php
          $date = date('Y-m-d', strtotime($date.' +1 day'));
        endwhile;
      endforeach; ?>
      <?php if (!$users): ?>
        <tr><td colspan="6">მონაცემები არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
