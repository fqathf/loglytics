@extends('loglytics::layout')
@section('title', 'Dashboard')
@section('stylesheets')
<style>
.preset-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}
</style>
@endsection

@section('content')
<!-- Header -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:1rem">
  <div>
    <h1 class="fw-bold" style="font-size:1.5rem;margin:0">Log Viewer</h1>
    <span class="small text-muted">Crashlytics-like error tracking</span>
  </div>
  <div class="d-flex gap-1">
    <a href="{{ route('loglytics.export', array_filter(['file'=>$currentFile,'start_date'=>$startDate,'end_date'=>$endDate,'range_preset'=>$rangePreset])) }}" class="btn btn-outline-success btn-sm">
      <i data-feather="download" style="width:14px;height:14px"></i> Export CSV
    </a>
    <div class="dropdown">
      <button class="btn btn-primary btn-sm" onclick="this.nextElementSibling.classList.toggle('show')">
        <i data-feather="file-text" style="width:14px;height:14px"></i> {{ $currentFile }}
      </button>
      <div class="dropdown-menu">
        @foreach($logFiles as $file)
        <a class="dropdown-item {{ $file['name']===$currentFile?'active':'' }}" href="{{ route('loglytics.index',array_merge(['file'=>$file['name']],array_filter(['start_date'=>$startDate,'end_date'=>$endDate,'range_preset'=>$rangePreset]))) }}">
          {{ $file['name'] }}
          <span class="small">{{ $file['size'] }} - {{ $file['modified'] }}</span>
        </a>
        @endforeach
      </div>
    </div>
  </div>
</div>

<!-- Stats -->
<div class="row mb-4" style="margin-bottom:2.5rem!important">
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-danger">{{ number_format($statistics['total_errors']) }}</h2><p class="stat-label">Event Trends</p></div><div class="stat-icon" style="background:rgba(239,68,68,.1)"><i data-feather="bar-chart-2" style="color:var(--danger)"></i></div></div></div></div>
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-warning">{{ number_format($statistics['unique_exceptions']) }}</h2><p class="stat-label">Unique Exceptions</p></div><div class="stat-icon" style="background:rgba(245,158,11,.1)"><i data-feather="alert-triangle" style="color:var(--warning)"></i></div></div></div></div>
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-success">{{ number_format($statistics['bugs_solved']??0) }}</h2><p class="stat-label">Solved</p></div><div class="stat-icon" style="background:rgba(34,197,94,.1)"><i data-feather="check-circle" style="color:var(--success)"></i></div></div></div></div>
  <div class="col-3"><div class="card stat-card"><div class="card-body"><div><h2 class="text-info">{{ number_format($statistics['bugs_open']??0) }}</h2><p class="stat-label">Open</p></div><div class="stat-icon" style="background:rgba(6,182,212,.1)"><i data-feather="alert-octagon" style="color:var(--info)"></i></div></div></div></div>
</div>

<!-- Charts -->
<div class="row mb-4" style="margin-bottom:2.5rem!important">
  <!-- Crash-free Statistics -->
  <div class="col-6">
    <div class="card">
      <div class="card-header">
        <h5>Crash-free Statistics</h5>
        <span class="badge {{ ($statistics['crash_free_rate']??0) >= 99 ? 'badge-success' : (($statistics['crash_free_rate']??0) >= 95 ? 'badge-warning' : 'badge-danger') }} badge-lg">{{ $statistics['crash_free_rate']??100 }}% crash-free</span>
      </div>
      <div class="card-body" style="padding:1rem 1.25rem">
        <canvas id="chartCrashFree" height="200"></canvas>
      </div>
    </div>
  </div>
  <!-- Event Trends -->
  <div class="col-6">
    <div class="card">
      <div class="card-header">
        <h5>Event Trends</h5>
      </div>
      <div class="card-body" style="padding:1rem 1.25rem">
        <canvas id="chartEventTrends" height="200"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Date Range -->
