<?php
// modules/hr_archive.php
login_required();
if (!can('hr.archive.view')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

/* ---------- helpers ---------- */
function col_exists(PDO $pdo, string $table, string $col): bool {
  $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  $st->execute([$table, $col]);
  return (bool)$st->fetchColumn();
}
function q($k,$v){ $qs=$_GET; $qs[$k]=$v; return '?'.http_build_query($qs); }
function badge($s){
  $s = strtolower((string)$s);
  $map = [
    'approved'  => ['#065F46','#ecfdf5','#bbf7d0'],
    'rejected'  => ['#7f1d1d','#fef2f2','#fecaca'],
    'cancelled' => ['#334155','#f8fafc','#e2e8f0'],
    'pending'   => ['#1e40af','#eff6ff','#bfdbfe'],
  ];
  [$fg,$bg,$bd] = $map[$s] ?? ['#334155','#f8fafc','#e2e8f0'];
  // ვიზუალი გადავატანეთ ცენტრალურ დიზაინზე რამდენადაც შეიძლება; აქ მხოლოდ ფერები ვტოვებთ
  return "<span class='pill' style='display:inline-block;padding:3px 8px;border-radius:999px;border:1px solid $bd;color:$fg;background:$bg;font-size:12px'>".htmlspecialchars($s)."</span>";
}

/* ---------- safe requester expr ---------- */
$hasFull = col_exists($pdo,'users','full_name');
$hasUser = col_exists($pdo,'users','username');
$hasMail = col_exists($pdo,'users','email');
$parts   = [];
if ($hasFull) $parts[] = 'u.full_name';
if ($hasUser) $parts[] = 'u.username';
if ($hasMail) $parts[] = 'u.email';
$nameExpr = $parts ? ('COALESCE('.implode(',', $parts).', CONCAT("User#",u.id))') : 'CONCAT("User#",u.id)';

/* ---------- tabs / quick ranges ---------- */
$tab = $_GET['tab'] ?? 'approved';
if (!in_array($tab, ['approved','closed','all'], true)) $tab = 'approved';

$quick = $_GET['quick'] ?? ''; // month | prevmonth | 30d
$today = date('Y-m-d');

if     ($quick === 'month')     { $q_from = date('Y-m-01'); $q_to = date('Y-m-t'); }
elseif ($quick === 'prevmonth') { $q_from = date('Y-m-01', strtotime('first day of last month')); $q_to = date('Y-m-t', strtotime('last day of last month')); }
elseif ($quick === '30d')       { $q_from = date('Y-m-d', strtotime('-29 days')); $q_to = $today; }
else { $q_from = trim($_GET['from'] ?? ''); $q_to = trim($_GET['to'] ?? ''); }

/* ---------- show/hide analytics ---------- */
$showStats = ($_GET['stats'] ?? '') === '1';

/* ---------- advanced search params ---------- */
$reqStatuses = array_filter((array)($_GET['status'] ?? []), fn($s)=>$s!=='');
$typeId      = (int)($_GET['type_id'] ?? 0);
$idFrom      = trim($_GET['id_from'] ?? '');
$idTo        = trim($_GET['id_to']   ?? '');
$q_requester = trim($_GET['requester'] ?? '');

/* ---------- pagination ---------- */
$perPage= 30;
$page   = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page-1)*$perPage;

/* ---------- base select ---------- */
$select = "
  SELECT r.id, r.created_at, r.updated_at, r.status,
         rt.label AS type_label, r.type_id,
         {$nameExpr} AS requester
    FROM requests r
    JOIN request_types rt ON rt.id = r.type_id
    LEFT JOIN users u ON u.id = r.creator_user_id
";

/* ---------- where ---------- */
$where  = [];
$args   = [];

/* tab constraints */
if     ($tab === 'approved') $where[] = "r.status='approved'";
elseif ($tab === 'closed')   $where[] = "r.status IN ('rejected','cancelled')";

