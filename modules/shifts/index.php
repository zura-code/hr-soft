<?php
login_required();

$tab = $_GET['tab'] ?? 'my';

// Tabs visible per permission
$tabs = [];
if (can('shift.clock.self'))  $tabs['my'] = 'ჩემი ცვლა';
if (can('shift.assign'))      $tabs['schedule'] = 'განრიგი'; // ← ჩართულია
if (can('shift.report.full') || can('shift.report.team')) $tabs['report'] = 'რეპორტი'; // ← ახალი
if (can('shift.assign'))      $tabs['network'] = 'ქსელი'; // ← ახალი ტაბი

// (შემდეგ ფაზებში დავამატებთ report/network ტაბებს)
// if (can('shift.report.full') || can('shift.report.team')) $tabs['report'] = 'რეპორტი';
// if (can('shift.assign'))      $tabs['network'] = 'ქსელი';

if (!isset($tabs[$tab])) {
  // default fallback
  $tab = array_key_first($tabs) ?? 'my';
}
?>
<div class="row" style="margin-bottom:10px">
  <div class="col">
    <?php foreach ($tabs as $code => $label): ?>
      <a class="btn <?= $tab===$code?'active':'' ?>" href="?page=shifts&tab=<?= $code ?>"><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php
$path = __DIR__ . '/' . basename($tab) . '.php';
if (is_file($path)) { include $path; }
else { echo "<div class='alert'>ტაბი ვერ მოიძებნა.</div>"; }
