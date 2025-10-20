<?php
// modules/request_view.php — დეტალური ნახვა (Preview/Review)
// Normal Approve/Reject მხოლოდ მიმდინარე ნაბიჯის დამამტკიცებლისთვის
// Moderator FORCE პანელი (force approve/reject/cancel)
// Creator actions: cancel (close) and resend (returned-ზე)
// HR არქივი: approved / rejected / cancelled შეტანა (თუ ცხრილი არსებობს)

login_required();

$pdo = db();
$me  = current_user();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { echo "<h3>არასწორი ID</h3>"; return; }

/* ---------------- helpers ---------------- */
function col_exists(PDO $pdo, string $table, string $col): bool {
  $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns
                       WHERE table_schema = DATABASE() AND table_name=? AND column_name=?");
  $st->execute([$table, $col]);
  return (bool)$st->fetchColumn();
}
function table_exists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables
                       WHERE table_schema = DATABASE() AND table_name=?");
  $st->execute([$table]);
  return (bool)$st->fetchColumn();
}
function perm_exists(PDO $pdo, string $code): bool {
  try {
    $st=$pdo->prepare("SELECT COUNT(*) FROM permissions WHERE code=?");
    $st->execute([$code]);
    return (int)$st->fetchColumn() > 0;
  } catch(Throwable $e){ return false; }
}
function get_max_step(PDO $pdo, int $type_id): int {
  $st = $pdo->prepare("SELECT COALESCE(MAX(step_order),0) FROM request_flows WHERE type_id=?");
  $st->execute([$type_id]);
  return (int)$st->fetchColumn();
}
function archive_request(PDO $pdo, array $req, string $finalStatus, int $byUserId): void {
  if (!table_exists($pdo,'hr_archives')) return;
  $snap = json_encode([
    'type_id'    => (int)$req['type_id'],
    'payload'    => json_decode((string)$req['payload_json'], true),
    'created_at' => $req['created_at'],
    'user_id'    => $byUserId,
  ], JSON_UNESCAPED_UNICODE);
  $ins = $pdo->prepare("INSERT INTO hr_archives (request_id, final_status, snapshot_json, archived_by)
                        VALUES (?,?,?,?)");
  $ins->execute([(int)$req['id'], $finalStatus, $snap, $byUserId]);
}

/* ---------------- load request ---------------- */
$colRequester = "COALESCE(r.creator_user_id, r.requester_id)";

$u_name   = col_exists($pdo,'users','full_name') ? 'u.full_name' : 'NULL';
$u_uname  = col_exists($pdo,'users','username')  ? 'u.username'  : 'NULL';
$u_email  = col_exists($pdo,'users','email')     ? 'u.email'     : 'NULL';

$sql = "
  SELECT
     r.id, r.type_id, r.status, r.current_step, r.payload_json, r.created_at, r.updated_at, r.creator_user_id,
     rt.code AS type_code, rt.label AS type_label,
     $u_name  AS requester_name,
     $u_uname AS requester_username,
     $u_email AS requester_email
  FROM requests r
  LEFT JOIN request_types rt ON rt.id = r.type_id
  LEFT JOIN users u ON u.id = {$colRequester}
  WHERE r.id = ?
";
$st = $pdo->prepare($sql);
$st->execute([$id]);
$req = $st->fetch();

if (!$req) { echo "<h3>ჩანაწერი ვერ მოიძებნა</h3>"; return; }

/* ---------------- flow context ---------------- */
$maxStep = get_max_step($pdo, (int)$req['type_id']);

$myRoleId = (int)($me['role_id'] ?? 0);
$eligSt = $pdo->prepare("SELECT COUNT(*) FROM request_flows WHERE type_id=? AND step_order=? AND approver_role_id=?");
$eligSt->execute([(int)$req['type_id'], (int)$req['current_step'], $myRoleId]);
$amEligibleApprover = ((int)$eligSt->fetchColumn() > 0);

// მხოლოდ კონრექტული ნაბიჯის დამამტკიცებელს ვაჩვენოთ ქმედებები
$canActNow = (strtolower((string)$req['status']) === 'pending') && $amEligibleApprover;

// creator permissions
$isCreator = ((int)$req['creator_user_id'] === (int)$me['id']);
$canCloseByCreator = $isCreator && in_array(strtolower((string)$req['status']), ['pending','returned'], true);
$canResendByCreator = $isCreator && strtolower((string)$req['status'])==='returned';

$errorMsg = null;

/* ---------------- creator actions ---------------- */
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['__action'])) {
  $act = $_POST['__action'];

  // დახურვა (cancel) მხოლოდ შემქმნელისთვის
  if ($act==='creator_cancel' && $canCloseByCreator) {
    $pdo->beginTransaction();
    try {
      $pdo->prepare("UPDATE requests SET status='cancelled', updated_at=NOW() WHERE id=?")
          ->execute([(int)$req['id']]);
      $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                     VALUES (?,?,?,?,?,NOW())")
          ->execute([(int)$req['id'], (int)$req['current_step'], (int)$me['id'], 'cancel', 'Cancelled by creator']);
      archive_request($pdo, $req, 'cancelled', (int)$me['id']);
      $pdo->commit();
      header("Location: ?page=request_view&id=".$req['id']); exit;
    } catch(Throwable $e){ $pdo->rollBack(); $errorMsg = "დახურვა ვერ შესრულდა: ".$e->getMessage(); }
  }

  // resend მხოლოდ returned-ზე
  if ($act==='creator_resend' && $canResendByCreator) {
    $pdo->beginTransaction();
    try {
      $pdo->prepare("UPDATE requests SET status='pending', current_step=1, updated_at=NOW() WHERE id=?")
          ->execute([(int)$req['id']]);
      $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                     VALUES (?,?,?,?,?,NOW())")
          ->execute([(int)$req['id'], 1, (int)$me['id'], 'submit', 'Resubmitted by creator']);
      $pdo->commit();
      header("Location: ?page=request_view&id=".$req['id']); exit;
    } catch(Throwable $e){ $pdo->rollBack(); $errorMsg = "ხელახლა გაგზავნა ვერ შესრულდა: ".$e->getMessage(); }
  }
}

