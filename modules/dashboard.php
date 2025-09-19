<?php
$u = current_user();
?>
<h2>მთავარი</h2>
<p>გამარჯობა, <b><?=htmlspecialchars($u['full_name'])?></b>!</p>
<ul>
  <li>ეს დეშბორდი ჩანს მხოლოდ თუ გაქვს <code>view.dashboard</code> უფლება.</li>
  <li>ნავიგაციაში სხვა ბლოკები ჩანს შესაბამისი უფლებების ქონისას.</li>
</ul>
