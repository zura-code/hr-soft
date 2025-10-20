<?php
header('Content-Type: text/css; charset=utf-8');
?>
/* ======================================================================
   HR-SOFT • Corporate, Eye-Friendly Theme (refined)
   - One soft green → white field
   - Fixed (always open) sidebar
   - Calm, professional components
   ====================================================================== */

/* -------------------- Palette & Tokens -------------------- */
:root{
  /* Brand */
  --brand-green:  #11B89C;
  --brand-blue:   #0F9DB4;

  /* Base/content whites */
  --bg-0:         #EAF8F2;
  --bg-1:         #F6FBF9;
  --bg-2:         #FAFCFB;

  /* Sidebar */
  --sb-top:       #0E3A3A;
  --sb-mid:       #104A4A;
  --sb-bot:       #136060;

  /* Text & UI */
  --ink:          #0F172A;
  --muted:        #64748B;
  --card:         #FFFFFF;
  --border:       #E6EEF4;

  /* Accents/Status */
  --primary:      #11B5A4;
  --primary-600:  #0CA796;
  --accent:       #38BDF8;
  --ok:           #10B981;
  --warn:         #F59E0B;
  --danger:       #EF4444;

  /* Effects */
  --shadow-card:  0 8px 24px rgba(2,6,23,.10), 0 2px 8px rgba(2,6,23,.05);

  /* Layout */
  --header-h:     64px;
  --sb-w:         240px;
}

/* -------------------- Base Reset -------------------- */
*{ box-sizing:border-box }
html,body{ margin:0 }

/* ==================== ONE, SOFT PAGE BACKGROUND ==================== */
body.bg{
  color:var(--ink);
  font-family:system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial;
  line-height:1.45;
  min-height:100vh;
  background:
    linear-gradient(
      to bottom,
      rgba(17,184,156,.22) 0%,
      rgba(17,184,156,.12) 240px,
      rgba(17,184,156,.06) 520px,
      var(--bg-2) 100%
    );
}