/* ---------------- normal APPROVE / REJECT ---------------- */
if ($canActNow && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['__action'])) {
  $action = $_POST['__action'];
  if ($action === 'approve_norm' || $action === 'reject_norm') {
    $curStep = (int)$req['current_step'];
    $note = trim($_POST['note'] ?? '');

    if ($action === 'approve_norm') {
      $pdo->beginTransaction();
      try {
        $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                       VALUES (?,?,?,?,?,NOW())")
            ->execute([(int)$req['id'], $curStep, (int)$me['id'], 'approve', $note ?: null]);

        if ($curStep < $maxStep) {
          $pdo->prepare("UPDATE requests SET current_step = current_step+1, status='pending', updated_at=NOW() WHERE id=?")
              ->execute([(int)$req['id']]);
        } else {
          $pdo->prepare("UPDATE requests SET status='approved', updated_at=NOW() WHERE id=?")
              ->execute([(int)$req['id']]);
          // არქივი
          archive_request($pdo, $req, 'approved', (int)$me['id']);
        }
        $pdo->commit();
        header("Location: ?page=request_view&id=".$req['id']); exit;
      } catch(Throwable $e){ $pdo->rollBack(); $errorMsg = "ვერ დამტკიცდა: ".$e->getMessage(); }
    }

    if ($action === 'reject_norm') {
      if ($note === '') { $errorMsg = "უარყოფისას აუცილებელია მიზეზი."; }
      else {
        $pdo->beginTransaction();
        try {
          $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                         VALUES (?,?,?,?,?,NOW())")
              ->execute([(int)$req['id'], $curStep, (int)$me['id'], 'reject', $note]);

          if ($curStep > 1) {
            $pdo->prepare("UPDATE requests SET current_step = current_step-1, status='pending', updated_at=NOW() WHERE id=?")
                ->execute([(int)$req['id']]);
          } else {
            // პირველი ნაბიჯიდან უარყოფისას — დაბრუნებული (creator-ს უნდა დაეხმაროს)
            $pdo->prepare("UPDATE requests SET status='returned', updated_at=NOW() WHERE id=?")
                ->execute([(int)$req['id']]);
          }
          $pdo->commit();
          header("Location: ?page=request_view&id=".$req['id']); exit;
        } catch(Throwable $e){ $pdo->rollBack(); $errorMsg = "უარყოფა ვერ შესრულდა: ".$e->getMessage(); }
      }
    }
  }
}

