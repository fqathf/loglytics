@extends('loglytics::layout')
@section('title', 'Dashboard — Loglytics')
@section('stylesheets')
<style>
.preset-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}
.filter-divider{width:1px;height:20px;background:var(--border);margin:0 .25rem}
</style>
@endsection

@php
  $sharedQuery = array_filter([
      'start_date' => $startDate,
      'end_date' => $endDate,
      'range_preset' => $rangePreset,
      'level' => $currentLevel,
  ], fn ($v) => $v !== null && $v !== '');

  $baseLevelFilters = ['CRITICAL', 'ERROR', 'WARNING', 'INFO', 'DEBUG'];
  $presentLevels = array_keys(($statistics['by_level'] ?? collect())->toArray());
  foreach (['EMERGENCY', 'ALERT', 'NOTICE'] as $extraLvl) {
      if (in_array($extraLvl, $presentLevels, true) && !in_array($extraLvl, $baseLevelFilters, true)) {
          array_unshift($baseLevelFilters, $extraLvl);
      }
  }
@endphp

@section('content')
<!-- Header -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:1rem">
  <div>
    <h1 class="fw-bold" style="font-size:1.5rem;margin:0">Log Viewer</h1>
    <span class="small text-muted">Crashlytics-like error tracking</span>
  </div>
  <div class="d-flex gap-1">
    <a href="{{ route('loglytics.export', array_merge(['file' => $currentFile], $sharedQuery)) }}" class="btn btn-outline-success btn-sm">
      <i data-feather="download" style="width:14px;height:14px"></i> Export CSV
    </a>
    <div class="dropdown">
      <button type="button" class="btn btn-primary btn-sm" onclick="this.nextElementSibling.classList.toggle('show')">
        <i data-feather="file-text" style="width:14px;height:14px"></i> {{ $currentFile }}
      </button>
      <div class="dropdown-menu">
        @forelse($logFiles as $file)
        <a class="dropdown-item {{ $file['name'] === $currentFile ? 'active' : '' }}" href="{{ route('loglytics.index', array_merge(['file' => $file['name']], $sharedQuery)) }}">
          {{ $file['name'] }}
          <span class="small">{{ $file['size'] }} - {{ $file['modified'] }}</span>
        </a>
        @empty
        <span class="dropdown-item text-muted">No log files found</span>
        @endforelse
      </div>
    </div>
  </div>
</div>

<!-- Stats -->
<div class="row mb-4" style="margin-bottom:2rem!important">
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-danger">{{ number_format($statistics['total_errors']) }}</h2><p class="stat-label">Total Events</p></div><div class="stat-icon" style="background:rgba(239,68,68,.1)"><i data-feather="bar-chart-2" style="color:var(--danger)"></i></div></div></div></div>
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-warning">{{ number_format($statistics['unique_exceptions']) }}</h2><p class="stat-label">Unique Exceptions</p></div><div class="stat-icon" style="background:rgba(245,158,11,.1)"><i data-feather="alert-triangle" style="color:var(--warning)"></i></div></div></div></div>
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-success">{{ number_format($statistics['bugs_solved'] ?? 0) }}</h2><p class="stat-label">Solved</p></div><div class="stat-icon" style="background:rgba(34,197,94,.1)"><i data-feather="check-circle" style="color:var(--success)"></i></div></div></div></div>
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-info">{{ number_format($statistics['bugs_open'] ?? 0) }}</h2><p class="stat-label">Open</p></div><div class="stat-icon" style="background:rgba(6,182,212,.1)"><i data-feather="alert-octagon" style="color:var(--info)"></i></div></div></div></div>
</div>

<!-- Charts -->
<div class="row mb-4" style="margin-bottom:2rem!important">
  <!-- Crash-free Statistics -->
  <div class="col-6">
    <div class="card">
      <div class="card-header">
        <h5>Crash-free Statistics</h5>
        @php $cfr = $statistics['crash_free_rate'] ?? 100; @endphp
        <span class="badge {{ $cfr >= 99 ? 'badge-success' : ($cfr >= 95 ? 'badge-warning' : 'badge-danger') }} badge-lg">{{ $cfr }}% crash-free</span>
      </div>
      <div class="card-body" style="padding:1rem 1.25rem;height:240px">
        <canvas id="chartCrashFree"></canvas>
      </div>
    </div>
  </div>
  <!-- Event Trends -->
  <div class="col-6">
    <div class="card">
      <div class="card-header">
        <h5>Event Trends</h5>
      </div>
      <div class="card-body" style="padding:1rem 1.25rem;height:240px">
        <canvas id="chartEventTrends"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Filters: Date Range & Level -->
