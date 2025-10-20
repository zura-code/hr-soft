<?php
login_required();
$pdo = db();
$me  = current_user();

if (($_GET['tab'] ?? '') === 'new') {
  header('Location: ?page=requests_submit');
  exit;
}

/** Permissions */
$canApprove = can('request.approve') || can('approvals.view') || can('approvals.review.manager') || can('approvals.review.director') || can('approvals.review.hr');
$canSubmit  = can('request.submit') || can('requests.submit');
$canExport  = can('request.export') || can('requests.export.pdf');

/** Tabs */
$tabs = [
  'new'       => 'ახალი განაცხადი',
  'all'       => 'სრული სია',
  'queue'     => 'დასადასტურებელი',
  'approved'  => 'დამტკიცებულები',
  'sent'      => 'გაგზავნილები',
  'drafts'    => 'დროებითი (drafts)',
  'returned'  => 'უკან დაბრუნებული',
];

$tab = $_GET['tab'] ?? '';
if ($tab && !isset($tabs[$tab])) $tab = '';

/** Filters */
$q_id        = trim($_GET['q_id']        ?? '');
$q_from      = trim($_GET['q_from']      ?? '');
$q_to        = trim($_GET['q_to']        ?? '');
$q_type      = trim($_GET['q_type']      ?? '');
$q_status    = trim($_GET['q_status']    ?? '');
$q_requester = trim($_GET['q_requester'] ?? '');
$filtersOpen = isset($_GET['filters']) && $_GET['filters'] == '1';

/** Pagination */
$perPage = 30;
$page    = max(1, (int)($_GET['p'] ?? 1));
$offset  = ($page-1)*$perPage;

/** Role id for queue logic */
$myRoleId = (int)($me['role_id'] ?? 0);

/** Helpers */
function status_badge(string $s): string {
  $map = [
    'pending'  => '#0ea5e9',
    'approved' => '#10b981',
    'rejected' => '#ef4444',
    'cancelled'=> '#6b7280',
    'draft'    => '#a78bfa',
    'returned' => '#f59e0b',
  ];
  $c = $map[$s] ?? '#64748b';
  return "<span class='badge' style='background:#eef2ff;color:$c'>".htmlspecialchars($s)."</span>";
}
function q($k,$v){ $qs=$_GET; $qs[$k]=$v; return '?'.http_build_query($qs); }

$rows = [];
$total = 0;
$totalPages = 1;

