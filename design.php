<?php
header('Content-Type: text/css; charset=utf-8');
?>
:root{
  --bg:#f6f7fb; --primary:#0ea5e9; --ok:#10b981; --danger:#ef4444; --ink:#0f172a; --muted:#64748b; --card:#ffffff; --border:#e2e8f0;
  --radius:14px; --shadow:0 6px 20px rgba(15,23,42,.06);
}
*{box-sizing:border-box}
html,body{margin:0}
body.bg{background:var(--bg); color:var(--ink); font-family:system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial; line-height:1.45}

.header{
  background:var(--primary); color:#fff; padding:12px 16px; display:flex; align-items:center; justify-content:space-between; gap:12px
}
.brand{font-weight:700; letter-spacing:.2px}
.badge{display:inline-block; padding:3px 8px; border-radius:999px; background:#eef2ff; color:#3730a3; font-size:12px}
.right a{color:#fff; text-decoration:none}

.container{max-width:1200px; margin:16px auto; padding:0 16px}
.card{background:var(--card); border:1px solid var(--border); border-radius:var(--radius); padding:16px; box-shadow:var(--shadow)}

/* NAV (responsive, dropdowns) */
nav{
  background:#fff; border-bottom:1px solid var(--border)
}
.nav-inner{max-width:1200px; margin:0 auto; padding:6px 10px; display:flex; gap:8px; flex-wrap:wrap}
a.btn{
  padding:8px 12px; border:1px solid var(--border); border-radius:10px; background:#fff; text-decoration:none; color:var(--ink)
}
a.btn.active{background:var(--primary); color:#fff; border-color:transparent}

/* Dropdown via <details> */
.menu{position:relative}
.menu>summary{
  list-style:none; cursor:pointer; padding:8px 12px; border:1px solid var(--border); border-radius:10px; background:#fff
}
.menu[open]>summary{background:var(--primary); color:#fff; border-color:transparent}
.menu .panel{
  position:absolute; z-index:20; top:calc(100% + 6px); left:0; min-width:220px;
  background:#fff; border:1px solid var(--border); border-radius:12px; box-shadow:var(--shadow); padding:6px
}
.menu .panel a{display:block; padding:8px 10px; border-radius:8px; text-decoration:none; color:var(--ink)}
.menu .panel a:hover{background:#f1f5f9}

/* Mobile hamburger using <details> */
.topnav{background:#fff; border-bottom:1px solid var(--border)}
.topnav details{max-width:1200px; margin:0 auto; padding:6px 10px}
.topnav summary{
  display:none; cursor:pointer; padding:8px 12px; border:1px solid var(--border); border-radius:10px; background:#fff; width:max-content
}
.topnav .stack{display:flex; gap:8px; flex-wrap:wrap}

@media (max-width: 860px){
  .nav-inner{display:none}
  .topnav summary{display:block}
  .topnav[open] .stack{display:flex}
}

/* Forms & tables */
label{display:block; font-size:14px; color:var(--muted); margin:8px 0 4px}
input,select,button,textarea{
  font:inherit
}
input,select,textarea{
  width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:#fff
}
button{
  padding:10px 14px; border:0; border-radius:10px; background:var(--primary); color:#fff; cursor:pointer
}
button.danger{background:var(--danger)}
.alert{background:#fff3f3; border:1px solid #ffd5d5; color:#8b0000; padding:8px 12px; border-radius:10px; margin:10px 0}

/* Table */
.table{width:100%; border-collapse:collapse}
.table th,.table td{padding:10px; border-bottom:1px solid var(--border); text-align:left}
.table thead tr{background:#fafafa}

/* Utilities */
.row{display:flex; gap:10px; flex-wrap:wrap}
.col{flex:1 1 260px}
.grid{display:grid; gap:10px}
.grid-2{grid-template-columns:repeat(2,minmax(0,1fr))}
.grid-3{grid-template-columns:repeat(3,minmax(0,1fr))}
.grid-auto{grid-template-columns:repeat(auto-fill,minmax(260px,1fr))}
.m0{margin:0} .mb8{margin-bottom:8px} .mb12{margin-bottom:12px}