/* advanced filters */
if (!empty($reqStatuses)) {
  $place = implode(',', array_fill(0,count($reqStatuses),'?'));
  $where[] = "r.status IN ($place)";
  foreach ($reqStatuses as $s) $args[] = $s;
}
if ($typeId > 0)                            { $where[] = "r.type_id = ?"; $args[] = $typeId; }
if ($idFrom !== '' && ctype_digit($idFrom)) { $where[] = "r.id >= ?";    $args[] = (int)$idFrom; }
if ($idTo   !== '' && ctype_digit($idTo))   { $where[] = "r.id <= ?";    $args[] = (int)$idTo; }
if ($q_from !== '')                         { $where[] = "r.created_at >= ?"; $args[] = $q_from." 00:00:00"; }
if ($q_to   !== '')                         { $where[] = "r.created_at <= ?"; $args[] = $q_to." 23:59:59"; }

if ($q_requester !== '') {
  $sub = [];
  if ($hasFull) $sub[] = "u.full_name LIKE ?";
  if ($hasUser) $sub[] = "u.username LIKE ?";
  if ($hasMail) $sub[] = "u.email LIKE ?";
  if ($sub) {
    $where[] = '(' . implode(' OR ', $sub) . ')';
    for ($i=0; $i<count($sub); $i++) $args[] = '%'.$q_requester.'%';
  }
}
$whereSql = $where ? " WHERE ".implode(" AND ", $where) : "";

/* ---------- count & fetch ---------- */
$stC = $pdo->prepare("SELECT COUNT(*) FROM (".$select.$whereSql.") x");
$stC->execute($args);
$total = (int)$stC->fetchColumn();
$totalPages = max(1, (int)ceil($total/$perPage));

$sql = $select.$whereSql." ORDER BY r.created_at DESC, r.id DESC LIMIT $perPage OFFSET $offset";
$st  = $pdo->prepare($sql);
$st->execute($args);
$rows= $st->fetchAll(PDO::FETCH_ASSOC);

