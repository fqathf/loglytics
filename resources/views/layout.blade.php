<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Loglytics')</title>
    <script>
    (function(){
        try{
            var saved=localStorage.getItem('loglytics-theme');
            var theme=saved||(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');
            document.documentElement.setAttribute('data-theme',theme);
        }catch(e){}
    })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" rel="stylesheet" crossorigin="anonymous">
    <script src="https://cdn.jsdelivr.net/npm/feather-icons@4.29.2/dist/feather.min.js" crossorigin="anonymous"></script>
    <style>
/* ========================================
   Loglytics Pure CSS — Zero Framework Deps
   ======================================== */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#f5f6fa;--surface:#fff;--border:#e2e5ec;--text:#1e272c;--muted:#6b7a8d;
  --primary:#4361ee;--primary-hover:#3a56d4;--danger:#ef4444;--danger-hover:#dc2626;
  --success:#22c55e;--success-hover:#16a34a;--warning:#f59e0b;--info:#06b6d4;
  --radius:8px;--shadow:0 1px 3px rgba(0,0,0,.08);--shadow-lg:0 4px 12px rgba(0,0,0,.12);
  --font:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
  --mono:"SFMono-Regular",Menlo,Monaco,Consolas,monospace;
  --nav-bg:#1e293b;--nav-text:#f1f5f9;
  --card-bg:#fff;--card-header-bg:#f8fafc;--card-border:#e2e5ec;
  --input-bg:#fff;--input-border:#d1d5db;--input-text:#1e272c;
  --table-bg:#fff;--table-stripe:#f9fafb;--table-header-bg:#f1f5f9;
  --code-bg:#f1f5f9;
}
[data-theme="dark"]{
  --bg:#0f172a;--surface:#1e293b;--border:#334155;--text:#e2e8f0;--muted:#94a3b8;
  --nav-bg:#020617;--card-bg:#1e293b;--card-header-bg:#253349;--card-border:#334155;
  --input-bg:#0f172a;--input-border:#475569;--input-text:#e2e8f0;
  --table-bg:#1e293b;--table-stripe:#253349;--table-header-bg:#253349;
  --code-bg:#0f172a;
}
html{font-size:14px}
body{font-family:var(--font);background:var(--bg);color:var(--text);line-height:1.6}
a{color:var(--primary);text-decoration:none}
a:hover{text-decoration:underline}

/* Navbar */
.navbar{background:var(--nav-bg);color:var(--nav-text);padding:.75rem 1.5rem;display:flex;align-items:center;justify-content:space-between}
.navbar-brand{font-weight:700;font-size:1.15rem;color:var(--nav-text);display:flex;align-items:center;gap:.5rem}
.navbar-brand:hover{text-decoration:none;color:var(--nav-text)}

