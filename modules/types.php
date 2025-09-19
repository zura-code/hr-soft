<?php
login_required();
if (!can('types.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }
$pdo = db();

/* helpers */
function roles_all(PDO $pdo){ return $pdo->query("SELECT id,name FROM roles ORDER BY name")->fetchAll(); }
function type_row(PDO $pdo, int $id){
  $st = $pdo->prepare("SELECT * FROM request_types WHERE id=?");
  $st->execute([$id]); return $st->fetch() ?: null;
}

/* actions */
if (is_post()) {
  $act = $_POST['__action'] ?? '';
  if ($act==='add_type') {
    $code  = trim($_POST['code'] ?? '');
    $label = trim($_POST['label'] ?? '');
    if ($code && $label) {
      try {
        $pdo->prepare("INSERT INTO request_types (code,label,active,has_comment,has_date_range,has_time_range)
                       VALUES (?,?,1,1,0,0)")->execute([$code,$label]);
        echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ტიპი დამატებულია.</div>";
      } catch(Throwable $e){ echo "<div class='alert'>".$e->getMessage()."</div>"; }
    }
  }
  if ($act==='save_flags') {
    $id = (int)$_POST['type_id'];
    $c  = isset($_POST['has_comment']) ? 1 : 0;
    $d  = isset($_POST['has_date_range']) ? 1 : 0;
    $t  = isset($_POST['has_time_range']) ? 1 : 0;
    $a  = (int)($_POST['active'] ?? 1);
    $pdo->prepare("UPDATE request_types SET has_comment=?, has_date_range=?, has_time_range=?, active=? WHERE id=?")
        ->execute([$c,$d,$t,$a?1:0,$id]);
    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>პარამეტრები შენახულია.</div>";
  }
  if ($act==='save_flow') {
    $id = (int)$_POST['type_id'];
    $role_ids = $_POST['role_id'] ?? []; // by order
    $labels   = $_POST['step_label'] ?? [];
    $pdo->beginTransaction();
    try{
      $pdo->prepare("DELETE FROM request_flows WHERE type_id=?")->execute([$id]);
      $ins = $pdo->prepare("INSERT INTO request_flows (type_id,step_order,approver_role_id,step_label) VALUES (?,?,?,?)");
      $ord=1;
      foreach ($role_ids as $i=>$rid){
        $rid=(int)$rid; if($rid<=0) continue;
        $lab=trim($labels[$i]??''); $ins->execute([$id,$ord,$rid,$lab!==''?$lab:null]); $ord++;
      }
      $pdo->commit();
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ფლოუ შენახულია.</div>";
    } catch(Throwable $e){ $pdo->rollBack(); echo "<div class='alert'>".$e->getMessage()."</div>"; }
  }
}

/* data */
$types = $pdo->query("SELECT * FROM request_types ORDER BY id DESC")->fetchAll();
$roles = roles_all($pdo);
$tid   = isset($_GET['tid']) ? (int)$_GET['tid'] : ((isset($types[0]['id']))?(int)$types[0]['id']:0);
$cur   = $tid ? type_row($pdo,$tid) : null;

$flow = [];
if ($tid) {
  $st = $pdo->prepare("SELECT rf.*, r.name AS role_name FROM request_flows rf JOIN roles r ON r.id=rf.approver_role_id
                       WHERE rf.type_id=? ORDER BY rf.step_order");
  $st->execute([$tid]); $flow = $st->fetchAll();
}
?>
<style>
  .layout{display:grid; grid-template-columns: 280px minmax(0,1fr); gap:14px}
  .side{background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:12px}
  .item{padding:8px 10px; border:1px solid var(--border); border-radius:10px; margin-bottom:8px}
  .item.active{background:#eef2ff; border-color:#c7d2fe}
  .mini{color:var(--muted); font-size:12px}
  .tabs{display:flex; gap:6px; border-bottom:1px solid var(--border); margin-bottom:10px}
  .tab{padding:8px 12px; border:1px solid var(--border); border-bottom:none; border-radius:10px 10px 0 0; background:#f8fafc; cursor:pointer}
  .tab.active{background:#fff}
  .pane{display:none} .pane.active{display:block}
  .row{display:flex; gap:10px; flex-wrap:wrap}
  .col{flex:1 1 240px}
  .tight th,.tight td{padding:8px 10px}
</style>

<h2 class="m0" style="margin-bottom:12px">ტიპის კონსტრუქტორი (ფლაგები + ფლოუ)</h2>

<div class="layout">
  <div class="side">
    <h4 class="m0" style="margin-bottom:8px">ტიპები</h4>
    <?php foreach ($types as $t): ?>
      <a class="item <?= $tid===$t['id']?'active':'' ?>" href="?page=types&tid=<?=$t['id']?>" style="display:block; color:inherit; text-decoration:none">
        <b><?=htmlspecialchars($t['label'])?></b><br>
        <span class="mini"><?=htmlspecialchars($t['code'])?> <?=$t['active']?'':'• inactive'?></span>
      </a>
    <?php endforeach; ?>

    <hr style="border:none;border-top:1px solid var(--border);margin:12px 0">
    <form method="post" class="row">
      <input type="hidden" name="__action" value="add_type">
      <div class="col"><label>კოდი</label><input name="code" placeholder="vacation" required></div>
      <div class="col"><label>სახელი</label><input name="label" placeholder="შვებულება" required></div>
      <div style="flex-basis:100%; text-align:right"><button type="submit">დამატება</button></div>
    </form>
  </div>

  <div class="card">
    <?php if (!$cur): ?>
      <p class="mini">აირჩიე ტიპი მარცხნივ ან დაამატე ახალი.</p>
    <?php else: ?>
      <h3 class="m0" style="margin-bottom:6px">
        <?=htmlspecialchars($cur['label'])?>
        <span class="mini">(<?=htmlspecialchars($cur['code'])?>)</span>
      </h3>

      <div class="tabs">
        <div class="tab active" data-t="opts">Options</div>
        <div class="tab" data-t="flow">Flow</div>
      </div>

      <!-- Options -->
      <div class="pane active" id="pane-opts">
        <form method="post" class="row">
          <input type="hidden" name="__action" value="save_flags">
          <input type="hidden" name="type_id" value="<?=$cur['id']?>">

          <div class="col">
            <label>სტატუსი</label>
            <select name="active">
              <option value="1" <?=$cur['active']?'selected':''?>>აქტიური</option>
              <option value="0" <?=!$cur['active']?'selected':''?>>ინაქტიური</option>
            </select>
          </div>

          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_comment" id="cmt" <?=$cur['has_comment']?'checked':''?>>
            <label for="cmt" style="margin:0">კომენტარი</label>
          </div>

          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_date_range" id="dr" <?=$cur['has_date_range']?'checked':''?>>
            <label for="dr" style="margin:0">კალენდარი (თარიღის დიაპაზონი)</label>
          </div>

          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_time_range" id="tr" <?=$cur['has_time_range']?'checked':''?>>
            <label for="tr" style="margin:0">დროის დიაპაზონი</label>
          </div>

          <div style="flex-basis:100%; text-align:right"><button type="submit">პარამეტრების შენახვა</button></div>
        </form>

        <div class="mini" style="margin-top:8px">
          * Submit ფორმა და Approvals ამ ფლაგებზე მოერგება (კოდის შეცვლის გარეშე).
        </div>
      </div>

      <!-- Flow -->
      <div class="pane" id="pane-flow">
        <form method="post">
          <input type="hidden" name="__action" value="save_flow">
          <input type="hidden" name="type_id" value="<?=$cur['id']?>">
          <?php
            $rows = max(count($flow), 3);
            for ($i=0; $i<$rows; $i++):
              $rid = (int)($flow[$i]['approver_role_id'] ?? 0);
              $lab = (string)($flow[$i]['step_label'] ?? '');
          ?>
          <div class="row" style="margin-bottom:8px">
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
          <div style="text-align:right"><button type="submit">ფლოუს შენახვა</button></div>
        </form>

        <div class="card" style="padding:0; margin-top:10px">
          <table class="table tight">
            <thead><tr><th>#</th><th>Role</th><th>Label</th></tr></thead>
            <tbody>
              <?php foreach ($flow as $s): ?>
                <tr><td><?=$s['step_order']?></td><td><?=htmlspecialchars($s['role_name'])?></td><td><?=htmlspecialchars($s['step_label']??'')?></td></tr>
              <?php endforeach; ?>
              <?php if (!$flow): ?><tr><td colspan="3" class="mini">ნაბიჯები ჯერ არ გაქვს დამატებული.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <script>
        const tabs=[...document.querySelectorAll('.tab')];
        const panes={opts:document.getElementById('pane-opts'),flow:document.getElementById('pane-flow')};
        tabs.forEach(t=>t.addEventListener('click',()=>{tabs.forEach(x=>x.classList.remove('active')); t.classList.add('active');
          Object.values(panes).forEach(p=>p.classList.remove('active')); panes[t.dataset.t]?.classList.add('active');}));
      </script>
    <?php endif; ?>
  </div>
</div>
