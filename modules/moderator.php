<?php 
login_required();
if (!can('moderator.panel')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

/** ---------------- Seed missing permissions (idempotent) ---------------- */
function seed_permissions(PDO $pdo, array $items): array {
  $inserted = [];
  $sel = $pdo->prepare("SELECT COUNT(*) FROM permissions WHERE code=?");
  $ins = $pdo->prepare("INSERT INTO permissions (code,label) VALUES (?,?)");
  foreach ($items as $code => $label) {
    try {
      $sel->execute([$code]);
      if ((int)$sel->fetchColumn() === 0) {
        $ins->execute([$code, $label]);
        $inserted[] = $code;
      }
    } catch (Throwable $e) {
      // ჩუმად გავიაროთ; UI-ში მაინც დაგვიტვირთავს უკვე რაც არის
    }
  }
  return $inserted;
}

// HR Archive perms + Shifts perms (including finer-grained) to ensure
$seeded = seed_permissions($pdo, [
  'hr.archive.view'       => 'HR არქივის ნახვა',
  'hr.archive.export'     => 'HR არქივის ექსპორტი/ბეჭდვა',
  'hr.archive.manage'     => 'HR არქივის მართვა',

  // --- Shifts (დასწრების მოდული) ---
  'shift.clock.self'      => 'Shifts: ჩემი ცვლა (დაწყება/შესვენება/დასრულება)',
  'shift.assign'          => 'Shifts: ცვლების განრიგი/ქსელი (HR-Assistant)',
  'shift.report.full'     => 'Shifts: HR სრული რეპორტი',
  'shift.report.team'     => 'Shifts: მენეჯერის რეპორტი (მხოლოდ საკუთარი გუნდი)',

  // --- OPTIONAL finer-grained controls (Phase 11/12/8 support) ---
  'shift.excuse.manage'   => 'Shifts: საპატიო სტატუსის მართვა (Excused toggle)',
  'shift.report.export'   => 'Shifts: რეპორტის ექსპორტი (CSV/XLS)',
  'shift.settings.manage' => 'Shifts: პარამეტრების მართვა (Grace minutes)',
]);

if ($seeded) {
  echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065f46'>
          დამატდა ნებართვები: ".htmlspecialchars(implode(', ', $seeded))."
        </div>";
}

/** ---------------- Handle save ---------------- */
if (is_post() && isset($_POST['role_id'])) {
  $role_id = (int)$_POST['role_id'];
  $perm_ids = array_map('intval', $_POST['perm_ids'] ?? []);

  $pdo->beginTransaction();
  try {
    $del = $pdo->prepare("DELETE FROM role_permissions WHERE role_id = ?");
    $del->execute([$role_id]);

    if (!empty($perm_ids)) {
      $ins = $pdo->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)");
      foreach ($perm_ids as $pid) { $ins->execute([$role_id, $pid]); }
    }
    $pdo->commit();

    // თუ საკუთარი როლია — გადავკითხოთ session ნებართვები
    $me = current_user();
    if ($me && (int)$me['role_id'] === $role_id) refresh_permissions();

    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065f46'>შენახულია.</div>";
  } catch (Throwable $e) {
    $pdo->rollBack();
    echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
  }
}

/** ---------------- Load roles & permissions ---------------- */
$roles = $pdo->query("SELECT id,name FROM roles ORDER BY name")->fetchAll();
$perms = $pdo->query("SELECT id,code,label FROM permissions ORDER BY code")->fetchAll();

$selectedRole = isset($_GET['rid']) ? (int)$_GET['rid'] : ($roles[0]['id'] ?? 0);
$cur = [];
if ($selectedRole) {
  $st = $pdo->prepare("SELECT permission_id FROM role_permissions WHERE role_id=?");
  $st->execute([$selectedRole]);
  $cur = array_map(fn($r)=> (int)$r['permission_id'], $st->fetchAll());
}