/* Layout */
.container{max-width:1200px;margin:0 auto;padding:1.5rem}
.mb-1{margin-bottom:.5rem}.mb-2{margin-bottom:1rem}.mb-3{margin-bottom:1.5rem}.mb-4{margin-bottom:2rem}
.mt-1{margin-top:.5rem}.mt-2{margin-top:1rem}.mt-3{margin-top:1.5rem}
.me-1{margin-right:.5rem}.me-2{margin-right:1rem}
.p-1{padding:.5rem}.p-2{padding:1rem}.p-3{padding:1.5rem}
.py-1{padding-top:.5rem;padding-bottom:.5rem}.py-2{padding-top:1rem;padding-bottom:1rem}
.px-1{padding-left:.5rem;padding-right:.5rem}.px-2{padding-left:1rem;padding-right:1rem}
.d-flex{display:flex}.d-block{display:block}.d-none{display:none}
.flex-wrap{flex-wrap:wrap}.gap-1{gap:.5rem}.gap-2{gap:1rem}
.align-center{align-items:center}.justify-between{justify-content:space-between}
.text-center{text-align:center}.text-right{text-align:right}
.text-muted{color:var(--muted)}.text-danger{color:var(--danger)}.text-success{color:var(--success)}
.text-warning{color:var(--warning)}.text-info{color:var(--info)}.text-primary{color:var(--primary)}
.text-white{color:#fff}
.fw-bold{font-weight:700}.fw-normal{font-weight:400}
.small{font-size:.85rem}
.mb-0{margin-bottom:0}.mt-0{margin-top:0}

/* Grid */
.row{display:flex;flex-wrap:wrap;margin:0 -.5rem}
.col{flex:1;padding:0 .5rem}
.col-12{width:100%;padding:0 .5rem}
.col-6{width:50%;padding:0 .5rem}
.col-4{width:33.333%;padding:0 .5rem}
.col-3{width:25%;padding:0 .5rem}
@media(max-width:768px){
  .col,.col-3,.col-4,.col-6{width:100%}
}

/* Card */
.card{background:var(--card-bg);border:1px solid var(--card-border);border-radius:var(--radius);box-shadow:var(--shadow);overflow:hidden}
.card-header{background:var(--card-header-bg);padding:1rem 1.25rem;border-bottom:1px solid var(--card-border);display:flex;align-items:center;justify-content:space-between;gap:1rem}
.card-header h5,.card-header h4{font-size:1rem;font-weight:600;margin:0}
.card-body{padding:1.25rem}
.card-body.py-1{padding-top:.5rem;padding-bottom:.5rem}
.card-body.py-2{padding-top:.75rem;padding-bottom:.75rem}

/* Stat Card */
.stat-card .card-body{display:flex;align-items:center;justify-content:space-between}
.stat-card h2{font-size:1.5rem;font-weight:700;margin:0}
.stat-card .stat-label{color:var(--muted);font-size:.85rem;margin:0}
.stat-icon{width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}

/* Table */
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;background:var(--table-bg)}
th,td{padding:.65rem .75rem;text-align:left;border-bottom:1px solid var(--border);font-size:.9rem}
th{background:var(--table-header-bg);font-weight:600;white-space:nowrap}
tr:hover{background:var(--table-stripe)}
td code{background:var(--code-bg);padding:.15rem .4rem;border-radius:4px;font-size:.85rem;font-family:var(--mono)}