<div class="card mb-4">
  <div class="card-body py-2">
    <form id="dateRangeForm" method="GET" action="{{ route('loglytics.index') }}">
      <input type="hidden" name="file" value="{{ $currentFile }}">
      <input type="hidden" name="start_date" id="startDateInput" value="{{ $startDate ?? '' }}">
      <input type="hidden" name="end_date" id="endDateInput" value="{{ $endDate ?? '' }}">
      <input type="hidden" name="range_preset" id="rangePresetInput" value="{{ $rangePreset ?? '' }}">
      <input type="hidden" name="level" id="levelInput" value="{{ $currentLevel ?? '' }}">

      <div class="d-flex align-center gap-1 mb-2" style="flex-wrap:wrap">
        <span class="small text-muted"><i data-feather="calendar" style="width:12px;height:12px"></i> Range:</span>
        <div class="btn-group">
          @foreach(['1d'=>'1 Day','3d'=>'3 Days','1w'=>'1 Week','1m'=>'1 Month','3m'=>'3 Months','6m'=>'6 Months','all'=>'All'] as $key=>$label)
          <button type="button" class="btn btn-sm btn-outline preset-btn {{ ($rangePreset ?? '') === $key ? 'active' : '' }}" data-preset="{{ $key }}">{{ $label }}</button>
          @endforeach
          <button type="button" class="btn btn-sm btn-outline preset-btn {{ ($rangePreset ?? '') === 'custom' ? 'active' : '' }}" data-preset="custom" id="btnCustomRange"><i data-feather="edit-2" style="width:11px;height:11px"></i> Custom</button>
        </div>
        @if(!empty($startDate) || !empty($endDate) || !empty($currentLevel))
        <a href="{{ route('loglytics.index', ['file' => $currentFile]) }}" class="btn btn-sm btn-outline"><i data-feather="x" style="width:11px;height:11px"></i> Reset</a>
        @endif
        @if(!empty($startDate) && !empty($endDate))
        <span class="badge badge-primary">{{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</span>
        @endif
      </div>

      <div class="d-flex align-center gap-1" style="flex-wrap:wrap">
        <span class="small text-muted"><i data-feather="flag" style="width:12px;height:12px"></i> Level:</span>
        <button type="button" class="level-filter level-all {{ empty($currentLevel) ? 'active' : '' }}" data-level="">ALL</button>
        @foreach($baseLevelFilters as $lvl)
        <button type="button" class="level-filter level-{{ $lvl }} {{ $currentLevel === $lvl ? 'active' : '' }}" data-level="{{ $lvl }}">{{ $lvl }}</button>
        @endforeach
      </div>

      <div id="customRange" class="mt-2" style="display:{{ ($rangePreset ?? '') === 'custom' ? 'block' : 'none' }}">
        <div class="d-flex align-center gap-1" style="flex-wrap:wrap">
          <div>
            <label class="form-label">Select Date Range</label>
            <input type="text" id="customDateRange" placeholder="Pick a date range..." style="width:260px" value="{{ ($rangePreset ?? '') === 'custom' && !empty($startDate) && !empty($endDate) ? $startDate . ' to ' . $endDate : '' }}">
          </div>
          <button type="button" class="btn btn-primary btn-sm" id="btnApplyCustom" style="margin-top:18px"><i data-feather="check" style="width:12px;height:12px"></i> Apply</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Error Summary Table -->
<div class="card">
  <div class="card-header">
    <h5>Error Summary by Exception Type</h5>
    <div class="d-flex gap-1">
      <a href="{{ route('loglytics.download', ['file' => $currentFile]) }}" class="btn btn-sm btn-outline"><i data-feather="download" style="width:13px;height:13px"></i> Download</a>
      @if($currentFile === 'laravel.log')
      <button type="button" class="btn btn-sm btn-outline-danger" id="btnArchive"><i data-feather="archive" style="width:13px;height:13px"></i> Archive</button>
      @endif
    </div>
  </div>
  <div class="card-body">
    <div class="table-wrap">
      <table id="tblSummary">
        <thead>
          <tr>
            <th class="text-center" style="width:5%">No</th>
            <th>Exception Type</th>
            <th class="text-center">Occurrences</th>
            <th class="text-center">Severity</th>
            <th class="text-center">Trend</th>
            <th class="text-center">Solved / Open</th>
            <th>Latest Occurrence</th>
            <th>Latest Message</th>
            <th class="text-center">Action</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
$(document).ready(function(){
  var summaryUrl = @json(route('loglytics.get-summary'));
  var archiveUrl = @json(route('loglytics.archive'));
  var csrfToken = @json(csrf_token());
  var curFile = @json($currentFile);
  var startDate = @json($startDate ?? '');
  var endDate = @json($endDate ?? '');
  var rangePreset = @json($rangePreset ?? '');
  var currentLevel = @json($currentLevel ?? '');

  $('#tblSummary').DataTable({
    ajax:{
      url:summaryUrl,
      data:{file:curFile,start_date:startDate,end_date:endDate,range_preset:rangePreset,level:currentLevel}
    },
    columns:[
      {data:'no',className:'text-center',width:'5%'},
      {data:'exception_short',render:function(d,t,r){return '<span class="badge badge-secondary" title="'+escapeHtml(r.exception_type)+'">'+escapeHtml(d)+'</span>'}},
      {data:'count',className:'text-center',render:function(d){return '<strong>'+escapeHtml(d)+'</strong>'}},
      {data:'severity',className:'text-center',render:function(d){var sev=escapeHtml(d||'low');return '<span class="badge severity-'+sev+'">'+sev.toUpperCase()+'</span>'}},
      {data:'trend',className:'text-center',render:function(d){var tr=escapeHtml(d||'stable');var i=tr==='increasing'?'trending-up':tr==='decreasing'?'trending-down':'minus';return '<span class="trend-'+tr+'"><i data-feather="'+i+'" style="width:16px;height:16px"></i></span>'}},
      {data:null,className:'text-center',render:function(d,t,r){return '<span class="badge" style="background:rgba(34,197,94,.1);color:var(--success)">'+escapeHtml(r.solved_count)+' Solved</span> <span class="badge" style="background:rgba(239,68,68,.1);color:var(--danger)">'+escapeHtml(r.open_count)+' Open</span>'}},
      {data:'latest_occurrence',render:function(d){return escapeHtml(d||'N/A')}},
      {data:'latest_message',render:function(d){return '<span class="small text-muted">'+escapeHtml(d||'N/A')+'</span>'}},
      {data:'action',orderable:false,className:'text-center',render:function(d){return '<a href="'+escapeHtml(d)+'" class="btn btn-sm btn-outline"><i data-feather="eye" style="width:13px;height:13px"></i> Detail</a>'}}
    ],
    order:[[2,'desc']],
    drawCallback:function(){feather.replace()},
    language:{emptyTable:"No errors found",zeroRecords:"No matching records",info:"Showing _START_ to _END_ of _TOTAL_",infoEmpty:"Showing 0 to 0 of 0",infoFiltered:"(filtered from _MAX_)",lengthMenu:"Show _MENU_",search:"Search:"}
  });

  // Charts with dynamic dark/light theme support
  function getChartColors(){
    var isDark=document.documentElement.getAttribute('data-theme')==='dark';
    return {
      gridColor:isDark?'rgba(255,255,255,.08)':'rgba(0,0,0,.06)',
      textColor:isDark?'#94a3b8':'#6b7280'
    };
  }

  var colors=getChartColors();

  // Crash-free Statistics (Line Chart)
  var chartCrashFree=new Chart(document.getElementById('chartCrashFree'),{
    type:'line',
    data:{
      labels:@json($statistics['chart']['crash_free_labels']),
      datasets:[{
        label:'Crash-free %',
        data:@json($statistics['chart']['crash_free_data']),
        borderColor:'#22c55e',
        backgroundColor:'rgba(34,197,94,.1)',
        fill:true,
        tension:.4,
        pointRadius:3,
        pointHoverRadius:6,
        borderWidth:2
      }]
    },
    options:{
      responsive:true,
      maintainAspectRatio:false,
      plugins:{legend:{display:false},tooltip:{callbacks:{label:function(c){return c.parsed.y+'% crash-free'}}}},
      scales:{
        y:{min:0,max:100,ticks:{callback:function(v){return v+'%'},color:colors.textColor,font:{size:11}},grid:{color:colors.gridColor}},
        x:{ticks:{color:colors.textColor,font:{size:11},maxRotation:45},grid:{display:false}}
      }
    }
  });

  // Event Trends (Stacked Column Chart)
  var trendDs=@json($statistics['chart']['trend_datasets']);
  var levelColors={
    EMERGENCY:'#7f1d1d',
    ALERT:'#991b1b',
    CRITICAL:'#7c3aed',
    ERROR:'#ef4444',
    WARNING:'#f59e0b',
    NOTICE:'#0284c7',
    INFO:'#06b6d4',
    DEBUG:'#6b7280'
  };
  var chartEventTrends=new Chart(document.getElementById('chartEventTrends'),{
    type:'bar',
    data:{
      labels:@json($statistics['chart']['trend_labels']),
      datasets:Object.keys(trendDs).map(function(lvl){
        return{label:lvl,data:trendDs[lvl]||[],backgroundColor:levelColors[lvl]||'#6b7280',borderRadius:3,borderSkipped:false};
      })
    },
    options:{
      responsive:true,
      maintainAspectRatio:false,
      plugins:{legend:{position:'bottom',labels:{boxWidth:12,padding:12,font:{size:11},color:colors.textColor}}},
      scales:{
        y:{stacked:true,ticks:{color:colors.textColor,font:{size:11}},grid:{color:colors.gridColor}},
        x:{stacked:true,ticks:{color:colors.textColor,font:{size:11},maxRotation:45},grid:{display:false}}
      }
    }
  });

  window.addEventListener('loglytics:theme-changed',function(){
    var c=getChartColors();
    [chartCrashFree,chartEventTrends].forEach(function(ch){
      ch.options.scales.x.ticks.color=c.textColor;
      ch.options.scales.y.ticks.color=c.textColor;
      ch.options.scales.y.grid.color=c.gridColor;
      if(ch.options.plugins.legend&&ch.options.plugins.legend.labels){
        ch.options.plugins.legend.labels.color=c.textColor;
      }
      ch.update('none');
    });
  });

  $('.preset-btn').on('click',function(){
    var p=$(this).data('preset');
    if(p==='custom'){
      $('#customRange').slideToggle(200);
      $('.preset-btn').removeClass('active');
      $(this).addClass('active');
      $('#rangePresetInput').val('custom');
    } else {
      $('#customRange').slideUp(200);
      $('.preset-btn').removeClass('active');
      $(this).addClass('active');
      $('#rangePresetInput').val(p);
      $('#startDateInput').val('');
      $('#endDateInput').val('');
      $('#dateRangeForm').submit();
    }
  });

  $('.level-filter').on('click',function(){
    var lvl=$(this).data('level');
    $('#levelInput').val(lvl||'');
    $('#dateRangeForm').submit();
  });

  // Flatpickr range picker
  var fp=flatpickr('#customDateRange',{mode:'range',dateFormat:'Y-m-d',allowInput:true});

  $('#btnApplyCustom').on('click',function(){
    var val=fp.selectedDates;
    if(!val||val.length<2){showToast('Please select both start and end dates.','warning');return}
    var s=flatpickr.formatDate(val[0],'Y-m-d');
    var e=flatpickr.formatDate(val[1],'Y-m-d');
    $('#startDateInput').val(s);
    $('#endDateInput').val(e);
    $('#rangePresetInput').val('custom');
    $('#dateRangeForm').submit();
  });

  $('#btnArchive').on('click',function(){
    Swal.fire({
      title:'Archive Log?',
      text:'This will archive the current laravel.log file and start a fresh empty log.',
      icon:'warning',
      showCancelButton:true,
      confirmButtonColor:'#ef4444',
      cancelButtonColor:'#6b7280',
      confirmButtonText:'Yes, Archive!',
      cancelButtonText:'Cancel'
    }).then(function(r){
      if(r.isConfirmed){
        $.ajax({
          url:archiveUrl,
          method:'POST',
          data:{file:curFile,_token:csrfToken},
          success:function(res){
            if(res.success){showToast(res.message,'success');location.reload()}
            else{showToast(res.message||'Failed to archive.','error')}
          },
          error:function(xhr){
            var msg=(xhr.responseJSON&&xhr.responseJSON.message)||'Failed to archive.';
            showToast(msg,'error');
          }
        });
      }
    });
  });
});
</script>
@endsection