/* -------------------- Header -------------------- */
.header{
  background: linear-gradient(90deg, var(--brand-green) 0%, var(--brand-blue) 100%);
  color:#fff;
  height: var(--header-h);
  padding: 14px 24px;
  display:flex; align-items:center; justify-content:space-between; gap:12px;
  font-size:22px; font-weight:700;
  box-shadow: 0 2px 6px rgba(2,6,23,.10);
  position: relative; z-index: 120;
}
.logo{ color:#fff; text-decoration:none; font-weight:800; letter-spacing:.2px }
.header-right{ display:flex; align-items:center; gap:10px }
.badge{ display:inline-block; padding:3px 8px; border-radius:999px; background:#E6FFFA; color:#0F766E; font-size:12px }
.uname{ opacity:.95 }
.logout{ color:#fff; text-decoration:none }
.logout:hover{ text-decoration:underline }

/* -------------------- Layout Grid -------------------- */
.layout{ display:grid; grid-template-columns: var(--sb-w) 1fr; min-height: calc(100vh - var(--header-h)); }

/* -------------------- Sidebar (fixed, always open) -------------------- */
.sb{
  position: sticky; top:0; height: calc(100vh - var(--header-h));
  width: var(--sb-w);
  color:#E2E8F0;
  background: linear-gradient(to bottom, var(--sb-top) 0%, var(--sb-mid) 40%, var(--sb-bot) 100%);
  border-right:1px solid rgba(255,255,255,.06);
  display:flex; flex-direction:column; justify-content:space-between;
  overflow:hidden;
  z-index:5;
}
.sb .sb-txt{ opacity:1 }
.sb-top{ display:flex; align-items:center; justify-content:space-between; padding:12px 10px 8px 12px; }
.sb-brand{
  font-weight:800; color:#F8FAFC;
  border:1px solid rgba(255,255,255,.12); border-radius:8px; padding:6px 10px; background:rgba(255,255,255,.06);
}
.sb-pin{ display:none !important; }

.sb-nav{ display:flex; flex-direction:column; gap:2px; padding:6px }
.sb-link{
  display:flex; align-items:center; gap:10px; padding:10px 12px;
  color:#CFE5E2; text-decoration:none; border-radius:8px; border-left:3px solid transparent;
  transition: background .12s ease, color .12s ease, border-color .12s ease;
}
.sb-link:hover{ background: rgba(255,255,255,0.08); color:#fff; border-left-color:#94E2D7; }
.sb-link.active{ background: rgba(255,255,255,0.12); color:#fff; border-left-color: var(--accent); }

.sb-icn{ width:20px; height:20px; stroke: currentColor; }
.sb-icn-btn{ width:18px; height:18px; stroke: currentColor; }
.sb-caret{ margin-left:auto; width:18px; height:18px; stroke: currentColor; opacity:.85 }

.sb-group > summary{ list-style:none; cursor:pointer; }
.sb-sub{ padding-left:36px; display:flex; flex-direction:column; gap:2px; margin:6px 0 6px; }
.sb-sublink{
  display:flex; align-items:center; gap:8px; padding:8px 10px; border-radius:8px; color:#CFE5E2; text-decoration:none;
}
.sb-sublink:hover{ background: rgba(255,255,255,0.08); color:#fff; }
.sb-sublink.active{ background: rgba(255,255,255,0.12); color:#fff; border-left:3px solid var(--accent); }

.sb-empty{ padding:8px 12px; color:#CFE5E2 }
.sb-bottom{ padding:12px; }
.sb-user{
  display:flex; align-items:center; gap:10px;
  border:1px solid rgba(255,255,255,.10); border-radius:8px; background:rgba(255,255,255,.06); padding:10px;
}
.sb-avatar{
  width:32px; height:32px; border-radius:6px; background:#1F2937; color:#F8FAFC;
  display:grid; place-items:center; font-weight:700; font-size:14px;
}
.sb-name{ font-weight:600; color:#F1F5F9 }
.sb-role{ color:#CFE5E2; font-size:12px }

/* -------------------- Main -------------------- */
.main{ min-width:0; position:relative; z-index:90; }
.container{ max-width:1200px; margin:16px auto; padding:0 16px }

/* Cards */
.card{
  background: linear-gradient(180deg, rgba(255,255,255,0.98), rgba(255,255,255,0.95));
  border: 1px solid rgba(230,238,244,0.85);
  border-radius: 14px;
  padding: 16px;
  box-shadow: var(--shadow-card);
}

/* -------------------- Forms & Buttons -------------------- */
label{ display:block; font-size:14px; color:var(--muted); margin:8px 0 4px }
input,select,textarea{
  width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:6px; background:#fff;
}
input:focus,select:focus,textarea:focus{
  outline:none; border-color:var(--primary); box-shadow:0 0 0 3px rgba(17,181,164,.15)
}
button,.btn{
  padding:10px 14px; border:0; border-radius:6px; background:var(--primary); color:#fff; cursor:pointer; text-decoration:none;
  transition: filter .12s ease;
}
button:hover,.btn:hover{ background:var(--primary-600); filter: brightness(.98) }
button.danger{ background:var(--danger) }
button.danger:hover{ filter:brightness(.97) }

/* -------------------- Tables -------------------- */
.table{ width:100%; border-collapse:collapse }
.table th,.table td{ padding:12px; border-bottom:1px solid var(--border); text-align:left }
.table thead tr{ background:#F4FBFA; color:#0F766E }
.table tbody tr:nth-child(even){ background:#FAFAFA }

/* -------------------- Dropdown -------------------- */
.dropdown{ position:relative }
.dropdown-menu{
  position:absolute; top:calc(100% + 8px); left:0; min-width:220px;
  background:#fff; border:1px solid var(--border); border-radius:14px; box-shadow: var(--shadow-card); padding:6px; z-index:1000;
}
.dropdown-menu a{ display:block; padding:10px 12px; border-radius:10px; color:var(--ink); text-decoration:none }
.dropdown-menu a:hover{ background:#F1F5F9 }

/* -------------------- Utilities -------------------- */
.row{ display:flex; gap:10px; flex-wrap:wrap }
.col{ flex:1 1 260px }
.grid{ display:grid; gap:10px }
.grid-2{ grid-template-columns:repeat(2,minmax(0,1fr)) }
.grid-3{ grid-template-columns:repeat(3,minmax(0,1fr)) }
.grid-auto{ grid-template-columns:repeat(auto-fill,minmax(260px,1fr)) }
.m0{ margin:0 } .mb8{ margin-bottom:8px } .mb12{ margin-bottom:12px }

/* -------------------- Motion prefs -------------------- */
@media (prefers-reduced-motion: reduce){
  *{ transition:none !important; animation:none !important; }
}

/* -------------------- Mobile -------------------- */
@media (max-width: 920px){
  .layout{ display:block; }
  .main { padding:10px; }
  .container { padding:0; }

  /* sidebar collapses by default on mobile */
  .sb{ position:fixed; z-index:60; top:0; left:0; height:100%; width:280px; transform:translateX(-100%); transition:transform .2s ease; }
  body.sb-pinned .sb{ transform:translateX(0); }

  .card{ border-radius:14px; padding:12px; }
  .row{ display:block; }
  .col{ width:100% !important; flex:none; }

  input[type="text"], input[type="date"], input[type="time"], select, textarea{
    width:100%; font-size:16px; min-height:42px;
  }
  button,.btn{ width:100%; min-height:44px; font-size:16px; }

  .table-responsive{ width:100%; overflow-x:auto; -webkit-overflow-scrolling:touch; }
  .table{ min-width:600px; }
}

/* -------------------- Next Dashboard tokens -------------------- */
:root{
  --next-primary:#22C55E;
  --next-accent:#14B8A6;
  --next-canvas:#F6FAF8;
  --next-surface:#FFFFFF;
  --next-text:#0F172A;
  --next-muted:#64748B;

  --next-ok:#16A34A;
  --next-warn:#F59E0B;
  --next-err:#EF4444;
  --next-info:#0EA5E9;
}

.next-canvas{
  background:var(--next-canvas);
  background:linear-gradient(180deg,#F6FAF8 0%,#FFFFFF 100%);
}
.card.next{
  background:var(--next-surface);
  border-radius:12px;
  padding:16px;
  box-shadow:0 1px 2px rgba(2,6,23,0.03), 0 6px 16px rgba(2,6,23,0.05);
  border:1px solid #eef2f7;
}

/* KPI grid */
.kpis{ display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:12px }
@media (max-width:1100px){ .kpis{ grid-template-columns:repeat(3,1fr) } }
@media (max-width:720px){ .kpis{ grid-template-columns:repeat(2,1fr) } }

.kpi{
  display:flex; flex-direction:column; gap:6px;
  border:1px solid #e8eef5; border-radius:10px; padding:14px; background:#fff;
  min-height:74px;
}
.kpi .kpi-label{ color:var(--next-muted); font-size:12px }
.kpi .kpi-num{ color:var(--next-text); font-size:22px; font-weight:700; line-height:1.1 }
.kpi .kpi-meta{ color:var(--next-muted); font-size:12px }
.kpi.clickable{ cursor:pointer; transition:transform .06s ease, box-shadow .12s ease }
.kpi.clickable:hover{ transform:translateY(-1px); box-shadow:0 8px 18px rgba(2,6,23,.08) }

.row-gap-12{ display:grid; gap:12px }
.grid-2{ display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px }
@media (max-width:920px){ .grid-2{ grid-template-columns:1fr } }

/* Buttons */
.btn-primary{
  background:var(--next-primary); color:#fff; border:1px solid #16a34a;
  padding:8px 12px; border-radius:8px; text-decoration:none; display:inline-block;
}
.btn-primary:hover{ filter:brightness(.98) }
.btn-outline{
  background:#fff; color:var(--ink); border:1px solid var(--border);
  padding:10px 14px; border-radius:6px; text-decoration:none; display:inline-block;
}
.btn-outline:hover{ background:#f8fafc }
.btn-ghost{
  background:transparent; color:var(--next-text); border:1px solid #e2e8f0;
  padding:8px 12px; border-radius:8px; text-decoration:none; display:inline-block;
}
.btn-ghost:hover{ background:#f8fafc }

.btn-chip{
  background:#fff; color:var(--ink); border:1px solid var(--border);
  padding:8px 12px; border-radius:999px; text-decoration:none; display:inline-block;
}
.btn-chip.active{ border-color:#16A34A; box-shadow:0 0 0 3px rgba(34,197,94,.15) }

/* Text utils */
.muted{ color:var(--next-muted) }
.title{ font-size:20px; font-weight:700; color:var(--next-text); margin:0 0 8px }
.subtitle{ font-size:14px; color:var(--next-muted); margin:0 0 12px }

/* -------- HR Archive shared styles -------- */
.pill{ display:inline-block; padding:3px 8px; border-radius:999px; border:1px solid var(--border); font-size:12px; line-height:1 }
.sticky-toolbar{ position:sticky; top:8px; z-index:3 }

/* Chart containers */
.chart-card{
  background:#fff; border:1px solid #e8eef5; border-radius:12px;
  padding:12px; height:360px; box-shadow:var(--shadow-card);
}
.chart-card .legend{ font-size:12px; color:var(--next-muted) }

/* Archive tabs as chips */
.tabs{ display:flex; gap:8px; flex-wrap:wrap; margin:6px 0 12px }
.tabs a{
  display:inline-block; padding:8px 14px; border:1px solid #e2e8f0; border-radius:999px;
  background:#fff; color:var(--next-text); text-decoration:none;
  box-shadow:0 1px 1px rgba(2,6,23,.04);
  transition:background .12s ease, border-color .12s ease, color .12s ease, box-shadow .12s ease;
}
.tabs a:hover{ background:#f8fafc; border-color:#cbd5e1 }
.tabs a.active{
  background:var(--next-primary); border-color:#16A34A; color:#fff;
  box-shadow:0 0 0 3px rgba(34,197,94,.15);
}

/* design.php – add-on */
.pill{ padding:3px 8px; border-radius:999px; border:1px solid var(--border); font-size:12px; display:inline-block }
.chart-card{ background:#fff; border:1px solid #e8eef5; border-radius:12px; padding:12px; height:360px }
.sticky-toolbar{ position:sticky; top:8px; z-index:3 }