/* Buttons */
.btn{display:inline-flex;align-items:center;gap:.35rem;padding:.45rem .9rem;border-radius:6px;font-size:.875rem;font-weight:500;border:1px solid transparent;cursor:pointer;transition:all .15s;font-family:var(--font);white-space:nowrap}
.btn:hover{text-decoration:none;opacity:.9}
.btn-primary{background:var(--primary);color:#fff;border-color:var(--primary)}
.btn-primary:hover{background:var(--primary-hover)}
.btn-danger{background:var(--danger);color:#fff;border-color:var(--danger)}
.btn-danger:hover{background:var(--danger-hover)}
.btn-success{background:var(--success);color:#fff;border-color:var(--success)}
.btn-success:hover{background:var(--success-hover)}
.btn-outline{background:transparent;color:var(--primary);border-color:var(--border)}
.btn-outline:hover{background:var(--primary);color:#fff;border-color:var(--primary)}
.btn-outline-danger{background:transparent;color:var(--danger);border-color:var(--danger)}
.btn-outline-danger:hover{background:var(--danger);color:#fff}
.btn-outline-success{background:transparent;color:var(--success);border-color:var(--success)}
.btn-outline-success:hover{background:var(--success);color:#fff}
.btn-sm{padding:.3rem .65rem;font-size:.8rem}
.btn-group{display:inline-flex;gap:0;flex-wrap:wrap}
.btn-group .btn{border-radius:0}
.btn-group .btn:first-child{border-radius:6px 0 0 6px}
.btn-group .btn:last-child{border-radius:0 6px 6px 0}
.btn-group .btn+.btn{margin-left:-1px}
.btn-group .btn.active{background:var(--primary);color:#fff;border-color:var(--primary);z-index:1}

/* Badge */
.badge{display:inline-flex;align-items:center;padding:.2rem .55rem;border-radius:9999px;font-size:.75rem;font-weight:600;line-height:1.4}
.badge-danger{background:var(--danger);color:#fff}
.badge-success{background:var(--success);color:#fff}
.badge-warning{background:var(--warning);color:#000}
.badge-info{background:var(--info);color:#fff}
.badge-secondary{background:#6b7280;color:#fff}
.badge-primary{background:var(--primary);color:#fff}
.badge-light{background:var(--table-stripe);color:var(--text)}
.badge-lg{padding:.35rem .75rem;font-size:.85rem}
.badge-clickable{cursor:pointer;opacity:1;transition:opacity .15s}
.badge-clickable:hover{opacity:.8}

/* Level badges (all PSR-3 levels) */
.level-EMERGENCY{background:#7f1d1d;color:#fff}
.level-ALERT{background:#991b1b;color:#fff}
.level-CRITICAL{background:#7c3aed;color:#fff}
.level-ERROR{background:var(--danger);color:#fff}
.level-WARNING{background:var(--warning);color:#000}
.level-NOTICE{background:#0284c7;color:#fff}
.level-INFO{background:var(--info);color:#fff}
.level-DEBUG{background:#6b7280;color:#fff}

/* Level filter pills */
.level-filter{display:inline-flex;align-items:center;padding:.28rem .7rem;border-radius:9999px;font-size:.78rem;font-weight:600;color:#fff;cursor:pointer;text-decoration:none;transition:opacity .15s,box-shadow .15s;border:2px solid transparent;opacity:.8}
.level-filter:hover{opacity:1;text-decoration:none}
.level-filter.level-WARNING{color:#000}
.level-filter.level-all{background:var(--muted);color:#fff}
.level-filter.active{opacity:1;box-shadow:0 0 0 2px var(--card-bg),0 0 0 4px var(--primary)}

/* Severity */
.severity-critical{background:var(--danger);color:#fff}
.severity-high{background:#f97316;color:#fff}
.severity-medium{background:var(--warning);color:#000}
.severity-low{background:var(--success);color:#fff}

/* Trend */
.trend-increasing{color:var(--danger)}
.trend-stable{color:var(--muted)}
.trend-decreasing{color:var(--success)}

/* Status */
.status-solved{background:var(--success);color:#fff}
.status-open{background:var(--danger);color:#fff}

/* Forms */
input[type="text"],input[type="search"],select{background:var(--input-bg);border:1px solid var(--input-border);color:var(--input-text);padding:.4rem .7rem;border-radius:6px;font-size:.875rem;font-family:var(--font)}
input[type="text"]:focus,input[type="search"]:focus,select:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 2px rgba(67,97,238,.15)}
.form-label{display:block;font-size:.8rem;color:var(--muted);margin-bottom:.25rem;font-weight:500}

/* Breadcrumb */
.breadcrumb{list-style:none;display:flex;gap:.5rem;font-size:.85rem;padding:0;margin:0}
.breadcrumb li{color:var(--muted)}
.breadcrumb li a{color:var(--primary)}
.breadcrumb li::after{content:"/";margin-left:.5rem;color:var(--muted)}
.breadcrumb li:last-child::after{content:""}

/* Alert */
.alert{padding:.75rem 1rem;border-radius:6px;font-size:.9rem}
.alert-danger{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
[data-theme="dark"] .alert-danger{background:#450a0a;color:#fca5a5;border-color:#7f1d1d}
.alert-success{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
[data-theme="dark"] .alert-success{background:#052e16;color:#86efac;border-color:#166534}
.alert-light{background:var(--table-stripe);color:var(--muted);border:1px solid var(--border)}

/* Modal */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000;align-items:center;justify-content:center}
.modal-overlay.active{display:flex}
.modal{background:var(--card-bg);border-radius:var(--radius);box-shadow:var(--shadow-lg);width:90%;max-width:900px;max-height:85vh;display:flex;flex-direction:column}
.modal-header{padding:1rem 1.25rem;border-bottom:1px solid var(--card-border);display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
.modal-header.bg-danger{background:var(--danger);color:#fff}
.modal-header.bg-danger .modal-title{color:#fff}
.modal-body{padding:1.25rem;overflow-y:auto;flex:1}
.modal-footer{padding:.75rem 1.25rem;border-top:1px solid var(--card-border);display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap}
.btn-close{background:none;border:none;font-size:1.2rem;cursor:pointer;color:inherit;padding:.25rem}
.modal-header.bg-danger .btn-close{color:#fff}

/* Spinner */
.spinner{width:2rem;height:2rem;border:3px solid var(--border);border-top-color:var(--primary);border-radius:50%;animation:spin .6s linear infinite;margin:2rem auto}
@keyframes spin{to{transform:rotate(360deg)}}

/* Stacktrace */
.stacktrace{background:#1e293b;color:#e2e8f0;padding:1rem;border-radius:6px;font-family:var(--mono);font-size:.8rem;max-height:400px;overflow-y:auto}
.stacktrace-line{padding:.25rem 0;border-bottom:1px solid rgba(255,255,255,.08)}
.stacktrace-line:hover{background:rgba(255,255,255,.04)}
.stacktrace-idx{color:#f59e0b;display:inline-block;width:40px}

/* Code */
code{background:var(--code-bg);padding:.15rem .4rem;border-radius:4px;font-family:var(--mono);font-size:.85rem}
pre{background:var(--code-bg);padding:1rem;border-radius:6px;font-family:var(--mono);font-size:.8rem;overflow-x:auto;white-space:pre-wrap;word-wrap:break-word;max-height:300px;overflow-y:auto}

/* Dropdown */
.dropdown{position:relative;display:inline-block}
.dropdown-menu{display:none;position:absolute;right:0;top:100%;background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow-lg);min-width:240px;max-height:340px;overflow-y:auto;z-index:100;padding:.5rem 0;margin-top:.25rem}
.dropdown-menu.show{display:block}
.dropdown-item{display:block;padding:.45rem .9rem;color:var(--text);font-size:.875rem;white-space:nowrap}
.dropdown-item:hover{background:var(--table-stripe);text-decoration:none}
.dropdown-item.active{background:var(--primary);color:#fff}
.dropdown-item .small{display:block;font-size:.75rem;color:var(--muted)}
.dropdown-item.active .small{color:rgba(255,255,255,.8)}

/* Dark mode overrides for SweetAlert2 & Flatpickr */
[data-theme="dark"] .swal2-popup{background:var(--card-bg);color:var(--text);border:1px solid var(--border)}
[data-theme="dark"] .swal2-title,[data-theme="dark"] .swal2-html-container,[data-theme="dark"] .swal2-input-label{color:var(--text)}
[data-theme="dark"] .swal2-textarea,[data-theme="dark"] .swal2-input{background:var(--input-bg);color:var(--input-text);border-color:var(--input-border)}
[data-theme="dark"] .flatpickr-calendar{background:var(--card-bg);border-color:var(--border);box-shadow:var(--shadow-lg)}
[data-theme="dark"] .flatpickr-months .flatpickr-month,[data-theme="dark"] .flatpickr-weekdays,[data-theme="dark"] span.flatpickr-weekday{background:var(--card-header-bg);color:var(--text);fill:var(--text)}
[data-theme="dark"] .flatpickr-day{color:var(--text)}
[data-theme="dark"] .flatpickr-day:hover{background:var(--table-stripe);border-color:var(--border)}
[data-theme="dark"] .flatpickr-day.inRange{background:rgba(67,97,238,.25);border-color:transparent;box-shadow:-5px 0 0 rgba(67,97,238,.25),5px 0 0 rgba(67,97,238,.25)}

/* DataTables */
.dataTables_wrapper{padding-top:.5rem}
.dataTables_wrapper .dataTables_length{float:left;display:flex;align-items:center;gap:.5rem;padding-bottom:.75rem}
.dataTables_wrapper .dataTables_length label{font-size:.85rem;color:var(--muted);margin:0}
.dataTables_wrapper .dataTables_length select{background:var(--input-bg);border:1px solid var(--input-border);color:var(--input-text);padding:.3rem .5rem;border-radius:4px;font-size:.85rem}
.dataTables_wrapper .dataTables_filter{float:right;display:flex;align-items:center;gap:.5rem;padding-bottom:.75rem}
.dataTables_wrapper .dataTables_filter label{font-size:.85rem;color:var(--muted);margin:0}
.dataTables_wrapper .dataTables_filter input{background:var(--input-bg);border:1px solid var(--input-border);color:var(--input-text);padding:.35rem .7rem;border-radius:6px;font-size:.85rem;width:200px}
.dataTables_wrapper .dataTables_filter input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 2px rgba(67,97,238,.15)}
.dataTables_wrapper::after{content:"";display:table;clear:both}

/* Sort indicators */
table.dataTable thead th{cursor:pointer;user-select:none;position:relative;padding-right:1.5rem!important}
table.dataTable thead th.sorting::after{content:"";position:absolute;right:.6rem;top:50%;transform:translateY(-50%);border-left:4px solid transparent;border-right:4px solid transparent;border-top:5px solid var(--border);opacity:.4}
table.dataTable thead th.sorting_asc::after{content:"";position:absolute;right:.6rem;top:50%;transform:translateY(-60%);border-left:4px solid transparent;border-right:4px solid transparent;border-bottom:5px solid var(--primary);border-top:none;opacity:1}
table.dataTable thead th.sorting_desc::after{content:"";position:absolute;right:.6rem;top:50%;transform:translateY(-40%);border-left:4px solid transparent;border-right:4px solid transparent;border-top:5px solid var(--primary);border-bottom:none;opacity:1}
table.dataTable thead th:hover{background:var(--table-stripe)}
table.dataTable thead th.sorting:hover::after{opacity:.7}

/* Pagination */
.dataTables_wrapper .dataTables_paginate{padding-top:1rem;text-align:right;display:flex;justify-content:flex-end;gap:2px;flex-wrap:wrap}
.dataTables_wrapper .dataTables_paginate .paginate_button{display:inline-flex;align-items:center;padding:.35rem .7rem;border:1px solid var(--border);border-radius:4px;color:var(--text);cursor:pointer;font-size:.85rem;transition:all .15s}
.dataTables_wrapper .dataTables_paginate .paginate_button:hover{background:var(--primary);color:#fff;border-color:var(--primary)}
.dataTables_wrapper .dataTables_paginate .paginate_button.current{background:var(--primary);color:#fff;border-color:var(--primary)}
.dataTables_wrapper .dataTables_paginate .paginate_button.disabled{opacity:.35;cursor:default;pointer-events:none}
.dataTables_wrapper .dataTables_info{color:var(--muted);font-size:.85rem;padding-top:.75rem;clear:both}
table.dataTable th,table.dataTable td{vertical-align:middle}

/* Responsive */
@media(max-width:640px){
  .container{padding:1rem}
  .row{flex-direction:column}
  .col,.col-3,.col-4,.col-6,.col-12{width:100%;margin-bottom:.75rem}
  .d-flex{flex-direction:column;gap:.5rem}
  .navbar{padding:.75rem 1rem}
  .modal{width:95%;max-height:90vh}
  .dataTables_wrapper .dataTables_filter{float:none;margin-top:.5rem}
  .dataTables_wrapper .dataTables_filter input{width:100%}
  .dataTables_wrapper .dataTables_length{float:none;margin-bottom:.5rem}
}

/* Theme toggle */
.btn-theme{background:transparent;border:1px solid rgba(255,255,255,.2);color:var(--nav-text);padding:.35rem .6rem;border-radius:6px;cursor:pointer;display:flex;align-items:center}
.btn-theme:hover{border-color:rgba(255,255,255,.4);opacity:.9}

/* Detail Modal */
.detail-modal{display:flex;flex-direction:column;gap:1.25rem}
.detail-header{display:flex;align-items:center;gap:1rem;padding-bottom:.75rem;border-bottom:1px solid var(--border)}
.detail-header-meta{display:flex;flex-direction:column;gap:.15rem}
.detail-header-dt{font-weight:600;font-size:.95rem;color:var(--text)}
.detail-header-env{font-size:.8rem;color:var(--muted)}
.detail-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:.75rem 1.25rem}
.detail-field{display:flex;flex-direction:column;gap:.2rem}
.detail-label{font-size:.75rem;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:.03em;display:flex;align-items:center;gap:.35rem}
.detail-value{font-size:.9rem;color:var(--text);word-break:break-all}
.detail-section{padding-top:.5rem;border-top:1px solid var(--border)}
.detail-context-code{display:block;background:var(--code-bg);padding:.5rem .75rem;border-radius:6px;font-size:.8rem;word-break:break-all}
.detail-message{background:var(--code-bg);padding:.75rem 1rem;border-radius:6px;font-family:var(--mono);font-size:.8rem;white-space:pre-wrap;word-wrap:break-word;margin:0;border:1px solid var(--border)}
.detail-meta{font-size:.8rem;color:var(--muted);margin-top:.35rem}
.detail-notes{margin-top:.5rem;padding:.5rem .75rem;background:var(--table-stripe);border-radius:6px;font-size:.8rem;color:var(--muted);border:1px solid var(--border)}
    </style>
    @yield('stylesheets')
</head>
<body>
    <nav class="navbar">
        <a class="navbar-brand" href="{{ route('loglytics.index') }}">
            <i data-feather="activity" style="width:20px;height:20px"></i> Loglytics
        </a>
        <button class="btn-theme" id="btnTheme" title="Toggle theme" aria-label="Toggle theme">
            <i data-feather="moon" style="width:16px;height:16px" id="themeIcon"></i>
        </button>
    </nav>

    <div class="container">
        @yield('content')
    </div>

    <!-- Shared Modal -->
    <div class="modal-overlay" id="logDetailModal" role="dialog" aria-modal="true" aria-labelledby="logDetailModalTitle">
        <div class="modal">
            <div class="modal-header bg-danger">
                <h5 class="modal-title" id="logDetailModalTitle"><i data-feather="file-text" style="width:18px;height:18px" class="me-1"></i> Log Detail</h5>
                <button class="btn-close" onclick="closeModal()" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body" id="logDetailContent">
                <div class="spinner"></div>
            </div>
            <div class="modal-footer">
                <div class="d-flex gap-1" id="logDetailModalActions"></div>
                <button class="btn btn-outline btn-sm" onclick="closeModal()">Close</button>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js" crossorigin="anonymous"></script>
    <script>
    feather.replace();

    // Theme toggle + live event broadcast for charts
    (function(){
        var current=document.documentElement.getAttribute('data-theme')||'light';
        updateIcon(current);
        document.getElementById('btnTheme').addEventListener('click',function(){
            var c=document.documentElement.getAttribute('data-theme');
            var n=c==='dark'?'light':'dark';
            document.documentElement.setAttribute('data-theme',n);
            try{localStorage.setItem('loglytics-theme',n);}catch(e){}
            updateIcon(n);
            window.dispatchEvent(new CustomEvent('loglytics:theme-changed',{detail:{theme:n}}));
        });
        function updateIcon(t){
            var btn=document.getElementById('btnTheme');
            btn.innerHTML='<i data-feather="'+(t==='dark'?'sun':'moon')+'" style="width:16px;height:16px" id="themeIcon"></i>';
            feather.replace();
        }
    })();

    // Modal helpers
    function openModal(){document.getElementById('logDetailModal').classList.add('active')}
    function closeModal(){document.getElementById('logDetailModal').classList.remove('active')}
    document.getElementById('logDetailModal').addEventListener('click',function(e){if(e.target===this)closeModal()});

    // Global Escape & click-outside handlers for dropdowns & modal
    document.addEventListener('keydown',function(e){
        if(e.key==='Escape'){
            closeModal();
            document.querySelectorAll('.dropdown-menu.show').forEach(function(m){m.classList.remove('show')});
        }
    });
    document.addEventListener('click',function(e){
        if(!e.target.closest('.dropdown')){
            document.querySelectorAll('.dropdown-menu.show').forEach(function(m){m.classList.remove('show')});
        }
    });

    // Clipboard helper with fallback for non-HTTPS origins
    function copyToClipboard(text){
        if(navigator.clipboard&&navigator.clipboard.writeText){
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function(resolve,reject){
            try{
                var ta=document.createElement('textarea');
                ta.value=text;
                ta.style.position='fixed';
                ta.style.opacity='0';
                document.body.appendChild(ta);
                ta.focus();
                ta.select();
                var ok=document.execCommand('copy');
                document.body.removeChild(ta);
                ok?resolve():reject(new Error('Copy command failed'));
            }catch(err){reject(err)}
        });
    }

    // Toast
    function showToast(msg,type){
        var colors={success:'#22c55e',error:'#ef4444',warning:'#f59e0b',info:'#06b6d4'};
        var el=document.createElement('div');
        el.style.cssText='position:fixed;top:1rem;right:1rem;padding:.75rem 1.25rem;border-radius:8px;color:#fff;font-size:.9rem;z-index:9999;box-shadow:0 4px 12px rgba(0,0,0,.15);animation:slideIn .3s ease;max-width:380px';
        el.style.background=colors[type]||colors.info;
        el.textContent=msg;
        document.body.appendChild(el);
        setTimeout(function(){el.style.opacity='0';el.style.transition='opacity .3s';setTimeout(function(){el.remove()},300)},3000);
    }

    function escapeHtml(t){
        if(t===null||t===undefined)return'';
        var d=document.createElement('div');
        d.appendChild(document.createTextNode(String(t)));
        return d.innerHTML;
    }
    </script>
    <style>@keyframes slideIn{from{transform:translateX(100%);opacity:0}to{transform:translateX(0);opacity:1}}</style>
    @yield('scripts')
</body>
</html>
