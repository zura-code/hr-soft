<?php
login_required();
if (!can('approvals.view')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();
$me = current_user();
$myRole = $me['role_name'] ?? '';

/** ქმედების უფლება კონკრეტულ ნაბიჯებზე (მკაცრი მოდელი: სახელით უნდა ემთხვეოდეს) */
$canMgr = can('approvals.review.manager')  && strcasecmp($myRole,'Manager')===0;
$canDir = can('approvals.review.director') && strcasecmp($myRole,'Director')===0;
$canHR  = can('approvals.review.hr')       && strcasecmp($myRole,'HR')===0;
$canAct = $canMgr || $canDir || $canHR;

/** ✅ Admin/Moderator override უფლება (force approve/reject) */
$canOverride = is_admin() || can('approvals.override');

/* -------------------- Approve/Reject POST -------------------- */
if ($canAct && is_post() && isset($_POST['request_id'], $_POST['decision']) && ($_POST['__action'] ?? '')==='review') {
  $rid = (int)$_POST['request_id'];
  $decision = $_POST['decision']==='approved' ? 'approved' : 'rejected';
  $comment = trim($_POST['comment'] ?? '');

  // რომელ ნაბიჯზე მაქვს უფლება (ჩემი როლის სახელით)
  $roleForMe = $canMgr ? 'Manager' : ($canDir ? 'Director' : ($canHR ? 'HR' : null));

  $st = $pdo->prepare("SELECT rs.id, rs.step_order
                        FROM request_steps rs
                        WHERE rs.request_id=? AND rs.decision='pending' AND rs.approver_role=?
                        ORDER BY rs.step_order LIMIT 1");
  $st->execute([$rid, $roleForMe]);
  $cur = $st->fetch();

  if ($cur) {
    $pdo->beginTransaction();
    try {
      // update current step
      $upd = $pdo->prepare("UPDATE request_steps
                            SET decision=?, decided_by=?, decided_at=NOW(), comment=?
                            WHERE id=?");
      $upd->execute([$decision, $me['id'], $comment, $cur['id']]);

      if ($decision==='rejected') {
        $pdo->prepare("UPDATE requests SET status='rejected', updated_at=NOW() WHERE id=?")->execute([$rid]);
      } else {
        // check if any pending steps remain
        $has = $pdo->prepare("SELECT COUNT(*) FROM request_steps WHERE request_id=? AND decision='pending'");
        $has->execute([$rid]);
        $left = (int)$has->fetchColumn();
        if ($left===0) {
          $pdo->prepare("UPDATE requests SET status='approved', updated_at=NOW() WHERE id=?")->execute([$rid]);
        } else {
          $pdo->prepare("UPDATE requests SET status='pending', updated_at=NOW() WHERE id=?")->execute([$rid]);
        }
      }

      $pdo->commit();
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ქმედება შენახულია.</div>";
    } catch (Throwable $e) {
      $pdo->rollBack();
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

/* -------------------- ✅ OVERRIDE (Force close) -------------------- */
if ($canOverride && is_post() && ($_POST['__action'] ?? '') === 'override' && isset($_POST['request_id'], $_POST['force_decision'])) {
  $rid = (int)$_POST['request_id'];
  $decision = $_POST['force_decision'] === 'approved' ? 'approved' : 'rejected';
  $comment  = trim($_POST['comment'] ?? '');
  $by = $me['id'];

  $pdo->beginTransaction();
  try {
    // მონიშნე ყველა pending ნაბიჯი ძველი კომენტარის შენარჩუნებით (დაამატე "OVERRIDE: ...")
    $ovc = $comment !== '' ? "OVERRIDE: $comment" : "OVERRIDE";
    $updSteps = $pdo->prepare("
      UPDATE request_steps
      SET decision=?, decided_by=?, decided_at=NOW(),
          comment = TRIM(CONCAT(IFNULL(comment,''), CASE WHEN IFNULL(comment,'')<>'' THEN ' | ' ELSE '' END, ?))
      WHERE request_id=? AND decision='pending'
    ");
    $updSteps->execute([$decision, $by, $ovc, $rid]);

    // სტატუსი განაცხადზე
    $pdo->prepare("UPDATE requests SET status=?, updated_at=NOW() WHERE id=?")->execute([$decision, $rid]);

    $pdo->commit();
    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>OVERRIDE შესრულებულია: {$decision}.</div>";
  } catch (Throwable $e) {
    $pdo->rollBack();
    echo "<div class='alert'>OVERRIDE შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
  }
}

/* -------------------- Data for views -------------------- */
$openRid = isset($_GET['rid']) ? (int)$_GET['rid'] : 0;

/* ჩემი რიგი (pending ნაბიჯი ჩემს როლზე) */
$q = $pdo->prepare("
  SELECT r.id, r.type, r.status, r.created_at, u.full_name AS requester
  FROM requests r
  JOIN users u ON u.id = r.requester_id
  WHERE EXISTS (
    SELECT 1 FROM request_steps s
    WHERE s.request_id = r.id
      AND s.decision='pending'
      AND s.approver_role = ?
  )
  ORDER BY r.id DESC
");
$q->execute([$myRole]);
$queue = $q->fetchAll();

/* დეტალი */
$detail = null; $steps = []; $payload = [];
if ($openRid) {
  $rq = $pdo->prepare("SELECT r.*, u.full_name AS requester_name FROM requests r JOIN users u ON u.id=r.requester_id WHERE r.id=?");
  $rq->execute([$openRid]);
  $detail = $rq->fetch();

  if ($detail) {
    $st = $pdo->prepare("SELECT * FROM request_steps WHERE request_id=? ORDER BY step_order");
    $st->execute([$openRid]);
    $steps = $st->fetchAll();

    $payload = json_decode($detail['payload'] ?? '[]', true) ?: [];
  }
}
?>
<h2>დამტკიცებები</h2>

<div class="card" style="margin-bottom:12px">
  <b>ჩემი როლი:</b> <?=htmlspecialchars($myRole)?> |
  <b>ქმედების უფლება:</b> <?= $canAct ? '✓ შეგიძლია დაამტკიცო/უარყო' : '– მხოლოდ ნახვა' ?> |
  <b>Override:</b> <?= $canOverride ? '✓' : '–' ?>
</div>

<div class="card" style="padding:0; margin-bottom:12px">
  <table class="table">
    <thead>
      <tr>
        <th>ID</th><th>ტიპი</th><th>განმცხადებელი</th><th>სტატუსი</th><th>დრო</th><th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td><?=$r['id']?></td>
          <td><?=htmlspecialchars($r['type'])?></td>
          <td><?=htmlspecialchars($r['requester'])?></td>
          <td><?=htmlspecialchars($r['status'])?></td>
          <td><?=htmlspecialchars($r['created_at'])?></td>
          <td><a href="?page=approvals&rid=<?=$r['id']?>">გახსნა</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue): ?>
        <tr><td colspan="6" style="padding:10px; color:#64748b">ახლა არაფერი გაქვს დასამტკიცებელი.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($detail): ?>
  <div class="card">
    <h3 class="m0 mb8">განაცხადი #<?=$detail['id']?> — <?=htmlspecialchars($detail['type'])?></h3>
    <p><b>განმცხადებელი:</b> <?=htmlspecialchars($detail['requester_name'])?></p>
    <p><b>შექმნის დრო:</b> <?=htmlspecialchars($detail['created_at'])?></p>
    <p><b>Payload:</b>
      <?php foreach ($payload as $k=>$v): ?>
        <span class="badge"><?=htmlspecialchars($k)?>: <?=htmlspecialchars((string)$v)?></span>
      <?php endforeach; ?>
    </p>

    <h4>ნაბიჯები</h4>
    <ol>
      <?php foreach ($steps as $s): ?>
        <li>
          <b><?=$s['step_order']?>. <?=htmlspecialchars($s['approver_role'])?></b> —
          <?=htmlspecialchars($s['decision'])?>
          <?php if ($s['decided_at']): ?> • <?=$s['decided_at']?> <?php endif; ?>
          <?php if ($s['decided_by']): ?> • by #<?=$s['decided_by']?> <?php endif; ?>
          <?php if ($s['comment']): ?> • “<?=htmlspecialchars($s['comment'])?>” <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>

    <?php
      // Pending step for me?
      $mine = null;
      foreach ($steps as $s) {
        if ($s['decision']==='pending' && strcasecmp($s['approver_role'],$myRole)===0) { $mine=$s; break; }
      }
    ?>

    <?php if ($canAct && $mine): ?>
      <form method="post" style="margin-top:12px">
        <input type="hidden" name="__action" value="review">
        <input type="hidden" name="request_id" value="<?=$detail['id']?>">
        <label>კომენტარი (არასავალდებულო)</label>
        <input name="comment" placeholder="სურვილისამებრ">
        <div style="display:flex; gap:8px; margin-top:8px">
          <button name="decision" value="approved">დამტკიცება</button>
          <button name="decision" value="rejected" class="danger">უარყოფა</button>
        </div>
      </form>
    <?php else: ?>
      <p><i>ამ განაცხადზე ახლა ქმედება არ გეკუთვნის.</i></p>
    <?php endif; ?>

    <?php if ($canOverride && !in_array($detail['status'], ['approved','rejected'], true)): ?>
      <hr style="border:none;border-top:1px solid #e2e8f0; margin:16px 0">
      <h4>Admin/Moderator Override</h4>
      <form method="post" class="row" onsubmit="return confirm('დარწმუნებული ხარ? ეს ცვლილება საბოლოოა.');">
        <input type="hidden" name="__action" value="override">
        <input type="hidden" name="request_id" value="<?=$detail['id']?>">
        <div class="col">
          <label>კომენტარი (არასავალდებულო)</label>
          <input name="comment" placeholder="მოკლე მიზეზი (ისტორიაში ჩაიწერება)">
        </div>
        <div style="align-self:end">
          <button name="force_decision" value="approved">Force Approve</button>
        </div>
        <div style="align-self:end">
          <button class="danger" name="force_decision" value="rejected">Force Reject</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if (can('requests.export.pdf') && strcasecmp($detail['status'],'approved')===0): ?>
      <p style="margin-top:12px"><a href="?page=export&rid=<?=$detail['id']?>">ბეჭდვა / ექსპორტი</a></p>
    <?php endif; ?>
  </div>
<?php endif; ?>
