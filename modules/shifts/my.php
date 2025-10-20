<?php
login_required();
if (!can('shift.clock.self')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo   = db();
$user  = current_user();
$uid   = (int)$user['id'];
$today = date('Y-m-d');

/* --- Grace minutes from settings (default 5) --- */
$graceMin = 5;
try {
  $qg = $pdo->prepare("SELECT sval FROM app_settings WHERE skey='shift_grace_min' LIMIT 1");
  $qg->execute();
  $val = $qg->fetchColumn();
  if ($val !== false && is_numeric($val)) $graceMin = (int)$val;
} catch (Throwable $e) {
  // ignore; fallback 5
}
$graceSec = $graceMin * 60;

// ---- helpers (scoped to this module) ---------------------------------------

function get_today_plan(PDO $pdo, int $uid, string $date) {
  $st = $pdo->prepare("SELECT planned_start, planned_end, planned_break_min FROM planned_shifts WHERE user_id=? AND work_date=?");
  $st->execute([$uid, $date]);
  return $st->fetch();
}

function get_today_logs(PDO $pdo, int $uid, string $date): array {
  $st = $pdo->prepare("SELECT action, ts, source_ip FROM shift_logs WHERE user_id=? AND work_date=? ORDER BY ts");
  $st->execute([$uid, $date]);
  return $st->fetchAll();
}

function last_action(array $logs, string $needle): ?array {
  for ($i = count($logs)-1; $i >= 0; $i--) {
    if ($logs[$i]['action'] === $needle) return $logs[$i];
  }
  return null;
}

function current_state(array $logs): string {
  // naive FSM: none -> working -> break -> working -> finished
  $hasIn  = last_action($logs, 'clock_in')  !== null;
  $hasOut = last_action($logs, 'clock_out') !== null;

  if (!$hasIn) return 'idle';
  if ($hasOut) return 'finished';

  // if last is break_start without break_end -> on_break
  $last = end($logs);
  if ($last && $last['action'] === 'break_start') return 'on_break';

  return 'working';
}

function can_trigger(string $state, string $action): bool {
  // allowed transitions
  $map = [
    'idle'     => ['clock_in'],
    'working'  => ['break_start','clock_out'],
    'on_break' => ['break_end'],
    'finished' => [], // no actions
  ];
  return in_array($action, $map[$state] ?? [], true);
}

function fmt_hm(?string $time): string {
  if (!$time) return '—';
  return substr($time, 0, 5);
}

function fmt_ts(?string $ts): string {
  if (!$ts) return '—';
  return date('H:i', strtotime($ts));
}

/** Badge renderer (UI polish) */
function badge(string $kind, string $text): string {
  // Minimal inline styles (არ ვეხებით design.php)
  $palette = [
    'ok'        => 'background:#ecfdf5;color:#065f46;border:1px solid #bbf7d0;',
    'violation' => 'background:#fef2f2;color:#7f1d1d;border:1px solid #fecaca;',
    'excused'   => 'background:#fffbeb;color:#78350f;border:1px solid #fde68a;',
    'absent'    => 'background:#fee2e2;color:#7f1d1d;border:1px solid #fecaca;',
    'off'       => 'background:#f8fafc;color:#334155;border:1px solid #e2e8f0;',
    'working'   => 'background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;',
    'on_break'  => 'background:#f1f5f9;color:#0f172a;border:1px solid #e2e8f0;',
    'finished'  => 'background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;',
    'idle'      => 'background:#f8fafc;color:#334155;border:1px solid #e2e8f0;',
  ];
  $style = $palette[$kind] ?? $palette['idle'];
  return '<span style="display:inline-block;padding:3px 8px;border-radius:999px;font-size:12px;line-height:1;'.$style.'">'.htmlspecialchars($text).'</span>';
}

// ---- handle POST (actions) --------------------------------------------------

$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  $action = $_POST['action'];
  $ip     = get_client_ip();

  if (!is_allowed_ip($ip)) {
    $flash = ['type'=>'error','text'=>'Clock ქმედება ნებადართულია მხოლოდ ოფისის ქსელიდან.'];
  } else {
    $logs  = get_today_logs($pdo, $uid, $today);
    $state = current_state($logs);

    if (!can_trigger($state, $action)) {
      $flash = ['type'=>'error','text'=>'ამ მოქმედების შესრულება ამ ეტაპზე შეუძლებელია (სტატუსი: '.$state.').'];
    } else {
      $stmt = $pdo->prepare("INSERT INTO shift_logs (user_id, work_date, action, ts, source_ip, user_agent) VALUES (?,?,?,?,?,?)");
      $stmt->execute([$uid, $today, $action, now_ts(), $ip, $_SERVER['HTTP_USER_AGENT'] ?? '']);
      $flash = ['type'=>'ok','text'=>'ქმედება წარმატებით დარეგისტრირდა.'];
      // refresh state
      $logs = get_today_logs($pdo, $uid, $today);
    }
  }
}