/* ---------------- moderation (FORCE) ---------------- */
$canForce = perm_exists($pdo, 'approvals.force') ? can('approvals.force')
          : (can('approvals.view') || can('moderator.panel'));

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['__action']) && $canForce) {
  $act = $_POST['__action'];
  if (in_array($act, ['force_approve','force_reject','force_cancel'], true)) {
    $note = trim($_POST['note'] ?? '');
    $curStep = (int)$req['current_step'];
    $maxStep = get_max_step($pdo, (int)$req['type_id']);

    try {
      if ($act === 'force_approve') {
        $pdo->beginTransaction();

        if ($curStep < $maxStep) {
          $pdo->prepare("UPDATE requests SET status='pending', current_step=?, updated_at=NOW() WHERE id=?")
              ->execute([$curStep+1, (int)$req['id']]);
          $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                         VALUES (?,?,?,?,?,NOW())")
              ->execute([(int)$req['id'], $curStep, (int)$me['id'], 'approve', $note !== '' ? "[FORCE] ".$note : "[FORCE] approve"]);
        } else {
          $pdo->prepare("UPDATE requests SET status='approved', current_step=?, updated_at=NOW() WHERE id=?")
              ->execute([ max(1,$maxStep), (int)$req['id'] ]);
          $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                         VALUES (?,?,?,?,?,NOW())")
              ->execute([(int)$req['id'], max(1,$maxStep), (int)$me['id'], 'approve', $note !== '' ? "[FORCE] ".$note : "[FORCE] approve"]);
          // არქივი
          archive_request($pdo, $req, 'approved', (int)$me['id']);
        }

        $pdo->commit();
        header("Location: ?page=request_view&id=".$req['id']."&ok=1"); exit;

      } elseif ($act === 'force_reject') {
        $pdo->beginTransaction();
        $prev = max(1, $curStep - 1);
        $pdo->prepare("UPDATE requests SET status='rejected', current_step=?, updated_at=NOW() WHERE id=?")
            ->execute([$prev, (int)$req['id']]);
        $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                       VALUES (?,?,?,?,?,NOW())")
            ->execute([(int)$req['id'], $curStep, (int)$me['id'], 'reject', $note !== '' ? "[FORCE] ".$note : "[FORCE] reject"]);
        // არქივი
        archive_request($pdo, $req, 'rejected', (int)$me['id']);
        $pdo->commit();
        header("Location: ?page=request_view&id=".$req['id']."&ok=1"); exit;

      } elseif ($act === 'force_cancel') {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE requests SET status='cancelled', updated_at=NOW() WHERE id=?")
            ->execute([(int)$req['id']]);
        $pdo->prepare("INSERT INTO request_actions (request_id, step_order, actor_user_id, action, note, created_at)
                       VALUES (?,?,?,?,?,NOW())")
            ->execute([(int)$req['id'], max(1,$curStep), (int)$me['id'], 'cancel', $note !== '' ? "[FORCE] ".$note : "[FORCE] cancel"]);
        // არქივი
        archive_request($pdo, $req, 'cancelled', (int)$me['id']);
        $pdo->commit();
        header("Location: ?page=request_view&id=".$req['id']."&ok=1"); exit;
      }
    } catch (Throwable $e) {
      $errorMsg = "[FORCE] შეცდომა: ".$e->getMessage();
    }

    // refresh $req
    $st = $pdo->prepare($sql);
    $st->execute([$id]);
    $req = $st->fetch();
  }
}

/* ---------------- flow steps ---------------- */
$steps = $pdo->prepare("
  SELECT rf.step_order, rf.approver_role_id, rf.step_label, ro.name AS role_name
  FROM request_flows rf
  LEFT JOIN roles ro ON ro.id = rf.approver_role_id
  WHERE rf.type_id = ?
  ORDER BY rf.step_order ASC
");
$steps->execute([$req['type_id']]);
$flow = $steps->fetchAll();

/* ---------------- timeline ---------------- */
$actor_name  = col_exists($pdo,'users','full_name') ? 'uu.full_name' : 'NULL';
$actor_uname = col_exists($pdo,'users','username')  ? 'uu.username'  : 'NULL';

$acts = $pdo->prepare("
  SELECT a.step_order, a.actor_user_id, a.action, a.note, a.created_at,
         $actor_name  AS actor_name,
         $actor_uname AS actor_username
  FROM request_actions a
  LEFT JOIN users uu ON uu.id = a.actor_user_id
  WHERE a.request_id = ?
  ORDER BY a.id ASC
");
$acts->execute([$id]);
$timeline = $acts->fetchAll();

/* ---------------- attachments ---------------- */
$attachments = [];
if (table_exists($pdo, 'request_attachments')) {
  $sa = $pdo->prepare("SELECT id, original_name, mime, size FROM request_attachments WHERE request_id=? ORDER BY id");
  $sa->execute([$id]);
  $attachments = $sa->fetchAll();
}

/* ---------------- payload pretty print ---------------- */
function pretty_field_list(?string $json): array {
  if (!$json) return [];
  $p = json_decode($json, true);
  if (!is_array($p)) return [['label'=>'Raw', 'value'=>$json]];
  $out = [];
  if (isset($p['comment']))    $out[] = ['label'=>'კომენტარი', 'value'=>$p['comment']];
  if (isset($p['start_date'])) $out[] = ['label'=>'დასაწყისი (თარიღი)', 'value'=>$p['start_date']];
  if (isset($p['end_date']))   $out[] = ['label'=>'დასრულება (თარიღი)', 'value'=>$p['end_date']];
  if (isset($p['time_from']))  $out[] = ['label'=>'დასაწყისი დრო', 'value'=>$p['time_from']];
  if (isset($p['time_to']))    $out[] = ['label'=>'დასრულება დრო', 'value'=>$p['time_to']];
  foreach ($p as $k=>$v) {
    if (in_array($k,['comment','start_date','end_date','time_from','time_to'],true)) continue;
    $out[] = ['label'=>$k, 'value'=>is_scalar($v)?(string)$v:json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
  }
  return $out;
}
$fields = pretty_field_list($req['payload_json']);

/* ---------------- UI palette ---------------- */
$statusColor = [
  'pending'  => '#0EA5E9',
  'approved' => '#10B981',
  'rejected' => '#EF4444',
  'cancelled'=> '#6B7280',
  'returned' => '#F59E0B',
  'draft'    => '#A78BFA',
];
$badgeClr = $statusColor[strtolower($req['status'])] ?? '#64748B';

$canPrint = can('request.export');
?>
<style>
  .view-wrap { display:grid; gap:14px }
  .view-head{ display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap }
  .muted{ color:#64748B }
  .badge-s{ display:inline-block; padding:3px 8px; border-radius:999px; color:#fff; font-size:12px }
  .grid-2{ display:grid; grid-template-columns:1fr 1fr; gap:12px }
  .panel{ background:#fff; border:1px solid var(--border); border-radius:12px; padding:12px }
  .kv{ display:grid; grid-template-columns: 180px 1fr; gap:8px; align-items:start; }
  .dot{ width:8px; height:8px; background:#0f172a; border-radius:999px; display:inline-block; margin-right:8px }
  .list{ list-style:none; padding:0; margin:0 }
  .list li{ padding:8px 0; border-bottom:1px solid var(--border) }
  .list li:last-child{ border-bottom:0 }
  .bar{ display:flex; gap:8px; align-items:center; flex-wrap:wrap }
  .btn-link{ color:#0ea5e9; text-decoration:none }
  .btn-link:hover{ text-decoration:underline }
  .hr{ border:none; border-top:1px solid var(--border); margin:8px 0 }
  .att-grid{ display:grid; grid-template-columns: repeat(auto-fill,minmax(220px,1fr)); gap:10px }
  .att-card{ border:1px solid var(--border); border-radius:10px; padding:8px; background:#fafafa }
  .att-card img{ width:100%; height:160px; object-fit:cover; border-radius:8px; border:1px solid #e5e7eb }
  .modbox{ display:flex; flex-wrap:wrap; gap:8px; align-items:center }
  .modbox textarea{ width:280px; max-width:100%; height:42px }
  @media (max-width: 920px){
    .grid-2{ grid-template-columns:1fr; }
    .kv{ grid-template-columns: 1fr; }
    .modbox textarea{ width:100%; }
  }
</style>

<div class="view-wrap">
  <div class="view-head">
    <h2 class="m0">
      განცხადება #<?=htmlspecialchars($req['id'])?> — <?=htmlspecialchars($req['type_label'] ?: $req['type_code'] ?: 'უცნობი ტიპი')?>
    </h2>
    <div class="bar">
      <span class="badge-s" style="background: <?=$badgeClr?>"><?=htmlspecialchars(strtolower($req['status']))?></span>
      <?php if ($canPrint): ?>
        <a class="btn" href="?page=request_print&id=<?=$req['id']?>" target="_blank">ბეჭდვა / PDF</a>
      <?php endif; ?>
      <a class="btn-link" href="?page=requests&tab=queue">← დაბრუნება (პროცესში)</a>
    </div>
  </div>

  <div class="muted">
    შექმნა: <?=htmlspecialchars($req['created_at'])?>
    • ავტორი: <?=htmlspecialchars($req['requester_name'] ?: $req['requester_username'] ?: 'უცნობი')?> (<?=htmlspecialchars($req['requester_email'] ?: '—')?>)
  </div>

  <?php if (!empty($errorMsg)): ?>
    <div class="alert" style="background:#fff7ed;border-color:#fed7aa;color:#9a3412;margin-top:8px">
      <?=htmlspecialchars($errorMsg)?>
    </div>
  <?php endif; ?>

  <?php if ($canActNow): ?>
    <div class="panel" style="display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap">
      <form method="post">
        <input type="hidden" name="__action" value="approve_norm">
        <button class="btn" style="background:#10b981;border-color:#10b981">დადასტურება</button>
      </form>

      <form method="post" style="display:flex;gap:8px;align-items:center">
        <input type="hidden" name="__action" value="reject_norm">
        <input name="note" placeholder="უარყოფის მიზეზი" style="min-width:260px">
        <button class="btn" style="background:#ef4444;border-color:#ef4444">უარყოფა</button>
      </form>

      <div class="muted">ნაბიჯი: <?= (int)$req['current_step'] ?> / <?= (int)$maxStep ?></div>
    </div>
  <?php endif; ?>

  <?php if ($canForce): ?>
  <div class="panel" id="moderation">
    <h3 class="m0 mb8">Moderation (FORCE)</h3>
    <form method="post" class="modbox">
      <input type="hidden" name="__action" id="__action" value="">
      <label class="muted">შენიშვნა</label>
      <textarea name="note" placeholder="მიზეზი (აუცილებელია reject/cancel-ისთვის)"></textarea>
      <button type="submit" class="btn" onclick="document.getElementById('__action').value='force_approve'">Force დამტკიცება</button>
      <button type="submit" class="btn danger" onclick="document.getElementById('__action').value='force_reject'">Force უარყოფა</button>
      <button type="submit" class="btn light" onclick="document.getElementById('__action').value='force_cancel'">Force დახურვა</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if ($canCloseByCreator || $canResendByCreator): ?>
    <div class="panel" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <?php if ($canCloseByCreator): ?>
        <form method="post" onsubmit="return confirm('დარწმუნებული ხარ რომ დახურავ განაცხადს? ჩარევა აღარ იქნება შესაძლებელი.');">
          <input type="hidden" name="__action" value="creator_cancel">
          <button class="btn light">დახურვა (შემქმნელი)</button>
        </form>
      <?php endif; ?>
      <?php if ($canResendByCreator): ?>
        <form method="post" onsubmit="return confirm('გავაგზავნო ხელახლა პირველ ნაბიჯზე?');">
          <input type="hidden" name="__action" value="creator_resend">
          <button class="btn">ხელახლა გაგზავნა</button>
        </form>
      <?php endif; ?>
      <div class="muted">Creator actions</div>
    </div>
  <?php endif; ?>

  <div class="grid-2">
    <div class="panel">
      <h3 class="m0 mb8">დეტალები</h3>
      <?php $fields = $fields ?? []; if (!$fields): ?>
        <div class="muted">შევსებული ველები არ არის.</div>
      <?php else: ?>
        <div class="kv">
          <?php foreach ($fields as $row): ?>
            <div class="muted"><?=htmlspecialchars($row['label'])?>:</div>
            <div><?=nl2br(htmlspecialchars($row['value']))?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel">
      <h3 class="m0 mb8">ფლოუ (ნაბიჯები)</h3>
      <?php if (!$flow): ?>
        <div class="muted">ფლოუ არ არის კონფიგურირებული.</div>
      <?php else: ?>
        <ol class="list" style="list-style:decimal inside">
          <?php foreach ($flow as $s): ?>
            <?php
              $state = 'upcoming';
              if ((int)$req['current_step'] > (int)$s['step_order']) $state = 'done';
              if ((int)$req['current_step'] === (int)$s['step_order'] && strtolower((string)$req['status'])==='pending') $state = 'current';
              $pill = ['done'=>'#10b981','current'=>'#0ea5e9','upcoming'=>'#cbd5e1'][$state];
            ?>
            <li>
              <span class="badge-s" style="background: <?=$pill?>;margin-right:6px"><?=$s['step_order']?></span>
              <?=htmlspecialchars($s['role_name'] ?: ('Role#'.$s['approver_role_id']))?>
              <?php if (!empty($s['step_label'])): ?>
                <span class="muted">— <?=htmlspecialchars($s['step_label'])?></span>
              <?php endif; ?>
              <?php if ($state==='current'): ?>
                <span class="badge-s" style="background:#0ea5e9; margin-left:6px">current</span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($attachments)): ?>
    <div class="panel">
      <h3 class="m0 mb8">მიმაგრებული ფაილები</h3>
      <div class="att-grid">
        <?php foreach ($attachments as $a): ?>
          <?php
            $isImg = strpos((string)$a['mime'], 'image/') === 0;
            $viewUrl = 'download.php?id='.$a['id'].'&inline=1';
            $dlUrl   = 'download.php?id='.$a['id'];
          ?>
          <div class="att-card">
            <div class="muted" style="margin-bottom:6px"><?=htmlspecialchars($a['original_name'])?></div>
            <?php if ($isImg): ?>
              <a href="<?=$viewUrl?>" target="_blank"><img src="<?=$viewUrl?>" alt=""></a>
            <?php else: ?>
              <div class="muted" style="margin:8px 0">ფაილის ტიპი: <?=htmlspecialchars($a['mime'] ?: 'unknown')?></div>
            <?php endif; ?>
            <div style="margin-top:8px"><a class="btn" href="<?=$dlUrl?>" target="_blank">ჩამოტვირთვა</a></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="panel">
    <h3 class="m0 mb8">Timeline</h3>
    <?php if (!$timeline): ?>
      <div class="muted">ამ განაცხადზე აქტივობები არ ფიქსირდება.</div>
    <?php else: ?>
      <ul class="list">
        <?php foreach ($timeline as $a): ?>
          <li>
            <span class="dot"></span>
            <b><?=htmlspecialchars($a['action'])?></b>
            <span class="muted">• <?=htmlspecialchars($a['created_at'])?></span>
            <?php if ($a['actor_name'] || $a['actor_username']): ?>
              <span class="muted"> • <?=htmlspecialchars($a['actor_name'] ?: $a['actor_username'])?></span>
            <?php endif; ?>
            <?php if (!empty($a['note'])): ?>
              <div class="muted" style="margin-top:4px">შენიშვნა: <?=nl2br(htmlspecialchars($a['note']))?></div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="panel muted">
    თუ განცხადებაში სხვა დეტალები არ ჩანს, გადაამოწმე ტიპის კონსტრუქტორი (ველები/ფლოუ) და payload_json.
  </div>
</div>