/* ---------- load types for filter ---------- */
$types = $pdo->query("SELECT id, COALESCE(label, CONCAT('Type#',id)) AS label FROM request_types ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);

/* ---------- KPI metrics (same filters) ---------- */
$kpi = ['approved'=>0,'rejected'=>0,'cancelled'=>0,'pending'=>0];

function metric_count(PDO $pdo, string $status, string $whereSql, array $args): int {
  $sql = "SELECT COUNT(*) FROM requests r JOIN request_types rt ON rt.id=r.type_id LEFT JOIN users u ON u.id=r.creator_user_id {$whereSql}".
         ( $whereSql ? " AND r.status=?" : " WHERE r.status=?" );
  $st = $pdo->prepare($sql);
  $st->execute(array_merge($args, [$status]));
  return (int)$st->fetchColumn();
}
$kpi['approved']  = metric_count($pdo,'approved',$whereSql,$args);
$kpi['rejected']  = metric_count($pdo,'rejected',$whereSql,$args);
$kpi['cancelled'] = metric_count($pdo,'cancelled',$whereSql,$args);
$kpi['pending']   = metric_count($pdo,'pending',$whereSql,$args);

/* Avg time to approve (minutes) — request_actions('submit'/'approve') */
try {
  $kpi['avg_minutes'] = null;
  $r1 = $pdo->prepare("
    SELECT AVG(TIMESTAMPDIFF(MINUTE, s.min_submit, a.min_approve)) avg_min
    FROM (
      SELECT ra.request_id, MIN(ra.created_at) AS min_submit
      FROM request_actions ra
      WHERE ra.action='submit'
        ".($q_from!=='' ? " AND ra.created_at>=?" : "")."
        ".($q_to  !=='' ? " AND ra.created_at<=?" : "")."
      GROUP BY ra.request_id
    ) s
    JOIN (
      SELECT ra.request_id, MIN(ra.created_at) AS min_approve
      FROM request_actions ra
      WHERE ra.action='approve'
        ".($q_from!=='' ? " AND ra.created_at>=?" : "")."
        ".($q_to  !=='' ? " AND ra.created_at<=?" : "")."
      GROUP BY ra.request_id
    ) a ON a.request_id = s.request_id
  ");
  $margs = [];
  if ($q_from!=='') { $margs[] = $q_from.' 00:00:00'; }
  if ($q_to  !=='') { $margs[] = $q_to.' 23:59:59'; }
  if ($q_from!=='') { $margs[] = $q_from.' 00:00:00'; }
  if ($q_to  !=='') { $margs[] = $q_to.' 23:59:59'; }
  $r1->execute($margs);
  $avg = $r1->fetchColumn();
  if ($avg !== false && $avg !== null) $kpi['avg_minutes'] = (int)round($avg);
} catch (Throwable $e) {}

/* Top type by count (range) */
try {
  $sqlTop = "SELECT r.type_id, COUNT(*) c
             FROM requests r
             JOIN request_types rt ON rt.id=r.type_id
             LEFT JOIN users u ON u.id=r.creator_user_id
             {$whereSql}
             GROUP BY r.type_id
             ORDER BY c DESC LIMIT 1";
  $stTop = $pdo->prepare($sqlTop);
  $stTop->execute($args);
  $top = $stTop->fetch(PDO::FETCH_ASSOC);
  if ($top) {
    $name = $types[(int)$top['type_id']] ?? ('Type#'.(int)$top['type_id']);
    $kpi['top_type'] = [$name, (int)$top['c']];
  }
} catch (Throwable $e) {}

/* ---------- charts datasets ---------- */
$chartStatus = [];
try{
  $stS = $pdo->prepare("SELECT r.status, COUNT(*) c
                        FROM requests r
                        JOIN request_types rt ON rt.id=r.type_id
                        LEFT JOIN users u ON u.id=r.creator_user_id
                        {$whereSql}
                        GROUP BY r.status");
  $stS->execute($args);
  $chartStatus = $stS->fetchAll(PDO::FETCH_KEY_PAIR);
}catch(Throwable $e){}

$chartTypes = [];
try{
  $stT = $pdo->prepare("SELECT COALESCE(rt.label, CONCAT('Type#',rt.id)) lbl, COUNT(*) c
                        FROM requests r
                        JOIN request_types rt ON rt.id=r.type_id
                        LEFT JOIN users u ON u.id=r.creator_user_id
                        {$whereSql}
                        GROUP BY r.type_id, rt.label
                        ORDER BY c DESC LIMIT 8");
  $stT->execute($args);
  while($r=$stT->fetch(PDO::FETCH_ASSOC)){ $chartTypes[$r['lbl']] = (int)$r['c']; }
}catch(Throwable $e){}

$chartDaily = [];
try{
  $stD = $pdo->prepare("SELECT DATE(r.created_at) d, COUNT(*) c
                        FROM requests r
                        JOIN request_types rt ON rt.id=r.type_id
                        LEFT JOIN users u ON u.id=r.creator_user_id
                        {$whereSql}".( $whereSql ? " AND r.status='approved'" : " WHERE r.status='approved'")
                        ." GROUP BY d ORDER BY d");
  $stD->execute($args);
  while($r=$stD->fetch(PDO::FETCH_ASSOC)){ $chartDaily[$r['d']] = (int)$r['c']; }
}catch(Throwable $e){}

$chartDailyStack = [];
try{
  $stDS = $pdo->prepare("SELECT DATE(r.created_at) d, r.status s, COUNT(*) c
                         FROM requests r
                         JOIN request_types rt ON rt.id=r.type_id
                         LEFT JOIN users u ON u.id=r.creator_user_id
                         {$whereSql}
                         GROUP BY d,s ORDER BY d");
  $stDS->execute($args);
  while($r=$stDS->fetch(PDO::FETCH_ASSOC)){
    $chartDailyStack[$r['d']][$r['s']] = (int)$r['c'];
  }
}catch(Throwable $e){}

$chartAvgType = [];
try{
  $qAvg = $pdo->prepare("
    SELECT rt.label lbl, AVG(TIMESTAMPDIFF(MINUTE, s.min_submit, a.min_approve)) avg_min
    FROM (
      SELECT ra.request_id, MIN(ra.created_at) AS min_submit
      FROM request_actions ra WHERE ra.action='submit'
        ".($q_from!=='' ? " AND ra.created_at>=?" : "")."
        ".($q_to  !=='' ? " AND ra.created_at<=?" : "")."
      GROUP BY ra.request_id
    ) s
    JOIN (
      SELECT ra.request_id, MIN(ra.created_at) AS min_approve
      FROM request_actions ra WHERE ra.action='approve'
        ".($q_from!=='' ? " AND ra.created_at>=?" : "")."
        ".($q_to  !=='' ? " AND ra.created_at<=?" : "")."
      GROUP BY ra.request_id
    ) a ON a.request_id=s.request_id
    JOIN requests r ON r.id=s.request_id
    JOIN request_types rt ON rt.id=r.type_id
    ".($typeId>0 ? " WHERE r.type_id=?" : "")."
    GROUP BY rt.id, rt.label
    ORDER BY avg_min ASC
    LIMIT 6
  ");
  $aargs=[];
  if ($q_from!=='') $aargs[]=$q_from.' 00:00:00';
  if ($q_to  !=='') $aargs[]=$q_to.' 23:59:59';
  if ($q_from!=='') $aargs[]=$q_from.' 00:00:00';
  if ($q_to  !=='') $aargs[]=$q_to.' 23:59:59';
  if ($typeId>0)  $aargs[]=$typeId;
  $qAvg->execute($aargs);
  while($r=$qAvg->fetch(PDO::FETCH_ASSOC)){
    if ($r['avg_min']!==null) $chartAvgType[$r['lbl'] ?: '—'] = (int)round($r['avg_min']);
  }
}catch(Throwable $e){}

?>
<h2 class="m0 mb12">HR არქივი</h2>

<!-- KPI row (uses styles from design.php) -->
<div class="kpis mb12">
  <?php if ($kpi['approved']>0): ?>
    <a class="kpi clickable" href="<?= q('tab','approved') ?>"><div class="kpi-label">დადასტურებული</div><div class="kpi-num"><?=$kpi['approved']?></div></a>
  <?php endif; ?>
  <?php if ($kpi['rejected']>0): ?>
    <a class="kpi clickable" href="<?= q('tab','closed') ?>"><div class="kpi-label">უარყოფილი</div><div class="kpi-num"><?=$kpi['rejected']?></div></a>
  <?php endif; ?>
  <?php if ($kpi['cancelled']>0): ?>
    <a class="kpi clickable" href="<?= q('tab','closed') ?>"><div class="kpi-label">გაუქმებული</div><div class="kpi-num"><?=$kpi['cancelled']?></div></a>
  <?php endif; ?>
  <?php if ($kpi['pending']>0): ?>
    <a class="kpi clickable" href="<?= q('tab','all') ?>"><div class="kpi-label">მოლოდინში</div><div class="kpi-num"><?=$kpi['pending']?></div></a>
  <?php endif; ?>


</div>

<div class="tabs mb12">
  <a class="<?= $tab==='approved'?'active':'' ?>" href="<?= q('tab','approved') ?>">დადასტურებული</a>
  <a class="<?= $tab==='closed'  ?'active':'' ?>" href="<?= q('tab','closed') ?>">დახურული / უარყოფილი</a>
  <a class="<?= $tab==='all'     ?'active':'' ?>" href="<?= q('tab','all') ?>">ყველა</a>
  <!-- სტატისტიკის toggle -->
  <?php
    $statsHref = q('stats', $showStats ? '0' : '1');
    $statsLbl  = $showStats ? 'სტატისტიკის დამალვა' : 'სტატისტიკა';
  ?>
  <a class="btn-outline" href="<?= $statsHref ?>" style="margin-left:auto"><?= $statsLbl ?></a>
</div>

<!-- Advanced Search (single form) -->
<div class="card mb12">
  <form class="grid grid-3" method="get" style="grid-gap:8px">
    <input type="hidden" name="page" value="hr_archive">
    <input type="hidden" name="tab"  value="<?=htmlspecialchars($tab)?>">
    <input type="hidden" name="stats" value="<?= $showStats ? '1' : '0' ?>">

    <div>
      <label>დაწყება</label>
      <input type="date" name="from" value="<?=htmlspecialchars($q_from)?>">
    </div>
    <div>
      <label>დასასრული</label>
      <input type="date" name="to" value="<?=htmlspecialchars($q_to)?>">
    </div>
    <div>
      <label>სტატუსი <span class="muted" style="font-size:12px">(Ctrl/⌘ მრავალის ასარჩევად)</span></label>
      <select name="status[]" multiple size="6">
        <?php foreach (['pending','approved','rejected','cancelled','draft','returned'] as $s): ?>
          <option value="<?=$s?>" <?= in_array($s,$reqStatuses,true)?'selected':'' ?>><?=$s?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label>ტიპი</label>
      <select name="type_id">
        <option value="0">— semua —</option>
        <?php foreach ($types as $id=>$label): ?>
          <option value="<?=$id?>" <?= $typeId===$id?'selected':'' ?>><?=htmlspecialchars($label)?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label>ID (from)</label>
      <input type="text" name="id_from" value="<?=htmlspecialchars($idFrom)?>" placeholder="მაგ: 100">
    </div>
    <div>
      <label>ID (to)</label>
      <input type="text" name="id_to" value="<?=htmlspecialchars($idTo)?>" placeholder="მაგ: 999">
    </div>

    <div style="grid-column:1/-1">
      <label>განმცხადებელი (სახელი / ელფოსტა / მომხმარებელი)</label>
      <input type="text" name="requester" value="<?=htmlspecialchars($q_requester)?>" placeholder="ana, ana@company.ge ან a.kandelaki">
    </div>

    <!-- sticky toolbar -->
    <div class="filters-toolbar sticky-toolbar" style="grid-column:1/-1; display:flex; gap:8px; align-items:center">
      <button type="submit" class="btn-primary">ფილტრი</button>
      <a class="btn-outline" href="?page=hr_archive&tab=<?=htmlspecialchars($tab)?>">გასუფთავება</a>
      <?php if (can('hr.archive.export')): ?>
        <a class="btn-outline" href="<?= q('export','csv') ?>">CSV</a>
        <a class="btn-outline" href="<?= q('export','xls') ?>">XLS</a>
      <?php endif; ?>
    </div>

    <?php
      $qa  = $_GET['quick'] ?? '';
      $qBtn= function($key,$label) use ($qa){ $act = $qa===$key?' active':''; return "<a class=\"btn btn-chip$act\" href=\"".q('quick',$key)."\">$label</a>"; };
    ?>
    <div style="grid-column:1/-1; display:flex; gap:8px; flex-wrap:wrap">
      <?= $qBtn('month','ეს თვე') ?>
      <?= $qBtn('prevmonth','წინა თვე') ?>
      <?= $qBtn('30d','ბოლო 30 დღე') ?>
    </div>
  </form>
</div>

<?php if ($showStats): ?>
  <!-- Charts (visible only when stats=1) -->
  <div class="grid-3" style="grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; margin-bottom:12px">
    <?php if (!empty($chartStatus)): ?>
      <div class="chart-card">
        <div class="kpi-label" style="margin-bottom:6px">Requests by status</div>
        <canvas id="chStatus"></canvas>
      </div>
    <?php endif; ?>
    <?php if (!empty($chartTypes)): ?>
      <div class="chart-card">
        <div class="kpi-label" style="margin-bottom:6px">Top types</div>
        <canvas id="chTypes"></canvas>
      </div>
    <?php endif; ?>
    <?php if (!empty($chartDaily)): ?>
      <div class="chart-card">
        <div class="kpi-label" style="margin-bottom:6px">Daily approved</div>
        <canvas id="chDaily"></canvas>
      </div>
    <?php endif; ?>
  </div>

  <div class="grid-3" style="grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; margin-bottom:12px">
    <?php if (!empty($chartDailyStack)): ?>
      <div class="chart-card">
        <div class="kpi-label" style="margin-bottom:6px">Daily by status (stacked)</div>
        <canvas id="chDailyStack"></canvas>
      </div>
    <?php endif; ?>
    <?php if (!empty($chartAvgType)): ?>
      <div class="chart-card">
        <div class="kpi-label" style="margin-bottom:6px">Avg approve by type (min)</div>
        <canvas id="chAvgType"></canvas>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card" style="padding:0;overflow:auto">
  <table class="table" style="min-width:840px">
    <thead style="position:sticky;top:0;background:#fff;z-index:1">
      <tr>
        <th>ID</th><th>ტიპი</th><th>სტატუსი</th><th>განმცხადებელი</th><th>შექმნა</th><th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= htmlspecialchars($r['type_label'] ?: '—') ?></td>
          <td><?= badge($r['status']) ?></td>
          <td><?= htmlspecialchars($r['requester'] ?: '—') ?></td>
          <td><?= htmlspecialchars($r['created_at']) ?></td>
          <td><a class="btn-outline" href="?page=request_view&id=<?=$r['id']?>">ნახვა</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="6" style="padding:12px">ჩანაწერები არ მოიძებნა.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages>1): ?>
  <div class="row" style="justify-content:center;margin-top:10px;gap:8px">
    <a class="btn-outline" href="<?= q('p', max(1,$page-1)) ?>">&laquo;</a>
    <div class="badge"><?= $page ?> / <?= $totalPages ?></div>
    <a class="btn-outline" href="<?= q('p', min($totalPages,$page+1)) ?>">&raquo;</a>
  </div>
<?php endif; ?>

<?php
/* ---------- exports ---------- */
$export = $_GET['export'] ?? '';
if ($export && can('hr.archive.export')) {
  if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=hr_archive_'.$tab.'_'.date('Ymd_His').'.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID','Type','Status','Requester','Created At']);
    foreach ($rows as $r) {
      fputcsv($out, [(int)$r['id'], $r['type_label'] ?: '', $r['status'] ?: '', $r['requester'] ?: '', $r['created_at'] ?: '']);
    }
    fclose($out); exit;
  }
  if ($export === 'xls') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=hr_archive_'.$tab.'_'.date('Ymd_His').'.xls');
    echo "<table border='1'><tr><th>ID</th><th>Type</th><th>Status</th><th>Requester</th><th>Created At</th></tr>";
    foreach ($rows as $r) {
      echo "<tr>";
      echo "<td>".(int)$r['id']."</td>";
      echo "<td>".htmlspecialchars($r['type_label'] ?: '')."</td>";
      echo "<td>".htmlspecialchars($r['status'] ?: '')."</td>";
      echo "<td>".htmlspecialchars($r['requester'] ?: '')."</td>";
      echo "<td>".htmlspecialchars($r['created_at'] ?: '')."</td>";
      echo "</tr>";
    }
    echo "</table>"; exit;
  }
}

/* ---------- charts include (only when stats=1) ---------- */
$__hasCharts = $showStats && (!empty($chartStatus) || !empty($chartTypes) || !empty($chartDaily) || !empty($chartDailyStack) || !empty($chartAvgType));
if ($__hasCharts): ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0"></script>
  <script>
/* Mini-plugin: write % in doughnut arcs */
const doughnutPercent = {
  id: 'doughnutPercent',
  afterDatasetsDraw(chart, args, opts){
    if (!opts || opts.show !== true) return;
    const {ctx} = chart;
    const ds = chart.data.datasets[0];
    const total = (ds.data||[]).reduce((a,b)=>a + Number(b||0), 0);
    chart.getDatasetMeta(0).data.forEach((arc, i) => {
      const val = Number(ds.data[i] || 0);
      if (!val || !Number.isFinite(val)) return;
      const pct = total ? Math.round((val*1000)/total)/10 : 0;
      const {x, y} = arc.tooltipPosition();
      ctx.save();
      ctx.font = '600 12px system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial';
      ctx.fillStyle = '#0F172A';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(pct + '%', x, y);
      ctx.restore();
    });
  }
};

<?php if (!empty($chartStatus)): ?>
(function(){
  const ctx = document.getElementById('chStatus'); if(!ctx) return;
  const labels = <?= json_encode(array_keys($chartStatus), JSON_UNESCAPED_UNICODE) ?>;
  const data   = <?= json_encode(array_values($chartStatus)) ?>.map(Number);
  new Chart(ctx, {
    type: 'doughnut',
    plugins: [doughnutPercent],
    data: { labels, datasets: [{ data, borderWidth:1, hoverOffset:6 }] },
    options: {
      cutout: '65%',
      animation:false,
      plugins:{
        legend:{ position:'bottom' },
        tooltip:{
          callbacks:{
            label(c){
              const i=c.dataIndex;
              const tot=data.reduce((a,b)=>a+(Number(b)||0),0);
              const pct=tot? Math.round((Number(data[i])*1000)/tot)/10 : 0;
              return `${labels[i]}: ${data[i]} (${pct}%)`;
            }
          }
        },
        doughnutPercent:{ show:true }
      }
    }
  });
})();
<?php endif; ?>

<?php if (!empty($chartTypes)): ?>
(function(){
  const ctx=document.getElementById('chTypes'); if(!ctx) return;
  const labels = <?= json_encode(array_keys($chartTypes), JSON_UNESCAPED_UNICODE) ?>;
  const data   = <?= json_encode(array_values($chartTypes)) ?>;
  new Chart(ctx,{type:'bar',data:{labels,datasets:[{data,borderWidth:1}]},options:{indexAxis:'x',plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}}},animation:false}});
})();
<?php endif; ?>