if ($tab !== '') {
  // Base SELECT — არ ვიყენებთ პირდაპირ JOIN-ებს flows/actions-ზე, ताकि დუბლიკაცია არ მივიღოთ
  $select = "
    SELECT DISTINCT
      r.id, r.status, r.current_step, r.created_at, r.updated_at,
      t.code AS type_code, t.label AS type_label,
      u.full_name AS requester_name, u.email AS requester_email
    FROM requests r
    JOIN request_types t ON t.id = r.type_id
    JOIN users u ON u.id = r.creator_user_id
  ";

  $where = [];
  $args  = [];

  // Tab conditions with EXISTS
  if ($tab === 'queue') {
    // pending & current step approver == my role
    $where[] = "r.status = 'pending'
                AND EXISTS (
                  SELECT 1 FROM request_flows rf
                  WHERE rf.type_id = r.type_id
                    AND rf.step_order = r.current_step
                    AND rf.approver_role_id = ?
                )";
    $args[] = $myRoleId;

  } elseif ($tab === 'approved') {
    $where[] = "EXISTS (
                  SELECT 1 FROM request_actions ra
                  WHERE ra.request_id = r.id
                    AND ra.actor_user_id = ?
                    AND ra.action = 'approve'
                )";
    $args[]  = (int)$me['id'];

  } elseif ($tab === 'sent') {
    $where[] = "r.creator_user_id = ?";
    $args[]  = (int)$me['id'];

  } elseif ($tab === 'drafts') {
    $where[] = "r.creator_user_id = ? AND r.status = 'draft'";
    $args[]  = (int)$me['id'];

  } elseif ($tab === 'returned') {
    $where[] = "r.creator_user_id = ? AND r.status = 'rejected'";
    $args[]  = (int)$me['id'];

  } else { // 'all' — ჩემი შექმნილი, ან სადაც ჩემი როლი რომელიმე საფეხურზეა, ან მე მაქვს ქმედება
    $where[] = "(
      r.creator_user_id = ?
      OR EXISTS (
        SELECT 1 FROM request_flows rf
        WHERE rf.type_id = r.type_id
          AND rf.approver_role_id = ?
      )
      OR EXISTS (
        SELECT 1 FROM request_actions ra
        WHERE ra.request_id = r.id
          AND ra.actor_user_id = ?
      )
    )";
    $args[] = (int)$me['id'];
    $args[] = $myRoleId;
    $args[] = (int)$me['id'];
  }

  // Filters
  if ($q_id !== '') {
    if (ctype_digit($q_id)) { $where[] = "r.id = ?"; $args[] = (int)$q_id; }
    else { $where[] = "r.id = ?"; $args[] = (int)preg_replace('/\D+/', '', $q_id); }
  }
  if ($q_from !== '') { $where[] = "r.created_at >= ?"; $args[] = $q_from." 00:00:00"; }
  if ($q_to   !== '') { $where[] = "r.created_at <= ?"; $args[] = $q_to." 23:59:59"; }
  if ($q_type !== '') {
    $where[] = "(t.code = ? OR t.label LIKE ?)";
    $args[]  = $q_type;
    $args[]  = "%$q_type%";
  }
  if ($q_status !== '') { $where[] = "r.status = ?"; $args[] = $q_status; }
  if ($q_requester !== '') {
    $where[] = "(u.full_name LIKE ? OR u.email LIKE ?)";
    $args[]  = "%$q_requester%";
    $args[]  = "%$q_requester%";
  }

  $whereSql = $where ? (" WHERE ".implode(" AND ", $where)) : "";

  // Count იგივე WHERE/EXISTS ლოგიკით
  $countSql = "SELECT COUNT(*) FROM (
                 $select $whereSql
               ) as _x";
  $stC = $pdo->prepare($countSql);
  $stC->execute($args);
  $total = (int)$stC->fetchColumn();

  // Page (უახლესები ზემოთ)
  $sql = $select . $whereSql . " ORDER BY r.created_at DESC, r.id DESC LIMIT $perPage OFFSET $offset";
  $st = $pdo->prepare($sql);
  $st->execute($args);
  $rows = $st->fetchAll();

  $totalPages = max(1, (int)ceil($total / $perPage));
}

?>
<h2 style="margin-top:0">განაცხადებები</h2>

<!-- Tabs -->
<div class="row" style="margin-bottom:10px; flex-wrap:wrap; gap:8px">
<?php foreach ($tabs as $k=>$label): ?>
  <?php
    if ($k==='queue' && !$canApprove) continue;
    if ($k==='new' && !$canSubmit) continue;
  ?>
  <?php if ($k==='new'): ?>
    <a class="btn <?= $tab===$k?'active':'' ?>" href="?page=requests_submit">
      <?= htmlspecialchars($label) ?>
    </a>
  <?php else: ?>
    <a class="btn <?= $tab===$k?'active':'' ?>" href="<?= '?'.http_build_query(array_merge($_GET,['tab'=>$k,'p'=>1])) ?>">
      <?= htmlspecialchars($label) ?>
    </a>
  <?php endif; ?>
<?php endforeach; ?>
</div>

<?php if ($tab===''): ?>
  <div class="card"><div class="muted">აირჩიე ზემოთ მდებარე კატეგორიებიდან ერთ-ერთი, რათა ნახო სიები/დეტალები.</div></div>
  <?php return; ?>
<?php endif; ?>