<div class="card mb-4">
  <div class="card-body py-1">
    <form id="dateRangeForm" method="GET" action="{{ route('loglytics.index') }}">
      <input type="hidden" name="file" value="{{ $currentFile }}">
      <input type="hidden" name="start_date" id="startDateInput" value="{{ $startDate??'' }}">
      <input type="hidden" name="end_date" id="endDateInput" value="{{ $endDate??'' }}">
      <input type="hidden" name="range_preset" id="rangePresetInput" value="{{ $rangePreset??'' }}">
      <div class="d-flex align-center gap-1" style="flex-wrap:wrap">
        <span class="small text-muted"><i data-feather="calendar" style="width:12px;height:12px"></i> Range:</span>
        <div class="btn-group">
          @foreach(['1d'=>'1 Day','3d'=>'3 Days','1w'=>'1 Week','1m'=>'1 Month','3m'=>'3 Months','6m'=>'6 Months','all'=>'All'] as $key=>$label)
          <button type="button" class="btn btn-sm btn-outline preset-btn {{ ($rangePreset??'')===$key?'active':'' }}" data-preset="{{ $key }}">{{ $label }}</button>
          @endforeach
          <button type="button" class="btn btn-sm btn-outline preset-btn {{ ($rangePreset??'')==='custom'?'active':'' }}" data-preset="custom" id="btnCustomRange"><i data-feather="edit-2" style="width:11px;height:11px"></i> Custom</button>
        </div>
        @if(!empty($startDate)||!empty($endDate))
        <a href="{{ route('loglytics.index',['file'=>$currentFile]) }}" class="btn btn-sm btn-outline"><i data-feather="x" style="width:11px;height:11px"></i> Reset</a>
        @endif
        @if(!empty($startDate)&&!empty($endDate))
        <span class="badge badge-primary">{{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</span>
        @endif
      </div>
      <div id="customRange" class="mt-2" style="display:{{ ($rangePreset??'')==='custom'?'block':'none' }}">
        <div class="d-flex align-center gap-1" style="flex-wrap:wrap">
          <div>
            <label class="form-label">Select Date Range</label>
            <input type="text" id="customDateRange" placeholder="Pick a date range..." style="width:260px" value="{{ ($rangePreset??'')==='custom'&& !empty($startDate) && !empty($endDate) ? \Carbon\Carbon::parse($startDate)->format('Y-m-d').' to '.\Carbon\Carbon::parse($endDate)->format('Y-m-d') : '' }}">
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
      <a href="{{ route('loglytics.download',['file'=>$currentFile]) }}" class="btn btn-sm btn-outline"><i data-feather="download" style="width:13px;height:13px"></i> Download</a>
      @if($currentFile==='laravel.log')
      <button class="btn btn-sm btn-outline-danger" id="btnArchive"><i data-feather="archive" style="width:13px;height:13px"></i> Archive</button>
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
  var tbl=$('#tblSummary').DataTable({
    ajax:{url:'{{ route("loglytics.get-summary") }}',data:{file:'{{ $currentFile }}',start_date:'{{ $startDate??"" }}',end_date:'{{ $endDate??"" }}',range_preset:'{{ $rangePreset??"" }}'}},
    columns:[
      {data:'no',className:'text-center',width:'5%'},
      {data:'exception_short',render:function(d,t,r){return '<span class="badge badge-secondary" title="'+escapeHtml(r.exception_type)+'">'+escapeHtml(d)+'</span>'}},
      {data:'count',className:'text-center',render:function(d){return '<strong>'+d+'</strong>'}},
      {data:'severity',className:'text-center',render:function(d){return '<span class="badge severity-'+d+'">'+d.toUpperCase()+'</span>'}},
      {data:'trend',className:'text-center',render:function(d){var i=d==='increasing'?'trending-up':d==='decreasing'?'trending-down':'minus';return '<span class="trend-'+d+'"><i data-feather="'+i+'" style="width:16px;height:16px"></i></span>'}},
      {data:null,className:'text-center',render:function(d,t,r){return '<span class="badge" style="background:rgba(34,197,94,.1);color:var(--success)">'+r.solved_count+' Solved</span> <span class="badge" style="background:rgba(239,68,68,.1);color:var(--danger)">'+r.open_count+' Open</span>'}},
      {data:'latest_occurrence'},
      {data:'latest_message',render:function(d){return '<span class="small text-muted">'+escapeHtml(d||'N/A')+'</span>'}},
      {data:'action',orderable:false,className:'text-center',render:function(d){return '<a href="'+d+'" class="btn btn-sm btn-outline"><i data-feather="eye" style="width:13px;height:13px"></i> Detail</a>'}}
    ],
    order:[[2,'desc']],
    drawCallback:function(){feather.replace()},
    language:{emptyTable:"No errors found",zeroRecords:"No matching records",info:"Showing _START_ to _END_ of _TOTAL_",infoEmpty:"Showing 0 to 0 of 0",infoFiltered:"(filtered from _MAX_)",lengthMenu:"Show _MENU_",search:"Search:"}
  });

  // Charts
  var isDark=document.documentElement.getAttribute('data-theme')==='dark';
  var gridColor=isDark?'rgba(255,255,255,.08)':'rgba(0,0,0,.06)';
  var textColor=isDark?'#94a3b8':'#6b7280';

  // Crash-free Statistics (Line Chart)
  new Chart(document.getElementById('chartCrashFree'),{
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
        y:{min:0,max:100,ticks:{callback:function(v){return v+'%'},color:textColor,font:{size:11}},grid:{color:gridColor}},
        x:{ticks:{color:textColor,font:{size:11},maxRotation:45},grid:{display:false}}
      }
    }
  });

  // Event Trends (Stacked Column Chart)
  var trendDs=@json($statistics['chart']['trend_datasets']);
  var levelColors={ERROR:'#ef4444',WARNING:'#f59e0b',INFO:'#06b6d4',DEBUG:'#6b7280'};
  new Chart(document.getElementById('chartEventTrends'),{
    type:'bar',
    data:{
      labels:@json($statistics['chart']['trend_labels']),
      datasets:['ERROR','WARNING','INFO','DEBUG'].map(function(lvl){
        return{label:lvl,data:trendDs[lvl]||[],backgroundColor:levelColors[lvl],borderRadius:3,borderSkipped:false};
      })
    },
    options:{
      responsive:true,
      maintainAspectRatio:false,
      plugins:{legend:{position:'bottom',labels:{boxWidth:12,padding:12,font:{size:11},color:textColor}}},
      scales:{
        y:{stacked:true,ticks:{color:textColor,font:{size:11}},grid:{color:gridColor}},
        x:{stacked:true,ticks:{color:textColor,font:{size:11},maxRotation:45},grid:{display:false}}
      }
    }
  });

  $('.preset-btn').on('click',function(){
    var p=$(this).data('preset');
    if(p==='custom'){$('#customRange').slideToggle(200);$('.preset-btn').removeClass('active');$(this).addClass('active');$('#rangePresetInput').val('custom')}
    else{$('#customRange').slideUp(200);$('.preset-btn').removeClass('active');$(this).addClass('active');$('#rangePresetInput').val(p);$('#startDateInput').val('');$('#endDateInput').val('');$('#dateRangeForm').submit()}
  });

  // Flatpickr range picker
  var fp=flatpickr('#customDateRange',{mode:'range',dateFormat:'Y-m-d',altInput:true,altFormat:'j F Y',allowInput:true});

  $('#btnApplyCustom').on('click',function(){
    var val=fp.selectedDates;
    if(!val||val.length<2){showToast('Please select both dates.','warning');return}
    var s=$.flatpickr.formatDate(val[0],'Y-m-d');
    var e=$.flatpickr.formatDate(val[1],'Y-m-d');
    $('#startDateInput').val(s);$('#endDateInput').val(e);$('#rangePresetInput').val('custom');$('#dateRangeForm').submit();
  });

  $('#btnArchive').on('click',function(){
    Swal.fire({title:'Archive Log?',text:'This will archive the current log file.',icon:'warning',showCancelButton:true,confirmButtonColor:'#ef4444',cancelButtonColor:'#6b7280',confirmButtonText:'Yes, Archive!',cancelButtonText:'Cancel'}).then(function(r){
      if(r.isConfirmed){$.ajax({url:'{{ route("loglytics.archive") }}',method:'POST',data:{file:'{{ $currentFile }}',_token:'{{ csrf_token() }}'},success:function(res){if(res.success){showToast(res.message,'success');setTimeout(function(){location.reload()},1000)}else{showToast(res.message,'error')}},error:function(){showToast('Failed to archive.','error')}})}
    });
  });
});
</script>
@endsection