<?php if (!empty($chartDaily)): ?>
(function(){
  const ctx=document.getElementById('chDaily'); if(!ctx) return;
  const labels = <?= json_encode(array_keys($chartDaily), JSON_UNESCAPED_UNICODE) ?>;
  const data   = <?= json_encode(array_values($chartDaily)) ?>;
  new Chart(ctx,{type:'line',data:{labels,datasets:[{data,tension:.3,pointRadius:3,borderWidth:2,fill:false}]},options:{plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}}},animation:false}});
})();
<?php endif; ?>

<?php if (!empty($chartDailyStack)): ?>
(function(){
  const ctx=document.getElementById('chDailyStack'); if(!ctx) return;
  const raw = <?= json_encode($chartDailyStack) ?>;
  const dates = Object.keys(raw).sort();
  const statuses = [...new Set(dates.flatMap(d=>Object.keys(raw[d])))];
  const colors={approved:'#16A34A',rejected:'#EF4444',cancelled:'#334155',pending:'#0EA5E9',draft:'#A78BFA',returned:'#F59E0B'};
  const datasets=statuses.map(s=>({label:s,data:dates.map(d=>raw[d][s]||0),borderWidth:1,backgroundColor:colors[s]||'#94a3b8',stack:'stack1'}));
  new Chart(ctx,{type:'bar',data:{labels:dates,datasets},options:{plugins:{legend:{position:'bottom'}},responsive:true,scales:{x:{stacked:true},y:{stacked:true,beginAtZero:true,ticks:{precision:0}}},animation:false}});
})();
<?php endif; ?>

<?php if (!empty($chartAvgType)): ?>
(function(){
  const ctx=document.getElementById('chAvgType'); if(!ctx) return;
  const labels = <?= json_encode(array_keys($chartAvgType), JSON_UNESCAPED_UNICODE) ?>;
  const data   = <?= json_encode(array_values($chartAvgType)) ?>;
  new Chart(ctx,{type:'bar',data:{labels,datasets:[{data,borderWidth:1}]},options:{plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}}},animation:false}});
})();
<?php endif; ?>
  </script>
<?php endif; ?>
