<?php
// modules/my_requests.php
login_required();
if (!can('requests.view.mine') && !can('request.submit')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db(); $me = current_user();

$st = $pdo->prepare("
  SELECT r.id,
         COALESCE(rt.label, CONCAT('type#', r.type_id)) AS type_label,
         r.status, r.created_at
  FROM requests r
  LEFT JOIN request_types rt ON rt.id = r.type_id
  WHERE COALESCE(r.creator_user_id, r.requester_id) = ?
  ORDER BY r.id DESC
");
$st->execute([$me['id']]);
$rows = $st->fetchAll();
?>
<h2 style="margin:0 0 12px 0">ჩემი განცხადებები</h2>
<div class="panel" style="background:#fff; border:1px solid var(--hr-border,#e2e8f0); border-radius:12px; padding:12px">
  <table class="table" style="width:100%; border-collapse:collapse">
    <thead>
      <tr>
        <th style="text-align:left; border-bottom:1px solid #e2e8f0; padding:8px 10px">ID</th>
        <th style="text-align:left; border-bottom:1px solid #e2e8f0; padding:8px 10px">ტიპი</th>
        <th style="text-align:left; border-bottom:1px solid #e2e8f0; padding:8px 10px">სტატუსი</th>
        <th style="text-align:left; border-bottom:1px solid #e2e8f0; padding:8px 10px">თარიღი</th>
        <th style="text-align:left; border-bottom:1px solid #e2e8f0; padding:8px 10px"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td style="padding:8px 10px"><?= (int)$r['id'] ?></td>
          <td style="padding:8px 10px"><?= htmlspecialchars($r['type_label']) ?></td>
          <td style="padding:8px 10px"><?= htmlspecialchars($r['status']) ?></td>
          <td style="padding:8px 10px"><?= htmlspecialchars($r['created_at']) ?></td>
          <td style="padding:8px 10px"><a class="btn" href="?page=request_view&id=<?= (int)$r['id'] ?>">ნახვა</a></td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="5" style="padding:8px 10px; color:#64748b">ჩანაწერები არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