// ---- compute view model -----------------------------------------------------

$plan = get_today_plan($pdo, $uid, $today);
$logs = get_today_logs($pdo, $uid, $today);
$state = current_state($logs);

// pull first in / last out
$firstIn = null; $lastOut = null;
foreach ($logs as $row) {
  if ($row['action']==='clock_in' && !$firstIn) $firstIn = $row['ts'];
  if ($row['action']==='clock_out') $lastOut = $row['ts'];
}

// last 5 days mini history
$hist = $pdo->prepare("
  SELECT ps.work_date,
         ps.planned_start, ps.planned_end,
         (SELECT MIN(ts) FROM shift_logs WHERE user_id=? AND work_date=ps.work_date AND action='clock_in') AS first_in,
         (SELECT MAX(ts) FROM shift_logs WHERE user_id=? AND work_date=ps.work_date AND action='clock_out') AS last_out,
         (SELECT COUNT(*) FROM shift_logs WHERE user_id=? AND work_date=ps.work_date AND action='break_start') AS breaks_cnt
    FROM planned_shifts ps
   WHERE ps.user_id=? AND ps.work_date <= ?
   ORDER BY ps.work_date DESC
   LIMIT 5
");
$hist->execute([$uid,$uid,$uid,$uid,$today]);
$history = $hist->fetchAll();

/* --- status color helper (now with $graceSec) --- */
function day_status_color($planned_start,$planned_end,$first_in,$last_out, int $graceSec): array {
  if (!$planned_start && !$planned_end) return ['⚪','off'];
  if (!$first_in && !$last_out)        return ['🔴','absent'];

  $late = false; $early = false;

  if ($first_in) {
    $pi = strtotime($first_in);
    // use first_in date to build comparable planned_start datetime
    $baseDate = substr($first_in, 0, 10);
    $ps = strtotime($baseDate.' '.$planned_start);
    $late = ($pi > $ps + $graceSec);
  } else {
    $late = true; // planned but no clock_in
  }

  if ($last_out) {
    $po = strtotime($last_out);
    $loDate = substr($last_out, 0, 10);
    $pe = strtotime($loDate.' '.$planned_end);
    $early = ($po < $pe - $graceSec);
  } else {
    $early = true; // planned but no clock_out
  }

  if ($late || $early) return ['🔴','violation'];
  return ['🟢','ok'];
}

?>
<h2 class="m0 mb12">ჩემი ცვლა — დღეს (<?=htmlspecialchars($today)?>)</h2>

<?php if ($flash): ?>
  <div class="alert" style="<?= $flash['type']==='ok' ? 'background:#ecfdf5;border-color:#bbf7d0;color:#065F46' : '' ?>">
    <?=htmlspecialchars($flash['text'])?>
  </div>
<?php endif; ?>

<div class="grid grid-2">
  <div class="card">
    <h3 class="m0 mb12">დღევანდელი გეგმური ცვლა</h3>
    <?php if ($plan): ?>
      <div><b>დასაწყისი:</b> <?=fmt_hm($plan['planned_start'])?></div>
      <div><b>დასასრული:</b> <?=fmt_hm($plan['planned_end'])?></div>
      <div><b>გეგმური პაუზა:</b> <?= $plan['planned_break_min'] ? (int)$plan['planned_break_min'].' წთ' : '—' ?></div>
    <?php else: ?>
      <div class="muted">დღეს გეგმური ცვლა არ გაქვთ (დასვენების დღე).</div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h3 class="m0 mb12">სტატუსი</h3>
    <?php
      // Optional: late/early hint for today based on plan + grace
      $lateHint = $earlyHint = false;
      if ($plan) {
        if ($firstIn) {
          $pi = strtotime($firstIn);
          $ps = strtotime($today.' '.$plan['planned_start']);
          $lateHint = ($pi > $ps + $graceSec);
        }
        if ($lastOut) {
          $po = strtotime($lastOut);
          $pe = strtotime($today.' '.$plan['planned_end']);
          $earlyHint = ($po < $pe - $graceSec);
        }
      }
      $statusMap = [
        'idle'     => ['idle','დაუდგენელი'],
        'working'  => ['working','მუშაობს'],
        'on_break' => ['on_break','შესვენებაზე'],
        'finished' => ['finished','დასრულებული'],
      ];
      $tuple = $statusMap[$state] ?? ['idle','დაუდგენელი'];
      $hintText = ($lateHint || $earlyHint)
        ? (' <span class="muted" title="შედარება გეგმასთან">'.($lateHint?'(late)':'').(($lateHint && $earlyHint)?' / ':'').($earlyHint?'(early)':'').'</span>')
        : '';
    ?>
    <div><b>მდგომარეობა:</b> <?= badge($tuple[0], $tuple[1]) ?><?= $hintText ?></div>
    <div><b>პირველი შემოსვლა:</b> <?=fmt_ts($firstIn)?></div>
    <div><b>ბოლო გასვლა:</b> <?=fmt_ts($lastOut)?></div>
  </div>
</div>

<div class="card" style="margin-top:12px">
  <h3 class="m0 mb12">Clock ქმედებები</h3>
  <form method="post" class="row">
    <input type="hidden" name="page" value="shifts">
    <input type="hidden" name="tab" value="my">

    <button name="action" value="clock_in"   <?= $state!=='idle'     ? 'disabled' : '' ?> title="ცვლის დაწყება (მხოლოდ ოფისის ქსელიდან)">ცვლის დაწყება</button>
    <button name="action" value="break_start"<?= $state!=='working'  ? 'disabled' : '' ?> title="შესვენებაზე გასვლა" style="margin-left:8px">შესვენებაზე გასვლა</button>
    <button name="action" value="break_end"  <?= $state!=='on_break' ? 'disabled' : '' ?> title="შესვენებიდან დაბრუნება" style="margin-left:8px">შესვენებიდან დაბრუნება</button>
    <button name="action" value="clock_out"  <?= $state!=='working'  ? 'disabled' : '' ?> title="ცვლის დასრულება" style="margin-left:8px">ცვლის დასრულება</button>
  </form>
  <div class="muted" style="margin-top:8px">შენიშვნა: ღილაკები იმუშავებს მხოლოდ ნებადართული public IP-იდან.</div>
</div>

<div class="card" style="margin-top:12px; padding:0; overflow:auto">
  <h3 class="m0 mb12" style="padding:12px">ბოლო 5 დღე</h3>
  <table class="table">
    <thead style="position:sticky; top:0; background:#fff; z-index:1">
      <tr>
        <th>თარიღი</th>
        <th>გეგმური</th>
        <th>ფაქტი</th>
        <th>შესვენებები</th>
        <th>სტატუსი</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($history as $row): 
        [$icon,$st] = day_status_color($row['planned_start'],$row['planned_end'],$row['first_in'],$row['last_out'], $graceSec);
        $planStr = ($row['planned_start']?fmt_hm($row['planned_start']):'—')."–".($row['planned_end']?fmt_hm($row['planned_end']):'—');
        $factStr = ($row['first_in']?fmt_ts($row['first_in']):'—')."–".($row['last_out']?fmt_ts($row['last_out']):'—');
        $hint = ($st==='violation'?'violation':($st==='absent'?'absent':'')) ?: '';
        $qs = http_build_query(['page'=>'requests_submit','violation_date'=>$row['work_date'],'hint'=>$hint]);

        $statusBadgeMap = [
          'ok'        => ['ok','სტაბილური'],
          'violation' => ['violation','დარღვევა'],
          'absent'    => ['absent','არ გამოცხადდა'],
          'off'       => ['off','დასვენება'],
        ];
        $sb = $statusBadgeMap[$st] ?? ['off','დასვენება'];
      ?>
        <tr>
          <td><?=htmlspecialchars($row['work_date'])?></td>
          <td><?=htmlspecialchars($planStr)?></td>
          <td><?=htmlspecialchars($factStr)?></td>
          <td><?= (int)$row['breaks_cnt'] ?></td>
          <td><?= badge($sb[0], $sb[1]) ?></td>
          <td>
            <?php if (in_array($st, ['violation','absent'], true)): ?>
              <a class="btn" href="?<?=$qs?>" title="ახსნა-განმარტების შევსება">📝 ახსნა-განმარტება</a>
            <?php else: ?>
              <span class="muted">—</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$history): ?>
        <tr><td colspan="6">ისტორია ჯერ არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