<!-- Filters toggle -->
<div class="row" style="margin-bottom:8px; gap:8px">
  <a class="btn light" href="<?= q('filters', $filtersOpen?0:1) ?>">
    <?= $filtersOpen ? 'დამალე ფილტრი' : 'ძიების ფილტრი' ?>
  </a>
  <?php if ($tab==='queue' && !$canApprove): ?>
    <div class="alert" style="margin-left:auto">Queue-ის ნახვისთვის საჭიროა დამტკიცების უფლება.</div>
  <?php endif; ?>
</div>

<?php if ($filtersOpen): ?>
  <div class="card" style="margin-bottom:12px">
    <form method="get" class="grid grid-3" style="grid-gap:8px">
      <input type="hidden" name="page" value="requests">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
      <input type="hidden" name="filters" value="1">

      <div>
        <label>ID</label>
        <input name="q_id" value="<?= htmlspecialchars($q_id) ?>" placeholder="123, ან A/45533">
      </div>
      <div>
        <label>დაწყება</label>
        <input name="q_from" type="date" value="<?= htmlspecialchars($q_from) ?>">
      </div>
      <div>
        <label>დასასრული</label>
        <input name="q_to" type="date" value="<?= htmlspecialchars($q_to) ?>">
      </div>

      <div>
        <label>ტიპი</label>
        <input name="q_type" value="<?= htmlspecialchars($q_type) ?>" placeholder="vacation / შვებულება">
      </div>
      <div>
        <label>სტატუსი</label>
        <select name="q_status">
          <option value="">— ყველა —</option>
          <?php foreach (['pending','approved','rejected','cancelled','draft','returned'] as $s): ?>
            <option value="<?=$s?>" <?= $q_status===$s?'selected':'' ?>><?=$s?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>განმცხადებელი</label>
        <input name="q_requester" value="<?= htmlspecialchars($q_requester) ?>" placeholder="სახელი ან ელფოსტა">
      </div>

      <div style="grid-column:1/-1; display:flex; gap:8px">
        <button type="submit">ძებნა</button>
        <a class="btn" href="?page=requests&tab=<?= htmlspecialchars($tab) ?>">გასუფთავება</a>
      </div>
    </form>
  </div>
<?php endif; ?>

<!-- Table -->
<div class="card" style="padding:0; overflow:auto">
  <table class="table" style="min-width:900px">
    <thead>
      <tr>
        <th>ID</th>
        <th>ტიპი</th>
        <th>განმცხადებელი</th>
        <th>სტატუსი</th>
        <th>ნაბიჯი</th>
        <th>შექმნა</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= htmlspecialchars($r['type_label'] ?: $r['type_code']) ?></td>
          <td><?= htmlspecialchars($r['requester_name'] ?: $r['requester_email']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td><?= (int)$r['current_step'] ?></td>
          <td><?= htmlspecialchars($r['created_at']) ?></td>
          <td>
            <a class="btn" href="?page=request_view&id=<?=$r['id']?>">ნახვა</a>
            <?php
              // Force დამუშავების სწრაფი ლინკი (მხოლოდ უფლებიანებისთვის)
              $canForce = false;
              if (function_exists('can')) {
                try {
                  $st=$pdo->prepare("SELECT COUNT(*) FROM permissions WHERE code=?");
                  $st->execute(['approvals.force']);
                  $exists=(int)$st->fetchColumn()>0;
                } catch(Throwable $e){ $exists=false; }
                if ($exists) $canForce = can('approvals.force');
                else $canForce = can('approvals.view') || can('moderator.panel');
              }
              if ($canForce):
            ?>
              <a class="btn light" href="?page=request_view&id=<?=$r['id']?>#moderation" title="Force დამუშავება">დამუშავება (force)</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="7" style="padding:12px">ამ ტაბში ჩანაწერები არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <div class="row" style="justify-content:center; margin-top:10px; gap:8px">
    <a class="btn" href="<?= q('p', max(1,$page-1)) ?>">&laquo;</a>
    <div class="badge"><?= $page ?> / <?= $totalPages ?></div>
    <a class="btn" href="<?= q('p', min($totalPages,$page+1)) ?>">&raquo;</a>
  </div>
<?php endif; ?>
