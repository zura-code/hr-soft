<?php
// partials/sidebar.php

// არ გადავფაროთ core-ს ფუნქციები — fallback მხოლოდ მაშინ, თუ მართლა არაა:
if (!function_exists('current_user')) { function current_user(){ return $_SESSION['user'] ?? null; } }
if (!function_exists('can')) { function can($code){ return true; } }

// nav/page მოდის index-იდან; აქვე fallback
$nav  = (isset($nav)  && is_array($nav))  ? $nav  : ((isset($__NAV)    && is_array($__NAV))    ? $__NAV    : []);
$page = (isset($page) && is_string($page))? $page : ((isset($__ACTIVE) && is_string($__ACTIVE)) ? $__ACTIVE : '');

$u = current_user();

// OR-ჩეკერი permissions-თვის: "a|b|c" ⇒ თუ რომელიმე ჩართულია, true
function can_any(string $expr): bool {
  foreach (explode('|', $expr) as $p) {
    $p = trim($p);
    if ($p !== '' && can($p)) return true;
  }
  return false;
}

$iconMap = [
  'dashboard'     => 'home',
  'admin_users'   => 'users',
  'roles'         => 'shield',
  'permissions'   => 'key',
  'moderator'     => 'wrench',
  'types'         => 'git-branch',
  'requests'      => 'file-text',
  'approvals'     => 'inbox',
  'hr_archive'    => 'archive',
  'profile'       => 'user',
  'shifts'        => 'clock',
];

function sb_item($code,$label,$active){ global $iconMap;
  $icn = $iconMap[$code] ?? 'dot';
  echo '<a class="sb-link '.($active?'active':'').'" href="?page='.htmlspecialchars($code).'" title="'.htmlspecialchars($label).'">'.
       '<i data-lucide="'.$icn.'" class="sb-icn"></i><span class="sb-txt">'.htmlspecialchars($label).'</span></a>';
}

// დავადგინოთ, უკვე ხომ არ გვაქვს shifts ნავიგაციაში
$hasShiftsInNav = false;
foreach ($nav as $it) {
  if (is_array($it) && ($it['code'] ?? null) === 'shifts') { $hasShiftsInNav = true; break; }
}
?>
<aside class="sb" id="sb">
  <div class="sb-top"><div class="sb-brand">HR</div></div>
  <nav class="sb-nav">
    <?php foreach ($nav as $item):
      if (!is_array($item)) continue;

      $code  = (string)($item['code'] ?? '');
      $label = (string)($item['label'] ?? $code);
      $perm  = (string)($item['perm'] ?? '');

      // თუ perm-ში არის OR ნოტაცია, გამოვიყენოთ can_any; თუ უბრალოა — ჩვეულებრივი can
      $allowed = true;
      if ($perm !== '') {
        $allowed = (strpos($perm, '|') !== false) ? can_any($perm) : can($perm);
      }
      if (!$allowed) continue;

      sb_item($code, $label, $page === $code);
    endforeach; ?>

    <?php
      // დამატებითი პუნქტები (თუ ნავში არ გაქვს მათზე ცალკე ჩანაწერი)

      // „განცხადებები“ – თუ აქვს მინიჭებული ნებისმიერი საბაზისო უფლება
      if (!in_array('requests', array_column($nav, 'code'), true)) {
        if (can('requests.view.mine') || can('request.submit') || can('view.dashboard')) {
          sb_item('requests', 'განცხადებები', $page==='requests');
        }
      }

      // „Queue“ – მხოლოდ დამამტკიცებლებისთვის
      if (!in_array('approvals', array_column($nav, 'code'), true)) {
        if (can('approvals.view')) sb_item('approvals','პროცესში (Queue)',$page==='approvals');
      }

      // HR არქივი – თუ ნავში არაა
      if (!in_array('hr_archive', array_column($nav, 'code'), true)) {
        if (can('hr.archive.view')) sb_item('hr_archive','HR არქივი',$page==='hr_archive');
      }

      // NEW: Shifts — დაამატე მხოლოდ მაშინ, თუ ნავში უკვე არ გაქვს
      if (!$hasShiftsInNav) {
        if (can('shift.clock.self') || can('shift.assign') || can('shift.report.full') || can('shift.report.team')) {
          // default tab პრიორიტეტით: assign→schedule, report→report, სხვა→my
          $tab = can('shift.assign') ? 'schedule' : ((can('shift.report.full') || can('shift.report.team')) ? 'report' : 'my');
          $href = '?page=shifts&tab='.$tab;
          $active = ($page === 'shifts');
          echo '<a class="sb-link '.($active?'active':'').'" href="'.$href.'" title="Shifts">'.
               '<i data-lucide="clock" class="sb-icn"></i><span class="sb-txt">Shifts</span></a>';
        }
      }
    ?>
  </nav>

  <div class="sb-bottom">
    <?php if (is_array($u)): ?>
      <div class="sb-user" title="<?=htmlspecialchars($u['full_name'] ?? '')?>">
        <div class="sb-avatar"><?= strtoupper(substr((string)($u['full_name'] ?? 'U'),0,1)) ?></div>
        <div class="sb-userinfo">
          <div class="sb-name"><?=htmlspecialchars($u['full_name'] ?? '')?></div>
          <div class="sb-role"><?=htmlspecialchars($u['role_name'] ?? '')?></div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</aside>

<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
<script>
(function(){
  var pin=document.getElementById('sbPin');
  pin?.addEventListener('click',function(){
    document.body.classList.toggle('sb-pinned');
    try{ localStorage.setItem('sb-pinned', document.body.classList.contains('sb-pinned')?'1':'0'); }catch(e){}
  });
  try{ if(localStorage.getItem('sb-pinned')==='1'){ document.body.classList.add('sb-pinned'); } }catch(e){}

  if (window.lucide && lucide.createIcons) { lucide.createIcons(); }
})();
</script>