/** ---------------- Group by prefix ---------------- */
$groups = [];
foreach ($perms as $p) {
  $code = $p['code'];
  $prefix = $code;
  if (strpos($code, '.') !== false) {
    $prefix = substr($code, 0, strpos($code, '.'));
  }
  $groups[$prefix][] = $p;
}
ksort($groups);
?>
<h2 class="m0 mb12">Moderator Panel</h2>
<p style="margin:8px 0 16px;color:#64748B">
  Queue-ის (დასადასტურებელი) ნახვა ექნებათ იმ როლებს, ვისაც ჩართულია
  <code>approvals.view</code>.<br>
  FORCE ქმედებები (დამტკიცება/უარყოფა/დახურვა) გამოჩნდება მხოლოდ იმ როლებისთვის,
  ვისაც ჩართულია <code>approvals.force</code>.<br>
  HR არქივი ჩნდება <code>hr.archive.view</code> ჩართვის შემდეგ; ექსპორტი/ბეჭდვა — <code>hr.archive.export</code>.<br>
  <b>Shifts</b> მოდული: თანამშრომლის clock — <code>shift.clock.self</code>;
  Planner/ქსელი — <code>shift.assign</code>;
  სრული რეპორტი — <code>shift.report.full</code>;
  გუნდის რეპორტი — <code>shift.report.team</code>.<br>
  (Optional) Excused-ის მართვა — <code>shift.excuse.manage</code>;
  ექსპორტი — <code>shift.report.export</code>;
  Grace პარამეტრი — <code>shift.settings.manage</code>.
</p>

<form method="get" class="row mb12">
  <input type="hidden" name="page" value="moderator">
  <div class="col">
    <label>აირჩიე როლი</label>
    <select name="rid" onchange="this.form.submit()">
      <?php foreach ($roles as $r): ?>
        <option value="<?=$r['id']?>" <?= $selectedRole===$r['id']?'selected':'' ?>>
          <?=htmlspecialchars($r['name'])?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col">
    <label>ფილტრი (კოდი/ლეიბლი)</label>
    <input id="permFilter" placeholder="მაგ: approvals, users.manage, hr.archive, shift ...">
  </div>
</form>

<form method="post">
  <input type="hidden" name="role_id" value="<?=$selectedRole?>">

  <?php foreach ($groups as $gName => $items): ?>
    <details class="card mb12" open>
      <summary style="cursor:pointer; display:flex; align-items:center; justify-content:space-between">
        <span><b><?=htmlspecialchars($gName)?></b> — <?=count($items)?> ჩანაწერი</span>
        <span class="row" style="gap:6px">
          <button type="button" class="group-all" data-group="<?=htmlspecialchars($gName)?>">Select All</button>
          <button type="button" class="group-none" data-group="<?=htmlspecialchars($gName)?>">None</button>
        </span>
      </summary>

      <div class="grid grid-auto mb8" data-group="<?=htmlspecialchars($gName)?>">
        <?php foreach ($items as $p): ?>
          <?php $checked = in_array((int)$p['id'], $cur, true) ? 'checked' : ''; ?>
          <label class="card" style="display:block">
            <div class="row" style="align-items:center">
              <input type="checkbox" name="perm_ids[]" value="<?=$p['id']?>" <?=$checked?> class="perm-box"
                data-code="<?=htmlspecialchars($p['code'])?>" data-label="<?=htmlspecialchars($p['label'])?>">
              <div style="flex:1">
                <b><?=htmlspecialchars($p['code'])?></b><br>
                <span style="color:var(--muted)"><?=htmlspecialchars($p['label'])?></span>
              </div>
            </div>
          </label>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; ?>

  <button type="submit">შენახვა</button>
</form>

<script>
  // Text filter across all groups
  const filt = document.getElementById('permFilter');
  const rows = [...document.querySelectorAll('.perm-box')].map(cb => ({
    cb,
    wrap: cb.closest('label'),
    code: (cb.dataset.code||'').toLowerCase(),
    label: (cb.dataset.label||'').toLowerCase(),
    groupEl: cb.closest('[data-group]')
  }));
  filt?.addEventListener('input', () => {
    const s = filt.value.trim().toLowerCase();
    const groupBlocks = [...document.querySelectorAll('[data-group]')];
    groupBlocks.forEach(g => g.style.display = ''); // reset
    rows.forEach(r => {
      const show = !s || r.code.includes(s) || r.label.includes(s);
      r.wrap.style.display = show ? '' : 'none';
    });
    // hide whole group if every child hidden
    groupBlocks.forEach(g => {
      const anyVisible = [...g.querySelectorAll('label')].some(el => el.style.display !== 'none');
      g.parentElement.style.display = anyVisible ? '' : 'none';
    });
  });

  // Group select all/none
  const selectAllBtns = document.querySelectorAll('.group-all');
  const selectNoneBtns = document.querySelectorAll('.group-none');
  selectAllBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      const g = btn.dataset.group;
      document.querySelectorAll(`[data-group="${g}"] .perm-box`).forEach(cb => { cb.checked = true; });
    });
  });
  selectNoneBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      const g = btn.dataset.group;
      document.querySelectorAll(`[data-group="${g}"] .perm-box`).forEach(cb => { cb.checked = false; });
    });
  });
</script>
