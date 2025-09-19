<?php
login_required();
if (!can('types.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

/* ----------------------------- Helpers ----------------------------------- */
function roles_all_for_select(PDO $pdo): array {
  $st = $pdo->query("SELECT id,name FROM roles ORDER BY name");
  return $st->fetchAll();
}
function type_by_id(PDO $pdo, int $id): ?array {
  $st = $pdo->prepare("SELECT * FROM request_types WHERE id=?");
  $st->execute([$id]);
  return $st->fetch() ?: null;
}
function input_types(): array {
  return ['date','date_range','time_range','textarea','number','user_picker','select','checkbox'];
}

/* ------------------------------ Actions ---------------------------------- */
$action = $_POST['__action'] ?? null;

if ($action === 'add_type') {
  $code  = trim($_POST['code'] ?? '');
  $label = trim($_POST['label'] ?? '');
  if ($code !== '' && $label !== '') {
    try {
      $st = $pdo->prepare("INSERT INTO request_types (code,label,active) VALUES (?,?,1)");
      $st->execute([$code,$label]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ტიპი დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

if ($action === 'toggle_type') {
  $id = (int)($_POST['id'] ?? 0);
  $active = (int)($_POST['active'] ?? 1);
  $pdo->prepare("UPDATE request_types SET active=? WHERE id=?")->execute([$active ? 1 : 0, $id]);
}

if ($action === 'add_field') {
  $type_id = (int)($_POST['type_id'] ?? 0);
  $field_key = trim($_POST['field_key'] ?? '');
  $label = trim($_POST['field_label'] ?? '');
  $input_type = trim($_POST['input_type'] ?? 'text');
  $required = isset($_POST['required']) ? 1 : 0;
  $order_index = (int)($_POST['order_index'] ?? 1);
  $options_json = null;

  if ($input_type === 'select') {
    $raw = trim($_POST['options'] ?? '');
    $list = array_values(array_filter(array_map('trim', explode("\n",$raw)), fn($s)=>$s!==''));
    $options_json = json_encode(['options'=>$list], JSON_UNESCAPED_UNICODE);
  }

  if ($type_id && $field_key !== '' && $label !== '' && in_array($input_type, input_types(), true)) {
    try {
      $st = $pdo->prepare("INSERT INTO request_type_fields (type_id,field_key,label,input_type,required,options_json,order_index)
                           VALUES (?,?,?,?,?,?,?)");
      $st->execute([$type_id,$field_key,$label,$input_type,$required,$options_json,$order_index]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ველი დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

if ($action === 'delete_field') {
  $fid = (int)($_POST['field_id'] ?? 0);
  $pdo->prepare("DELETE FROM request_type_fields WHERE id=?")->execute([$fid]);
}

if ($action === 'save_flow') {
  $type_id = (int)($_POST['type_id'] ?? 0);
  $role_ids = $_POST['role_id'] ?? []; // array by order
  $labels   = $_POST['step_label'] ?? [];
  if ($type_id) {
    $pdo->beginTransaction();
    try {
      $pdo->prepare("DELETE FROM request_flows WHERE type_id=?")->execute([$type_id]);
      $ins = $pdo->prepare("INSERT INTO request_flows (type_id,step_order,approver_role_id,step_label) VALUES (?,?,?,?)");
      $order = 1;
      foreach ($role_ids as $i => $rid) {
        $rid = (int)$rid;
        if ($rid <= 0) continue;
        $lab = trim($labels[$i] ?? '');
        $ins->execute([$type_id,$order,$rid,$lab!==''?$lab:null]);
        $order++;
      }
      $pdo->commit();
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ფლოუ შენახულია.</div>";
    } catch (Throwable $e) {
      $pdo->rollBack();
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

/* ---- Sanction catalogs (optional) ---------------------------------------- */
$canSanctionCatalog = can('sanctions.manage_catalog');

if ($canSanctionCatalog && $action === 'add_sanction_type') {
  $code = trim($_POST['code'] ?? ''); $label=trim($_POST['label'] ?? '');
  $severity = $_POST['severity'] ?? 'note';
  if ($code && $label) {
    try {
      $pdo->prepare("INSERT INTO sanction_types (code,label,severity) VALUES (?,?,?)")->execute([$code,$label,$severity]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>Sanction Type დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

if ($canSanctionCatalog && $action === 'add_sanction_reason') {
  $code = trim($_POST['code'] ?? ''); $label=trim($_POST['label'] ?? '');
  if ($code && $label) {
    try {
      $pdo->prepare("INSERT INTO sanction_reasons (code,label,active) VALUES (?,?,1)")->execute([$code,$label]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>Sanction Reason დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

if ($canSanctionCatalog && $action === 'toggle_reason') {
  $id=(int)($_POST['id']??0); $active=(int)($_POST['active']??1);
  $pdo->prepare("UPDATE sanction_reasons SET active=? WHERE id=?")->execute([$active?1:0,$id]);
}

/* ------------------------------ Data load -------------------------------- */
$types = $pdo->query("SELECT * FROM request_types ORDER BY id DESC")->fetchAll();
$roles = roles_all_for_select($pdo);

$selected = isset($_GET['tid']) ? (int)$_GET['tid'] : (isset($types[0]['id'])?(int)$types[0]['id']:0);
$curType = $selected ? type_by_id($pdo, $selected) : null;

$fields = [];
$flow   = [];
if ($selected) {
  $st = $pdo->prepare("SELECT * FROM request_type_fields WHERE type_id=? ORDER BY order_index, id");
  $st->execute([$selected]); $fields = $st->fetchAll();

  $sf = $pdo->prepare("SELECT rf.*, r.name AS role_name
                       FROM request_flows rf JOIN roles r ON r.id=rf.approver_role_id
                       WHERE rf.type_id=? ORDER BY rf.step_order");
  $sf->execute([$selected]); $flow = $sf->fetchAll();
}

$sanction_types = $sanction_reasons = [];
if ($canSanctionCatalog) {
  $sanction_types   = $pdo->query("SELECT * FROM sanction_types ORDER BY id")->fetchAll();
  $sanction_reasons = $pdo->query("SELECT * FROM sanction_reasons ORDER BY id")->fetchAll();
}
?>
<style>
  /* Local page styles to avoid touching design.php */
  .layout{display:grid; grid-template-columns: 280px minmax(0,1fr); gap:14px}
  .side{background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:12px}
  .type-item{display:flex; align-items:center; justify-content:space-between; padding:8px 10px; border:1px solid var(--border); border-radius:10px; margin-bottom:8px}
  .type-item.active{background:#eef2ff; border-color:#c7d2fe}
  .muted{color:var(--muted)}
  .tabs{display:flex; gap:6px; border-bottom:1px solid var(--border); margin-bottom:10px; flex-wrap:wrap}
  .tab{padding:8px 12px; border:1px solid var(--border); border-bottom:none; border-radius:10px 10px 0 0; background:#f8fafc; cursor:pointer}
  .tab.active{background:#fff}
  .tabpane{display:none}
  .tabpane.active{display:block}
  .mini{font-size:12px; color:var(--muted)}
  .tight th,.tight td{padding:8px 10px}
  .row{display:flex; gap:10px; flex-wrap:wrap}
  .col{flex:1 1 240px}
  .btn-link{background:transparent; color:#0369a1; text-decoration:underline; padding:0; border:0; cursor:pointer}
</style>

<h2 class="m0" style="margin-bottom:12px">ტიპები • ველები • ფლოუ</h2>

<div class="layout">
  <!-- Sidebar: Types list -->
  <div class="side">
    <h3 class="m0" style="margin-bottom:10px">ტიპების სია</h3>

    <?php foreach ($types as $t): ?>
      <div class="type-item <?= $selected===$t['id']?'active':'' ?>">
        <a href="?page=types&tid=<?=$t['id']?>" style="text-decoration:none; color:inherit">
          <b><?=htmlspecialchars($t['label'])?></b><br>
          <span class="mini"><?=htmlspecialchars($t['code'])?></span>
        </a>
        <form method="post" style="margin:0">
          <input type="hidden" name="__action" value="toggle_type">
          <input type="hidden" name="id" value="<?=$t['id']?>">
          <input type="hidden" name="active" value="<?=$t['active']?0:1?>">
          <button class="btn-link" title="Toggle Active"><?=$t['active']?'Active':'Inactive'?></button>
        </form>
      </div>
    <?php endforeach; ?>

    <hr style="border:none; border-top:1px solid var(--border); margin:12px 0">
    <h4 class="m0" style="margin-bottom:8px">ახლის დამატება</h4>
    <form method="post" class="row">
      <input type="hidden" name="__action" value="add_type">
      <div class="col">
        <label>კოდი</label>
        <input name="code" placeholder="vacation" required>
      </div>
      <div class="col">
        <label>სახელი</label>
        <input name="label" placeholder="შვებულება" required>
      </div>
      <div style="flex-basis:100%; text-align:right">
        <button type="submit">დამატება</button>
      </div>
    </form>
  </div>

  <!-- Main panel -->
  <div class="card">
    <?php if (!$curType): ?>
      <p class="muted">აირჩიე ტიპი მარცხნივიდან ან დაამატე ახალი.</p>
    <?php else: ?>
      <div class="row" style="align-items:center; margin-bottom:6px">
        <div class="col" style="flex:1 1 100%">
          <h3 class="m0"><?=htmlspecialchars($curType['label'])?> <span class="mini">(
            <?=htmlspecialchars($curType['code'])?><?= $curType['active'] ? '' : ' • inactive' ?>
          )</span></h3>
        </div>
      </div>

      <!-- Tabs -->
      <div class="tabs">
        <div class="tab active" data-tab="fields">Fields</div>
        <div class="tab" data-tab="flow">Flow</div>
        <?php if ($canSanctionCatalog): ?>
          <div class="tab" data-tab="catalogs">Sanctions Catalogs</div>
        <?php endif; ?>
      </div>

      <!-- Tab: Fields -->
      <div class="tabpane active" id="tab-fields">
        <form method="post" class="row" style="margin-bottom:10px">
          <input type="hidden" name="__action" value="add_field">
          <input type="hidden" name="type_id" value="<?=$curType['id']?>">
          <div class="col">
            <label>Field Key</label>
            <input name="field_key" placeholder="start_date" required>
          </div>
          <div class="col">
            <label>Label</label>
            <input name="field_label" placeholder="დაწყების თარიღი" required>
          </div>
          <div class="col">
            <label>Input Type</label>
            <select name="input_type" id="it" required>
              <?php foreach (input_types() as $it): ?>
                <option value="<?=$it?>"><?=$it?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col">
            <label>Order</label>
            <input name="order_index" type="number" min="1" value="1">
          </div>
          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="required" id="req">
            <label for="req" style="margin:0">Required</label>
          </div>
          <div class="col" id="optsBox" style="display:none; flex-basis:100%">
            <label>Options (SELECT — თითო სტრიქონზე ერთი)</label>
            <textarea name="options" rows="3" placeholder="reason A&#10;reason B"></textarea>
          </div>
          <div style="flex-basis:100%; text-align:right"><button type="submit">ველის დამატება</button></div>
        </form>

        <div class="card" style="padding:0">
          <table class="table tight">
            <thead>
              <tr><th>#</th><th>key</th><th>label</th><th>type</th><th>req</th><th>options</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($fields as $f): ?>
                <tr>
                  <td><?= (int)$f['order_index'] ?></td>
                  <td><?= htmlspecialchars($f['field_key']) ?></td>
                  <td><?= htmlspecialchars($f['label']) ?></td>
                  <td><?= htmlspecialchars($f['input_type']) ?></td>
                  <td><?= $f['required'] ? '✓' : '' ?></td>
                  <td style="max-width:320px">
                    <?php
                      $opt = $f['options_json'] ? json_decode($f['options_json'], true) : null;
                      if ($opt && isset($opt['options'])) echo htmlspecialchars(implode(', ', $opt['options']));
                    ?>
                  </td>
                  <td>
                    <form method="post" onsubmit="return confirm('წაშლა?')">
                      <input type="hidden" name="__action" value="delete_field">
                      <input type="hidden" name="field_id" value="<?=$f['id']?>">
                      <button class="danger">წაშლა</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$fields): ?>
                <tr><td colspan="7" class="muted">ველები ჯერ არ გაქვს დამატებული.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab: Flow -->
      <div class="tabpane" id="tab-flow">
        <form method="post" class="row">
          <input type="hidden" name="__action" value="save_flow">
          <input type="hidden" name="type_id" value="<?=$curType['id']?>">
          <?php
            $rows = max(count($flow), 3);
            for ($i=0; $i<$rows; $i++):
              $rid = (int)($flow[$i]['approver_role_id'] ?? 0);
              $lab = (string)($flow[$i]['step_label'] ?? '');
          ?>
          <div class="row" style="margin-bottom:8px; flex-basis:100%">
            <div style="width:28px; align-self:center"><b><?=$i+1?>.</b></div>
            <div class="col">
              <label>Approver Role</label>
              <select name="role_id[<?=$i?>]">
                <option value="0">(not set)</option>
                <?php foreach ($roles as $r): ?>
                  <option value="<?=$r['id']?>" <?=$rid===$r['id']?'selected':''?>><?=htmlspecialchars($r['name'])?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col">
              <label>Step Label (optional)</label>
              <input name="step_label[<?=$i?>]" value="<?=htmlspecialchars($lab)?>" placeholder="e.g. Manager Review">
            </div>
          </div>
          <?php endfor; ?>
          <div style="flex-basis:100%; text-align:right"><button type="submit">ფლოუს შენახვა</button></div>
        </form>

        <div class="card" style="padding:0; margin-top:10px">
          <table class="table tight">
            <thead><tr><th>#</th><th>Role</th><th>Label</th></tr></thead>
            <tbody>
              <?php foreach ($flow as $s): ?>
                <tr>
                  <td><?= (int)$s['step_order'] ?></td>
                  <td><?= htmlspecialchars($s['role_name']) ?></td>
                  <td><?= htmlspecialchars($s['step_label'] ?? '') ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$flow): ?>
                <tr><td colspan="3" class="muted">ნაბიჯები ჯერ არ გაქვს დამატებული.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <?php if ($canSanctionCatalog): ?>
      <!-- Tab: Catalogs -->
      <div class="tabpane" id="tab-catalogs">
        <div class="row">
          <div class="col">
            <div class="card">
              <h4 class="m0" style="margin-bottom:8px">Sanction Types</h4>
              <form method="post" class="row" style="align-items:end; margin-bottom:10px">
                <input type="hidden" name="__action" value="add_sanction_type">
                <div class="col">
                  <label>Code</label>
                  <input name="code" placeholder="warning" required>
                </div>
                <div class="col">
                  <label>Label</label>
                  <input name="label" placeholder="გაფრთხილება" required>
                </div>
                <div class="col">
                  <label>Severity</label>
                  <select name="severity">
                    <option value="note">note</option>
                    <option value="warning">warning</option>
                    <option value="reprimand">reprimand</option>
                    <option value="severe">severe</option>
                  </select>
                </div>
                <div><button type="submit">დამატება</button></div>
              </form>

              <div class="card" style="padding:0">
                <table class="table tight">
                  <thead><tr><th>ID</th><th>code</th><th>label</th><th>severity</th></tr></thead>
                  <tbody>
                    <?php foreach ($sanction_types as $st): ?>
                      <tr>
                        <td><?=$st['id']?></td>
                        <td><?=htmlspecialchars($st['code'])?></td>
                        <td><?=htmlspecialchars($st['label'])?></td>
                        <td><?=htmlspecialchars($st['severity'])?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="col">
            <div class="card">
              <h4 class="m0" style="margin-bottom:8px">Sanction Reasons</h4>
              <form method="post" class="row" style="align-items:end; margin-bottom:10px">
                <input type="hidden" name="__action" value="add_sanction_reason">
                <div class="col">
                  <label>Code</label>
                  <input name="code" placeholder="lateness" required>
                </div>
                <div class="col">
                  <label>Label</label>
                  <input name="label" placeholder="დაგვიანება" required>
                </div>
                <div><button type="submit">დამატება</button></div>
              </form>

              <div class="card" style="padding:0">
                <table class="table tight">
                  <thead><tr><th>ID</th><th>code</th><th>label</th><th>active</th><th></th></tr></thead>
                  <tbody>
                    <?php foreach ($sanction_reasons as $sr): ?>
                      <tr>
                        <td><?=$sr['id']?></td>
                        <td><?=htmlspecialchars($sr['code'])?></td>
                        <td><?=htmlspecialchars($sr['label'])?></td>
                        <td><?=$sr['active']?'✓':''?></td>
                        <td>
                          <form method="post">
                            <input type="hidden" name="__action" value="toggle_reason">
                            <input type="hidden" name="id" value="<?=$sr['id']?>">
                            <input type="hidden" name="active" value="<?=$sr['active']?0:1?>">
                            <button type="submit"><?=$sr['active']?'დაინაქტივება':'გააქტიურება'?></button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            </div>
          </div>
        </div>
      </div>
      <?php endif; ?>

    <?php endif; ?>
  </div>
</div>

<script>
  // Tabs (tiny JS)
  const tabs = document.querySelectorAll('.tab');
  const panes = {
    fields: document.getElementById('tab-fields'),
    flow: document.getElementById('tab-flow'),
    catalogs: document.getElementById('tab-catalogs')
  };
  tabs.forEach(t => t.addEventListener('click', () => {
    tabs.forEach(x => x.classList.remove('active'));
    t.classList.add('active');
    Object.values(panes).forEach(p => p && p.classList.remove('active'));
    const id = t.dataset.tab;
    if (panes[id]) panes[id].classList.add('active');
  }));

  // show options box only for select
  const it = document.getElementById('it');
  const box = document.getElementById('optsBox');
  function syncBox(){ if (!it || !box) return; box.style.display = it.value === 'select' ? '' : 'none'; }
  it?.addEventListener('change', syncBox); syncBox();
</script>
