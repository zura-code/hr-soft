<?php
login_required();
if (!can('types.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }
$pdo = db();

// helpers
function roles_all(PDO $pdo){ return $pdo->query("SELECT id,name FROM roles ORDER BY name")->fetchAll(); }
function type_row(PDO $pdo, int $id){
  $st = $pdo->prepare("SELECT * FROM request_types WHERE id=?");
  $st->execute([$id]); return $st->fetch() ?: null;
}
function svg($name,$w=16,$h=16,$stroke="#0f172a"){
  $icons=[
    'type'=>'<path d="M4 4h16v16H4z"/><path d="M8 8h8"/>',
    'opts'=>'<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="11" cy="18" r="1.5"/>',
    'flow'=>'<rect x="3" y="3" width="6" height="6"/><rect x="15" y="3" width="6" height="6"/><path d="M9 6h6"/><path d="M6 9v6h6v6H6z"/>',
    'add'=>'<path d="M12 5v14M5 12h14"/>',
    'trash'=>'<path d="M3 6h18"/><path d="M8 6v-2h8v2"/><path d="M6 6ল1 14h10l1-14"/>',
    'warn'=>'<path d="M12 2l10 18H2L12 2z"/><path d="M12 8v5"/><circle cx="12" cy="17" r="1.2"/>'
  ];
  $p = $icons[$name] ?? '';
  return "<svg width='$w' height='$h' viewBox='0 0 24 24' fill='none' stroke='$stroke' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'>$p</svg>";
}
function col_exists(PDO $pdo, string $table, string $col): bool {
  $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");
  $st->execute([$table,$col]); return (bool)$st->fetchColumn();
}

// actions
if ($_SERVER['REQUEST_METHOD']==='POST') {
  $act = $_POST['__action'] ?? '';

  if ($act==='add_type') {
    $code  = trim($_POST['code'] ?? '');
    $label = trim($_POST['label'] ?? '');
    if ($code && $label) {
      try {
        // has_attachment თუ არ არსებობს სვეტად, უბრალოდ არ ჩავწეროთ
        if (col_exists($pdo,'request_types','has_attachment')) {
          $pdo->prepare("INSERT INTO request_types (code,label,active,has_comment,has_date_range,has_time_range,has_attachment)
                         VALUES (?,?,1,1,0,0,0)")->execute([$code,$label]);
        } else {
          $pdo->prepare("INSERT INTO request_types (code,label,active,has_comment,has_date_range,has_time_range)
                         VALUES (?,?,1,1,0,0)")->execute([$code,$label]);
        }
        echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ტიპი დამატებულია.</div>";
      } catch(Throwable $e){ echo "<div class='alert'>".htmlspecialchars($e->getMessage())."</div>"; }
    }
  }

  if ($act==='save_flags') {
    $id = (int)$_POST['type_id'];
    $c  = isset($_POST['has_comment']) ? 1 : 0;
    $d  = isset($_POST['has_date_range']) ? 1 : 0;
    $t  = isset($_POST['has_time_range']) ? 1 : 0;
    $a  = (int)($_POST['active'] ?? 1);

    // ახალი ფლაგი
    $att = isset($_POST['has_attachment']) ? 1 : 0;

    if (col_exists($pdo,'request_types','has_attachment')) {
      $pdo->prepare("UPDATE request_types SET has_comment=?, has_date_range=?, has_time_range=?, has_attachment=?, active=? WHERE id=?")
          ->execute([$c,$d,$t,$att,$a?1:0,$id]);
    } else {
      // ბაზიაში ჯერ არ არის — არ დავაგდოთ შეცდომა
      $pdo->prepare("UPDATE request_types SET has_comment=?, has_date_range=?, has_time_range=?, active=? WHERE id=?")
          ->execute([$c,$d,$t,$a?1:0,$id]);
    }
    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>პარამეტრები შენახულია.</div>";
  }

  if ($act==='save_flow') {
    $id = (int)$_POST['type_id'];
    $roles = $_POST['role_id'] ?? [];
    $labels= $_POST['step_label'] ?? [];
    $pdo->beginTransaction();
    try{
      $pdo->prepare("DELETE FROM request_flows WHERE type_id=?")->execute([$id]);
      $ins=$pdo->prepare("INSERT INTO request_flows (type_id,step_order,approver_role_id,step_label) VALUES (?,?,?,?)");
      $ord=1;
      foreach ($roles as $i=>$rid){
        $rid=(int)$rid; if($rid<=0) continue;
        $lab=trim($labels[$i]??'') ?: null;
        $ins->execute([$id,$ord,$rid,$lab]); $ord++;
      }
      $pdo->commit();
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ფლოუ შენახულია.</div>";
    } catch(Throwable $e){ $pdo->rollBack(); echo "<div class='alert'>".htmlspecialchars($e->getMessage())."</div>"; }
  }

  if ($act==='delete_type') {
    $id = (int)$_POST['type_id'];
    try {
      $st = $pdo->prepare("SELECT COUNT(*) AS c FROM requests WHERE type_id=?");
      $st->execute([$id]); $c = (int)$st->fetchColumn();
      if ($c > 0) {
        echo "<div class='alert' style='background:#fff7ed;border-color:#fed7aa;color:#9a3412'>".svg('warn',18,18,'#9a3412')." ვერ წაშლი: ამ ტიპზე არსებობს $c განცხადება.</div>";
      } else {
        $pdo->prepare("DELETE FROM request_types WHERE id=?")->execute([$id]);
        header("Location: index.php?page=types"); exit;
      }
    } catch (Throwable $e) {
      echo "<div class='alert'>".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

// data
$types = $pdo->query("SELECT * FROM request_types ORDER BY label")->fetchAll();
$roles = roles_all($pdo);
$tid = isset($_GET['tid']) ? (int)$_GET['tid'] : ((isset($types[0]['id']))?(int)$types[0]['id']:0);
$cur = $tid ? type_row($pdo,$tid) : null;

$flow = [];
if ($tid) {
  $st = $pdo->prepare("SELECT rf.*, r.name AS role_name FROM request_flows rf JOIN roles r ON r.id=rf.approver_role_id
                       WHERE rf.type_id=? ORDER BY rf.step_order");
  $st->execute([$tid]); $flow = $st->fetchAll();
}
?>
<style>
  .layout{display:grid; grid-template-columns: 340px minmax(0,1fr); gap:14px}
  .panel{background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:12px}
  .muted{color:var(--muted)}
  .tabs{display:flex; gap:6px; border-bottom:1px solid var(--border); margin-bottom:10px; flex-wrap:wrap}
  .tab{padding:8px 12px; border:1px solid var(--border); border-bottom:none; border-radius:10px 10px 0 0; background:#f8fafc; cursor:pointer; display:flex; align-items:center; gap:6px}
  .tab.active{background:#fff}
  .pane{display:none} .pane.active{display:block}
  .row{display:flex; gap:10px; flex-wrap:wrap}
  .col{flex:1 1 220px}
  .tight th,.tight td{padding:8px 10px}
  .btn-link{background:transparent; color:#0369a1; text-decoration:underline; padding:0; border:0; cursor:pointer}
  .flow-row .btn-link{align-self:center}
</style>

<h2 class="m0" style="margin-bottom:12px"><?=svg('type',20,20)?> ტიპის კონსტრუქტორი</h2>

<div class="layout">
  <!-- LEFT -->
  <div class="panel">
    <h4 class="m0" style="margin-bottom:8px">ტიპის არჩევა</h4>
    <form method="get" class="row" style="align-items:end; margin-bottom:10px">
      <input type="hidden" name="page" value="types">
      <div class="col" style="flex-basis:100%">
        <label>ტიპები</label>
        <select name="tid" onchange="this.form.submit()">
          <?php foreach ($types as $t): ?>
            <option value="<?=$t['id']?>" <?=$tid===$t['id']?'selected':''?>>
              <?=htmlspecialchars($t['label'])?> (<?=htmlspecialchars($t['code'])?>) <?=$t['active']?'':'• inactive'?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>

    <?php if ($cur): ?>
      <form method="post" onsubmit="return confirm('დარწმუნებული ხარ? ტიპი წაიშლება (თუ მასზე არ არის განაცხადები).');" style="margin-bottom:10px; text-align:right">
        <input type="hidden" name="__action" value="delete_type">
        <input type="hidden" name="type_id" value="<?=$cur['id']?>">
        <button class="danger" style="background:#fee2e2;border-color:#fecaca;color:#991b1b"><?=svg('trash',16,16,'#991b1b')?> ტიპის წაშლა</button>
      </form>
    <?php endif; ?>

    <hr style="border:none;border-top:1px solid var(--border);margin:10px 0">

    <details>
      <summary style="cursor:pointer; display:flex; align-items:center; gap:6px"><?=svg('add')?> ახალი ტიპი</summary>
      <div style="margin-top:8px">
        <form method="post" class="row">
          <input type="hidden" name="__action" value="add_type">
          <div class="col"><label>კოდი</label><input name="code" placeholder="vacation" required></div>
          <div class="col"><label>სახელი</label><input name="label" placeholder="შვებულება" required></div>
          <div style="flex-basis:100%; text-align:right"><button type="submit">დამატება</button></div>
        </form>
      </div>
    </details>
  </div>

  <!-- RIGHT -->
  <div class="panel">
    <?php if (!$cur): ?>
      <p class="muted">아이რჩიე ტიპი ან დაამატე ახალი მარცხნივ.</p>
    <?php else: ?>
      <h3 class="m0" style="margin-bottom:6px">
        <?=htmlspecialchars($cur['label'])?> <span class="muted">(<?=htmlspecialchars($cur['code'])?>)</span>
      </h3>

      <div class="tabs">
        <div class="tab active" data-t="opts"><?=svg('opts')?> ზოგადი</div>
        <div class="tab" data-t="flow"><?=svg('flow')?> ფლოუ</div>
      </div>

      <!-- ზოგადი -->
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

          <div class="col" style="flex-basis:100%"></div>

          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_comment" id="opt_comment" <?=$cur['has_comment']?'checked':''?>>
            <label for="opt_comment" style="margin:0"><b>კომენტარი</b> (textarea)</label>
          </div>

          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_date_range" id="opt_dates" <?=$cur['has_date_range']?'checked':''?>>
            <label for="opt_dates" style="margin:0"><b>კალენდარი</b> (თარიღის დიაპაზონი)</label>
          </div>

          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_time_range" id="opt_time" <?=$cur['has_time_range']?'checked':''?>>
            <label for="opt_time" style="margin:0"><b>დრო</b> (საათების დიაპაზონი)</label>
          </div>

          <?php if (col_exists($pdo,'request_types','has_attachment')): ?>
          <div class="col" style="display:flex; align-items:center; gap:8px">
            <input type="checkbox" name="has_attachment" id="opt_attach" <?=$cur['has_attachment']?'checked':''?>>
            <label for="opt_attach" style="margin:0"><b>ფაილის მიმაგრება</b> (multiple upload)</label>
          </div>
          <?php endif; ?>

          <div style="flex-basis:100%; text-align:right; margin-top:6px">
            <button type="submit">პარამეტრების შენახვა</button>
          </div>
        </form>
      </div>

      <!-- ფლოუ -->
      <div class="pane" id="pane-flow">
        <form method="post" id="flowForm">
          <input type="hidden" name="__action" value="save_flow">
          <input type="hidden" name="type_id" value="<?=$cur['id']?>">

          <div id="flowRows">
            <?php foreach ($flow as $i=>$s): ?>
              <div class="row flow-row" style="margin-bottom:8px">
                <div style="width:28px; align-self:center" class="step-no"><b><?=($i+1)?>.</b></div>
                <div class="col">
                  <label>Approver Role</label>
                  <select name="role_id[]">
                    <option value="0">(not set)</option>
                    <?php foreach ($roles as $r): ?>
                      <option value="<?=$r['id']?>" <?=$s['approver_role_id']==$r['id']?'selected':''?>><?=htmlspecialchars($r['name'])?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col">
                  <label>Step Label (optional)</label>
                  <input name="step_label[]" value="<?=htmlspecialchars($s['step_label'] ?? '')?>" placeholder=" напр. Manager Review">
                </div>
                <button type="button" class="btn-link remove-step" title="წაშლა">წაშლა</button>
              </div>
            <?php endforeach; ?>
          </div>

          <template id="flowTemplate">
            <div class="row flow-row" style="margin-bottom:8px">
              <div style="width:28px; align-self:center" class="step-no"><b></b></div>
              <div class="col">
                <label>Approver Role</label>
                <select name="role_id[]">
                  <option value="0">(not set)</option>
                  <?php foreach ($roles as $r): ?>
                    <option value="<?=$r['id']?>"><?=htmlspecialchars($r['name'])?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col">
                <label>Step Label (optional)</label>
                <input name="step_label[]" placeholder=" напр. Manager Review">
              </div>
              <button type="button" class="btn-link remove-step" title="წაშლა">წაშლა</button>
            </div>
          </template>

          <div class="row" style="justify-content:space-between; margin-top:6px">
            <button type="button" id="addStep" class="btn-link"><?=svg('add')?> ნაბიჯის დამატება</button>
            <button type="submit">ფლოუს შენახვა</button>
          </div>
        </form>
      </div>

      <script>
        // Tabs
        (function(){
          const tabs=[...document.querySelectorAll('.tab')];
          const panes={opts:document.getElementById('pane-opts'),flow:document.getElementById('pane-flow')};
          tabs.forEach(t=>t.addEventListener('click',()=>{
            tabs.forEach(x=>x.classList.remove('active')); t.classList.add('active');
            Object.values(panes).forEach(p=>p && p.classList.remove('active'));
            panes[t.dataset.t]?.classList.add('active');
          }));
        })();

        // Flow add/remove + renumber
        (function(){
          const box = document.getElementById('flowRows');
          const tpl = document.getElementById('flowTemplate');
          const add = document.getElementById('addStep');

          function renumber(){
            [...box.querySelectorAll('.flow-row')].forEach((row,i)=>{
              const n = row.querySelector('.step-no b'); if(n) n.textContent = (i+1)+'.';
            });
          }
          box?.addEventListener('click', e=>{
            if (e.target.classList.contains('remove-step')) {
              e.preventDefault(); e.target.closest('.flow-row').remove(); renumber();
            }
          });
          add?.addEventListener('click', ()=>{
            const node = tpl.content.cloneNode(true);
            box.appendChild(node); renumber();
          });
          renumber();
        })();
      </script>
    <?php endif; ?>
  </div>
</div>
