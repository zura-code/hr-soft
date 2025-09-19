<?php
login_required();
$pdo = db();

$canSubmit = can('requests.submit');
$me = current_user();

/* Create request */
if ($canSubmit && is_post() && ($_POST['__action'] ?? '')==='create_request') {
  $type = trim($_POST['type'] ?? '');
  $date_from = trim($_POST['date_from'] ?? '');
  $date_to   = trim($_POST['date_to'] ?? '');
  $note      = trim($_POST['note'] ?? '');

  if ($type!=='') {
    $payload = json_encode(['date_from'=>$date_from,'date_to'=>$date_to,'note'=>$note], JSON_UNESCAPED_UNICODE);
    $ins = $pdo->prepare("INSERT INTO requests (requester_id,type,payload,status) VALUES (?,?,?,'pending')");
    $ins->execute([$me['id'],$type,$payload]);
    $reqId = (int)$pdo->lastInsertId();

    // Build steps from type_flow_steps
    $st = $pdo->prepare("SELECT tfs.step_order,tfs.approver_role,tfs.require_comment
                         FROM types t
                         JOIN type_flow_steps tfs ON tfs.type_id=t.id
                         WHERE t.code=? ORDER BY tfs.step_order");
    $st->execute([$type]);
    $steps = $st->fetchAll();

    if ($steps) {
      $insS = $pdo->prepare("INSERT INTO request_steps (request_id,step_order,approver_role,decision) VALUES (?,?,?,'pending')");
      foreach ($steps as $s) {
        $insS->execute([$reqId,(int)$s['step_order'],$s['approver_role']]);
      }
    }
    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>განაცხადი შექმნილია.</div>";
  }
}

$types = $pdo->query("SELECT code,name FROM types WHERE active=1 ORDER BY name")->fetchAll();

?>
<h2>ჩემი განაცხადები</h2>

<?php if ($canSubmit): ?>
<div class="card" style="margin-bottom:12px">
  <h3 style="margin-top:0">ახალი განაცხადი</h3>
  <form method="post" style="display:grid; grid-template-columns:1fr 1fr; gap:10px">
    <input type="hidden" name="__action" value="create_request">
    <div style="grid-column:1/-1">
      <label>ტიპი</label>
      <select name="type" required>
        <option value="">— აირჩიე —</option>
        <?php foreach ($types as $t): ?>
          <option value="<?=$t['code']?>"><?=htmlspecialchars($t['name'])?> (<?=htmlspecialchars($t['code'])?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label>თარიღი — დან</label>
      <input name="date_from" type="date">
    </div>
    <div>
      <label>თარიღი — მდე</label>
      <input name="date_to" type="date">
    </div>
    <div style="grid-column:1/-1">
      <label>შენიშვნა</label>
      <input name="note" placeholder="საჭიროების შემთხვევაში მოკლე აღწერა">
    </div>
    <div style="grid-column:1/-1">
      <button type="submit">გაგზავნა</button>
    </div>
  </form>
</div>
<?php endif; ?>

<?php
$mine = $pdo->prepare("SELECT id,type,status,created_at FROM requests WHERE requester_id=? ORDER BY id DESC");
$mine->execute([$me['id']]);
$rows = $mine->fetchAll();
?>
<div class="card" style="padding:0">
  <table style="width:100%; border-collapse:collapse">
    <thead>
      <tr style="background:#fafafa">
        <th style="text-align:left; padding:10px; border-bottom:1px solid var(--border)">ID</th>
        <th style="text-align:left; padding:10px; border-bottom:1px solid var(--border)">ტიპი</th>
        <th style="text-align:left; padding:10px; border-bottom:1px solid var(--border)">სტატუსი</th>
        <th style="text-align:left; padding:10px; border-bottom:1px solid var(--border)">დრო</th>
        <th style="text-align:left; padding:10px; border-bottom:1px solid var(--border)"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td style="padding:10px; border-bottom:1px solid var(--border)"><?= (int)$r['id'] ?></td>
          <td style="padding:10px; border-bottom:1px solid var(--border)"><?= htmlspecialchars($r['type']) ?></td>
          <td style="padding:10px; border-bottom:1px solid var(--border)"><?= htmlspecialchars($r['status']) ?></td>
          <td style="padding:10px; border-bottom:1px solid var(--border)"><?= htmlspecialchars($r['created_at']) ?></td>
          <td style="padding:10px; border-bottom:1px solid var(--border)"><a href="?page=approvals&rid=<?=$r['id']?>">ნახვა</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
