<?php
login_required();
if (!can('users.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

/* ---- Helpers ---- */
function email_ok($s){
  // ვუშვებთ local-domain ელფოსტებსაც (მაგ: user@local)
  return (bool)preg_match('/^[^@\s]+@[^@\s]+$/u', trim($s ?? ''));
}
function split_name($full){
  $parts = preg_split('/\s+/', trim((string)$full));
  $first = $parts ? array_shift($parts) : '';
  $last  = $parts ? implode(' ', $parts) : '';
  return [$first,$last];
}
function col_exists(PDO $pdo, string $table, string $col): bool {
  $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  $st->execute([$table, $col]);
  return (bool)$st->fetchColumn();
}
function table_exists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
  $st->execute([$table]);
  return (bool)$st->fetchColumn();
}

$hasDept    = col_exists($pdo, 'users', 'department_id');
$hasManager = col_exists($pdo, 'users', 'manager_id');
$hasDeptTbl = table_exists($pdo, 'departments');

/* Departments catalog (optional) */
$departments = [];
if ($hasDept && $hasDeptTbl) {
  $departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
}

/* ---- Pickers ---- */
$roles = $pdo->query("SELECT id,name FROM roles ORDER BY name")->fetchAll();
$roleOptions = function($currentId) use ($roles){
  $html = '<option value="">— აირჩიე —</option>';
  foreach ($roles as $r) {
    $sel = ((int)$currentId === (int)$r['id']) ? 'selected' : '';
    $html .= '<option value="'.$r['id'].'" '.$sel.'>'.htmlspecialchars($r['name']).'</option>';
  }
  return $html;
};

/* მენეჯერის პიკერი: ყველა აქტიური იუზერი (self გამორიცხულია update-ში) */
$allUsers = $pdo->query("SELECT id, COALESCE(full_name, CONCAT('User#',id)) AS nm FROM users WHERE is_active=1 ORDER BY nm")->fetchAll(PDO::FETCH_ASSOC);
$mgrOptions = function($currentId, $selfId = null) use ($allUsers){
  $html = '<option value="">— არაა მითითებული —</option>';
  foreach ($allUsers as $u) {
    if ($selfId !== null && (int)$u['id'] === (int)$selfId) continue;
    $sel = ($currentId !== null && (int)$currentId === (int)$u['id']) ? 'selected' : '';
    $html .= '<option value="'.$u['id'].'" '.$sel.'>'.htmlspecialchars($u['nm']).'</option>';
  }
  return $html;
};

/* დეპარტამენტის პიკერი: თუ გვაქვს catalog — select; თუ არა — number input (hint-ით) */
function deptSelect(array $departments, $currentId) {
  if ($departments) {
    $html = '<select name="department_id">';
    $html .= '<option value="">— არაა მითითებული —</option>';
    foreach ($departments as $d) {
      $sel = ($currentId !== null && (int)$currentId === (int)$d['id']) ? 'selected' : '';
      $html .= '<option value="'.$d['id'].'" '.$sel.'>'.htmlspecialchars($d['name']).'</option>';
    }
    $html .= '</select>';
    return $html;
  } else {
    // no catalog -> numeric field with hint
    $val = ($currentId !== null && $currentId !== '') ? (int)$currentId : '';
    return '<input name="department_id" type="number" placeholder=" напр. 10" value="'.$val.'" title="თუ დეპარტამენტების კატალოგი არ გაქვს, ჩაწერე რიცხვითი ID.">';
  }
}

/* ---- CREATE ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'create') {
  $first  = trim($_POST['first_name'] ?? '');
  $last   = trim($_POST['last_name'] ?? '');
  $email  = trim($_POST['email'] ?? '');
  $pass   = (string)($_POST['password'] ?? '');
  $role   = (int)($_POST['role_id'] ?? 0);
  $active = isset($_POST['is_active']) ? 1 : 0;

  // ახალი ველები (არსებობის შემთხვევაში)
  $deptId = $hasDept ? (($_POST['department_id'] ?? '') === '' ? null : (int)$_POST['department_id']) : null;
  $mgrId  = $hasManager ? (($_POST['manager_id'] ?? '') === '' ? null : (int)$_POST['manager_id']) : null;

  $errs = [];
  if ($first === '') $errs[] = "სახელი აუცილებელია.";
  if ($last  === '') $errs[] = "გვარი აუცილებელია.";
  if (!email_ok($email)) $errs[] = "ელფოსტის ფორმატი არასწორია.";
  if ($pass === '') $errs[] = "პაროლი აუცილებელია.";
  if ($role <= 0) $errs[] = "როლი აირჩიე.";

  if ($errs) {
    echo "<div class='alert'>".htmlspecialchars(implode(' ', $errs))."</div>";
  } else {
    try {
      $hash = password_hash($pass, PASSWORD_BCRYPT);
      $full = trim($first.' '.$last);

      if ($hasDept && $hasManager) {
        $st = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role_id,is_active,department_id,manager_id) VALUES (?,?,?,?,?,?,?)");
        $st->execute([$full,$email,$hash,$role,$active,$deptId,$mgrId]);
      } elseif ($hasDept) {
        $st = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role_id,is_active,department_id) VALUES (?,?,?,?,?,?)");
        $st->execute([$full,$email,$hash,$role,$active,$deptId]);
      } elseif ($hasManager) {
        $st = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role_id,is_active,manager_id) VALUES (?,?,?,?,?,?)");
        $st->execute([$full,$email,$hash,$role,$active,$mgrId]);
      } else {
        $st = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role_id,is_active) VALUES (?,?,?,?,?)");
        $st->execute([$full,$email,$hash,$role,$active]);
      }

      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>მომხმარებელი შექმნილია.</div>";
    } catch (Throwable $e) {
      $msg = $e->getMessage();
      if (stripos($msg,'duplicate') !== false || stripos($msg,'unique') !== false) {
        $msg = "ეს ელფოსტა უკვე გამოყენებულია.";
      }
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($msg)."</div>";
    }
  }
}

/* ---- TOGGLE ACTIVE ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'toggle' && isset($_POST['uid'])) {
  $uid = (int)$_POST['uid'];
  $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id=?")->execute([$uid]);
  echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>სტატუსი შეიცვალა.</div>";
}

/* ---- RESET PASSWORD ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'resetpw' && isset($_POST['uid'], $_POST['newpass'])) {
  $uid = (int)$_POST['uid'];
  $np  = (string)$_POST['newpass'];
  if ($np !== '') {
    $hash = password_hash($np, PASSWORD_BCRYPT);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$hash,$uid]);
    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>პაროლი განახლდა.</div>";
  } else {
    echo "<div class='alert'>ცარიელი პაროლი დაუშვებელია.</div>";
  }
}

/* ---- UPDATE (edit) ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'update' && isset($_POST['uid'])) {
  $uid    = (int)$_POST['uid'];
  $first  = trim($_POST['first_name'] ?? '');
  $last   = trim($_POST['last_name'] ?? '');
  $email  = trim($_POST['email'] ?? '');
  $role   = (int)($_POST['role_id'] ?? 0);
  $active = isset($_POST['is_active']) ? 1 : 0;

  $deptId = $hasDept ? (($_POST['department_id'] ?? '') === '' ? null : (int)$_POST['department_id']) : null;
  $mgrId  = $hasManager ? (($_POST['manager_id'] ?? '') === '' ? null : (int)$_POST['manager_id']) : null;

  $errs = [];
  if ($first === '') $errs[] = "სახელი აუცილებელია.";
  if ($last  === '') $errs[] = "გვარი აუცილებელია.";
  if (!email_ok($email)) $errs[] = "엘ფოსტის ფორმატი არასწორია.";
  if ($role <= 0) $errs[] = "როლი აირჩიე.";

  if ($hasManager && $mgrId !== null && $mgrId === $uid) {
    $errs[] = "მენეჯერი საკუთარ თავზე ვერ იქნება.";
  }

  if ($errs) {
    echo "<div class='alert'>".htmlspecialchars(implode(' ', $errs))."</div>";
  } else {
    try {
      $full = trim($first.' '.$last);
      if ($hasDept && $hasManager) {
        $st = $pdo->prepare("UPDATE users SET full_name=?, email=?, role_id=?, is_active=?, department_id=?, manager_id=? WHERE id=?");
        $st->execute([$full,$email,$role,$active,$deptId,$mgrId,$uid]);
      } elseif ($hasDept) {
        $st = $pdo->prepare("UPDATE users SET full_name=?, email=?, role_id=?, is_active=?, department_id=? WHERE id=?");
        $st->execute([$full,$email,$role,$active,$deptId,$uid]);
      } elseif ($hasManager) {
        $st = $pdo->prepare("UPDATE users SET full_name=?, email=?, role_id=?, is_active=?, manager_id=? WHERE id=?");
        $st->execute([$full,$email,$role,$active,$mgrId,$uid]);
      } else {
        $st = $pdo->prepare("UPDATE users SET full_name=?, email=?, role_id=?, is_active=? WHERE id=?");
        $st->execute([$full,$email,$role,$active,$uid]);
      }

      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ცვლილებები შენახულია.</div>";
    } catch (Throwable $e) {
      $msg = $e->getMessage();
      if (stripos($msg,'duplicate') !== false || stripos($msg,'unique') !== false) {
        $msg = "ეს ელფოსტა უკვე გამოყენებულია.";
      }
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($msg)."</div>";
    }
  }
}

/* ---- Users list (დეპარტამენტის სახელით თუ კატალოგია) ---- */
$select = "SELECT u.id,u.full_name,u.email,u.is_active,u.created_at,u.role_id,r.name AS role_name";
if ($hasDept)    $select .= ", u.department_id";
if ($hasManager) $select .= ", u.manager_id, m.full_name AS manager_name";
$from = " FROM users u JOIN roles r ON r.id=u.role_id";
if ($hasManager) $from .= " LEFT JOIN users m ON m.id = u.manager_id";
$order = " ORDER BY u.id DESC";
$users = $pdo->query($select.$from.$order)->fetchAll(PDO::FETCH_ASSOC);

/* Dept name map (optional) */
$deptName = [];
if ($departments) {
  foreach ($departments as $d) $deptName[(int)$d['id']] = $d['name'];
}
?>
<h2 class="m0 mb12">მომხმარებლების მართვა</h2>

<div class="card mb12">
  <h3 class="m0 mb8">ახალი მომხმარებელი</h3>
  <form method="post" class="grid grid-3">
    <input type="hidden" name="__action" value="create">
    <div>
      <label>სახელი</label>
      <input name="first_name" required placeholder="ზურა">
    </div>
    <div>
      <label>გვარი</label>
      <input name="last_name" required placeholder="ბოლქვაძე">
    </div>
    <div>
      <label>ელფოსტა</label>
      <input name="email" type="text" required placeholder="user@local">
    </div>
    <div>
      <label>პაროლი</label>
      <input name="password" type="password" required>
    </div>
    <div>
      <label>როლი</label>
      <select name="role_id" required>
        <?= $roleOptions(null) ?>
      </select>
    </div>

    <?php if ($hasDept): ?>
      <div>
        <label>დეპარტამენტი</label>
        <?= deptSelect($departments, null) ?>
      </div>
    <?php endif; ?>

    <?php if ($hasManager): ?>
      <div>
        <label>მენეჯერი</label>
        <select name="manager_id">
          <?= $mgrOptions(null, null) ?>
        </select>
      </div>
    <?php endif; ?>

    <div>
      <label>&nbsp;</label>
      <label style="display:flex; gap:6px; align-items:center">
        <input type="checkbox" name="is_active" checked> აქტიური
      </label>
    </div>
    <div style="align-self:end">
      <button type="submit">შექმნა</button>
    </div>
  </form>
</div>

<div class="card" style="padding:0">
  <table class="table">
    <thead>
      <tr>
        <th>ID</th>
        <th>სახელი/გვარი</th>
        <th>ელფოსტა</th>
        <th>როლი</th>
        <?php if ($hasDept): ?><th>დეპარტ.</th><?php endif; ?>
        <?php if ($hasManager): ?><th>მენეჯერი</th><?php endif; ?>
        <th>სტატუსი</th>
        <th>შეიქმნა</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): list($fn,$ln)=split_name($u['full_name']); ?>
        <tr>
          <td><?= (int)$u['id'] ?></td>
          <td><?= htmlspecialchars($u['full_name']) ?></td>
          <td><?= htmlspecialchars($u['email']) ?></td>
          <td><?= htmlspecialchars($u['role_name']) ?></td>
          <?php if ($hasDept): ?>
            <td>
              <?php
                if (!empty($u['department_id'])) {
                  echo htmlspecialchars($deptName[(int)$u['department_id']] ?? ('#'.(int)$u['department_id']));
                }
              ?>
            </td>
          <?php endif; ?>
          <?php if ($hasManager): ?>
            <td><?= htmlspecialchars($u['manager_name'] ?? '') ?></td>
          <?php endif; ?>
          <td><?= $u['is_active'] ? 'აქტიური' : 'გათიშული' ?></td>
          <td><?= htmlspecialchars($u['created_at']) ?></td>
          <td>
            <form method="post" style="display:inline">
              <input type="hidden" name="__action" value="toggle">
              <input type="hidden" name="uid" value="<?=$u['id']?>">
              <button type="submit"><?= $u['is_active'] ? 'დეაქტივაცია' : 'აქტივაცია' ?></button>
            </form>

            <details style="display:inline-block; margin-left:6px">
              <summary class="btn" style="cursor:pointer">პაროლი</summary>
              <form method="post" style="display:flex; gap:6px; align-items:center; margin-top:6px">
                <input type="hidden" name="__action" value="resetpw">
                <input type="hidden" name="uid" value="<?=$u['id']?>">
                <input name="newpass" placeholder="ახალი პაროლი">
                <button type="submit">შენახვა</button>
              </form>
            </details>

            <details style="display:inline-block; margin-left:6px">
              <summary class="btn" style="cursor:pointer">რედაქტირება</summary>
              <form method="post" class="grid grid-3" style="margin-top:6px; min-width:760px">
                <input type="hidden" name="__action" value="update">
                <input type="hidden" name="uid" value="<?=$u['id']?>">
                <div>
                  <label>სახელი</label>
                  <input name="first_name" value="<?=htmlspecialchars($fn)?>">
                </div>
                <div>
                  <label>გვარი</label>
                  <input name="last_name" value="<?=htmlspecialchars($ln)?>">
                </div>
                <div>
                  <label>ელფოსტა</label>
                  <input name="email" value="<?=htmlspecialchars($u['email'])?>">
                </div>
                <div>
                  <label>როლი</label>
                  <select name="role_id">
                    <?= $roleOptions($u['role_id']) ?>
                  </select>
                </div>

                <?php if ($hasDept): ?>
                  <div>
                    <label>დეპარტამენტი</label>
                    <?= deptSelect($departments, $u['department_id'] ?? null) ?>
                  </div>
                <?php endif; ?>

                <?php if ($hasManager): ?>
                  <div>
                    <label>მენეჯერი</label>
                    <select name="manager_id">
                      <?= $mgrOptions($u['manager_id'] ?? null, $u['id']) ?>
                    </select>
                  </div>
                <?php endif; ?>

                <div>
                  <label>&nbsp;</label>
                  <label style="display:flex; gap:6px; align-items:center">
                    <input type="checkbox" name="is_active" <?= $u['is_active']?'checked':'' ?>> აქტიური
                  </label>
                </div>
                <div style="align-self:end">
                  <button type="submit">შენახვა</button>
                </div>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$users): ?>
        <tr><td colspan="<?= 7 + ($hasDept?1:0) + ($hasManager?1:0) ?>" style="color:#64748b; padding:12px">მომხმარებლები ჯერ არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
