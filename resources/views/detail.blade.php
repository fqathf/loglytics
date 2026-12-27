@extends('loglytics::layout')
@section('title', 'Exception Detail — Loglytics')

@php
  $backQuery = array_filter([
      'file' => $currentFile,
      'start_date' => $startDate ?? null,
      'end_date' => $endDate ?? null,
      'range_preset' => $rangePreset ?? null,
      'level' => $currentLevel ?? null,
  ], fn ($v) => $v !== null && $v !== '');

  $allSolved = $totalOccurrences > 0 && $openCount === 0;
  $headerBg = $allSolved ? 'var(--success)' : 'var(--danger)';

  $detailLevels = ['ERROR', 'WARNING', 'INFO', 'DEBUG'];
  foreach (array_reverse($availableLevels ?? []) as $availLvl) {
      if (!in_array($availLvl, $detailLevels, true)) {
          array_unshift($detailLevels, $availLvl);
      }
  }
@endphp

@section('content')
<!-- Header -->
<div class="d-flex align-center justify-between mb-3" style="flex-wrap:wrap;gap:1rem">
  <div>
    <h1 class="fw-bold" style="font-size:1.5rem;margin:0">Exception Detail</h1>
    <ul class="breadcrumb">
      <li><a href="{{ route('loglytics.index', $backQuery) }}">Log Viewer</a></li>
      <li>{{ $exceptionShort }}</li>
    </ul>
  </div>
  <a href="{{ route('loglytics.index', $backQuery) }}" class="btn btn-outline btn-sm">
    <i data-feather="arrow-left" style="width:14px;height:14px"></i> Back
  </a>
</div>

<!-- Exception Header -->
<div class="card mb-4" style="background:{{ $headerBg }};border-color:{{ $headerBg }}">
  <div class="card-body text-white">
    <div class="d-flex align-center justify-between" style="flex-wrap:wrap;gap:1rem">
      <div>
        <h4 class="text-white fw-bold" style="margin:0">
          <i data-feather="{{ $allSolved ? 'check-circle' : 'alert-triangle' }}" style="width:18px;height:18px" class="me-1"></i>
          {{ $exceptionShort }}
        </h4>
        <p class="text-white small" style="margin:.25rem 0 0;opacity:.9;word-break:break-all">{{ $exceptionType }}</p>
      </div>
      <div class="d-flex gap-1" style="flex-wrap:wrap">
        <span class="badge badge-lg" style="background:#fff;color:#1e272c">{{ $totalOccurrences }} Total</span>
        <span class="badge badge-lg badge-success">{{ $solvedCount }} Solved</span>
        <span class="badge badge-lg badge-warning">{{ $openCount }} Open</span>
      </div>
    </div>
  </div>
</div>

<!-- Active Filters Notice -->
@if(!empty($startDate) || !empty($endDate) || !empty($currentLevel))
<div class="card mb-3">
  <div class="card-body py-1 d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
    <div class="d-flex align-center gap-1" style="flex-wrap:wrap">
      <span class="small text-muted"><i data-feather="filter" style="width:12px;height:12px"></i> Active Filters:</span>
      @if(!empty($startDate) && !empty($endDate))
      <span class="badge badge-primary">{{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</span>
      @endif
      @if(!empty($currentLevel))
      <span class="badge level-{{ $currentLevel }}">{{ $currentLevel }}</span>
      @endif
    </div>
    <a href="{{ route('loglytics.detail', ['file' => $currentFile, 'exception' => base64_encode($exceptionType)]) }}" class="btn btn-sm btn-outline">
      <i data-feather="x" style="width:12px;height:12px"></i> Clear Filters
    </a>
  </div>
</div>
@endif

<!-- Bulk Action Toolbar -->
<div class="card mb-4" id="bulkToolbar" style="display:none;border-color:var(--primary)">
  <div class="card-body py-1 d-flex align-center justify-between">
    <div><i data-feather="check-square" style="width:16px;height:16px" class="me-1 text-primary"></i><span class="fw-bold text-primary" id="selCount">0</span> <span class="text-muted small">selected</span></div>
    <div class="d-flex gap-1">
      <button type="button" class="btn btn-success btn-sm" id="btnBulkSolved"><i data-feather="check-circle" style="width:13px;height:13px"></i> Set Solved</button>
      <button type="button" class="btn btn-danger btn-sm" id="btnBulkOpen"><i data-feather="alert-circle" style="width:13px;height:13px"></i> Set Open</button>
      <button type="button" class="btn btn-sm btn-outline" id="btnDeselect"><i data-feather="x" style="width:13px;height:13px"></i> Deselect</button>
    </div>
  </div>
</div>

<!-- Level Filter -->
<div class="card mb-3">
  <div class="card-body py-1">
    <div class="d-flex align-center gap-1" style="flex-wrap:wrap">
      <span class="small text-muted me-1"><i data-feather="flag" style="width:12px;height:12px"></i> Level:</span>
      <a href="#" class="level-filter level-all active" data-level="all">ALL</a>
      @foreach($detailLevels as $lvl)
      <a href="#" class="level-filter level-{{ $lvl }}" data-level="{{ $lvl }}">{{ $lvl }}</a>
      @endforeach
    </div>
  </div>
</div>

<!-- Error Table -->
<div class="card">
  <div class="card-header">
    <h5>All Occurrences</h5>
    <span class="small text-muted">File: {{ $currentFile }}</span>
  </div>
  <div class="card-body">
    <div class="table-wrap">
      <table id="tblDetail">
        <thead>
          <tr>
            <th style="width:40px"><input type="checkbox" id="chkAll" aria-label="Select all"></th>
            <th class="text-center" style="width:5%">No</th>
            <th>Datetime</th>
            <th class="text-center">Level</th>
            <th class="text-center">Error Code</th>
            <th class="text-center">Users</th>
            <th>Message</th>
            <th>Location</th>
            <th class="text-center">Occurs</th>
            <th class="text-center">Status</th>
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
  var exB64 = @json(base64_encode($exceptionType));
  var exceptionType = @json($exceptionType);
  var curFile = @json($currentFile);
  var startDate = @json($startDate ?? '');
  var endDate = @json($endDate ?? '');
  var rangePreset = @json($rangePreset ?? '');
  var currentLevel = @json($currentLevel ?? '');
  var detailUrl = @json(route('loglytics.get-detail'));
  var bulkToggleUrl = @json(route('loglytics.bulk-toggle-bug-status'));
  var showUrl = @json(route('loglytics.show'));
  var csrfToken = @json(csrf_token());
  var sel = [];

  var tbl=$('#tblDetail').DataTable({
    ajax:{
      url:detailUrl,
      data:{
        file:curFile,
        exception:exB64,
        start_date:startDate,
        end_date:endDate,
        range_preset:rangePreset,
        level:currentLevel
      }
    },
    columns:[
      {data:null,orderable:false,searchable:false,className:'text-center',width:'40px',render:function(d,t,r){var hashes=r.hashes||[];var c=hashes.some(function(h){return sel.indexOf(h)!==-1});var chk=c?'checked':'';return '<input type="checkbox" class="chk-row" data-hashes="'+escapeHtml(hashes.join(','))+'" '+chk+'>'}},
      {data:'no',className:'text-center',width:'5%'},
      {data:'datetime',render:function(d){return escapeHtml(d||'N/A')}},
      {data:'level',className:'text-center',render:function(d){var lvl=escapeHtml(d||'ERROR');return '<span class="badge level-'+lvl+'">'+lvl+'</span>'}},
      {data:'error_code',className:'text-center',render:function(d){return d?'<code class="text-danger">'+escapeHtml(d)+'</code>':'<span class="text-muted small">-</span>'}},
      {data:'user_names',className:'text-center',render:function(d,t,r){var uc=r.user_count||0;if(uc===0)return '<span class="text-muted small">-</span>';var icon=uc>1?'<i data-feather="users" style="width:11px;height:11px" class="me-1"></i>':'<i data-feather="user" style="width:11px;height:11px" class="me-1"></i>';return '<span class="badge badge-primary" style="font-weight:400" title="'+escapeHtml(d)+'">'+icon+escapeHtml(uc)+' user'+(uc>1?'s':'')+'</span>'}},
      {data:'message',width:'25%',render:function(d){var e=escapeHtml(d||'N/A');return '<div style="max-width:250px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="'+e+'"><span class="small">'+e+'</span></div>'}},
      {data:'file',render:function(d){return '<code class="text-primary">'+escapeHtml(d||'N/A')+'</code>'}},
      {data:'occurrence_count',className:'text-center',render:function(d){return '<span class="badge badge-lg '+(d>1?'badge-warning':'badge-secondary')+'">'+escapeHtml(d)+'x</span>'}},
      {data:'bug_status',className:'text-center',render:function(d,t,r){var cls=d==='solved'?'status-solved':d==='partial'?'badge-warning':'status-open';var lbl=d==='solved'?'SOLVED':d==='partial'?'PARTIAL':'OPEN';var tip='';if(d==='solved'&&r.solved_by)tip='title="By '+escapeHtml(r.solved_by)+(r.solved_at?' at '+escapeHtml(r.solved_at):'')+'"';var hashesStr=(r.hashes||[]).join(',');return '<span class="badge badge-clickable '+cls+'" data-hashes="'+escapeHtml(hashesStr)+'" data-status="'+escapeHtml(d)+'" '+tip+'>'+lbl+'</span>'}},
      {data:null,orderable:false,className:'text-center',render:function(d,t,r){return '<button type="button" class="btn btn-sm btn-outline btn-detail" data-hash="'+escapeHtml(r.hash)+'" data-url="'+escapeHtml(r.action)+'"><i data-feather="eye" style="width:14px;height:14px"></i></button>'}}
    ],
    order:[[2,'desc']],
    drawCallback:function(){feather.replace();updateBulk()},
    language:{emptyTable:"No errors found",zeroRecords:"No matching records",info:"Showing _START_ to _END_ of _TOTAL_",infoEmpty:"Showing 0 to 0 of 0",infoFiltered:"(filtered from _MAX_)",lengthMenu:"Show _MENU_",search:"Search:"}
  });

  // Level filter
  $(document).on('click','.level-filter',function(e){
    e.preventDefault();
    var level=$(this).data('level');
    $('.level-filter').removeClass('active');
    $(this).addClass('active');
    if(level==='all'){
      tbl.column(3).search('').draw();
    }else{
      tbl.column(3).search('^'+level+'$',true,false).draw();
    }
  });

  // Select All
  $('#chkAll').on('change',function(){
    var c=this.checked;
    $('.chk-row').each(function(){
      this.checked=c;
      var h=String($(this).data('hashes')||'').split(',').filter(Boolean);
      if(c){h.forEach(function(x){if(sel.indexOf(x)===-1)sel.push(x)})}
      else{sel=sel.filter(function(x){return h.indexOf(x)===-1})}
    });
    updateBulk();
  });

  // Row checkbox
  $(document).on('change','.chk-row',function(){
    var h=String($(this).data('hashes')||'').split(',').filter(Boolean);
    if(this.checked){h.forEach(function(x){if(sel.indexOf(x)===-1)sel.push(x)})}
    else{sel=sel.filter(function(x){return h.indexOf(x)===-1})}
    updateBulk();
    $('#chkAll').prop('checked',$('.chk-row').length>0&&$('.chk-row').length===$('.chk-row:checked').length);
  });

  function updateBulk(){
    if(sel.length>0){
      $('#bulkToolbar').show();
      $('#selCount').text(sel.length+' occurrence'+(sel.length>1?'s':''));
      feather.replace();
    }else{
      $('#bulkToolbar').hide();
    }
  }

  $('#btnDeselect').on('click',function(){sel=[];$('.chk-row').prop('checked',false);$('#chkAll').prop('checked',false);updateBulk()});
  $('#btnBulkSolved').on('click',function(){submitStatusToggle(sel,'solved')});
  $('#btnBulkOpen').on('click',function(){submitStatusToggle(sel,'open')});

  // Single group badge toggle — partial & open both resolve to solved; solved reverts to open
  $(document).on('click','.badge-clickable',function(){
    var $b=$(this);
    var hashes=String($b.data('hashes')||'').split(',').filter(Boolean);
    var cur=$b.data('status');
    var nw=cur==='solved'?'open':'solved';
    submitStatusToggle(hashes,nw);
  });

  function submitStatusToggle(hashes,status){
    if(!hashes||!hashes.length)return;
    var count=hashes.length;
    Swal.fire({
      title:'Change Status',
      text:'Mark '+count+' occurrence'+(count>1?'s':'')+' as '+status+'?',
      icon:'question',
      input:'textarea',
      inputLabel:'Notes (optional)',
      inputPlaceholder:'Notes...',
      inputAttributes:{maxlength:1000},
      showCancelButton:true,
      confirmButtonColor:status==='solved'?'#22c55e':'#ef4444',
      confirmButtonText:status==='solved'?'Set Solved!':'Set Open!',
      cancelButtonText:'Cancel'
    }).then(function(r){
      if(!r.isConfirmed)return;

      // Chunk into batches of 500 to respect server validation limit
      var chunks=[];
      for(var i=0;i<hashes.length;i+=500){chunks.push(hashes.slice(i,i+500))}

      var sendNext=function(idx){
        if(idx>=chunks.length){
          showToast(count+' occurrence(s) marked as '+status+'.','success');
          location.reload();
          return;
        }
        $.ajax({
          url:bulkToggleUrl,
          method:'POST',
          data:{
            log_hashes:chunks[idx],
            status:status,
            notes:r.value||null,
            exception_type:exceptionType,
            _token:csrfToken
          },
          success:function(res){
            if(res.success){sendNext(idx+1)}
            else{showToast(res.message||'Failed to update status.','error')}
          },
          error:function(xhr){
            var msg=(xhr.responseJSON&&xhr.responseJSON.message)||'Failed to update status.';
            showToast(msg,'error');
          }
        });
      };
      sendNext(0);
    });
  }

  // View Detail Modal
  $(document).on('click','.btn-detail',function(){
    var h=$(this).data('hash');
    var fullUrl=$(this).data('url');
    openModal();
    $('#logDetailModalActions').empty();
    $('#logDetailContent').html('<div class="spinner"></div>');
    $.ajax({
      url:showUrl,
      data:{file:curFile,hash:h},
      success:function(d){
        $('#logDetailContent').html(buildHtml(d));
        var actionsHtml='';
        if(d.raw){
          actionsHtml+='<button type="button" class="btn btn-sm btn-outline" id="btnModalCopyRaw"><i data-feather="copy" style="width:13px;height:13px"></i> Copy Raw</button>';
        }
        if(fullUrl){
          actionsHtml+='<a href="'+escapeHtml(fullUrl)+'" class="btn btn-sm btn-primary"><i data-feather="external-link" style="width:13px;height:13px"></i> Full Page</a>';
        }
        $('#logDetailModalActions').html(actionsHtml);
        $('#btnModalCopyRaw').on('click',function(){
          copyToClipboard(d.raw||'').then(function(){showToast('Copied raw log to clipboard!','success')}).catch(function(){showToast('Failed to copy.','error')});
        });
        feather.replace();
      },
      error:function(xhr){
        var msg=(xhr.responseJSON&&xhr.responseJSON.error)||'Failed to load log details.';
        $('#logDetailContent').html('<div class="alert alert-danger">'+escapeHtml(msg)+'</div>');
      }
    });
  });

  function buildHtml(d){
    function field(label,icon,value,cls){
      return '<div class="detail-field"><div class="detail-label"><i data-feather="'+icon+'" style="width:13px;height:13px"></i> '+label+'</div><div class="detail-value '+(cls||'')+'">'+value+'</div></div>';
    }

    var lvl=escapeHtml(d.level||'ERROR');
    var header='<div class="detail-header">'
      +'<span class="badge level-'+lvl+'" style="font-size:.85rem;padding:.4rem .8rem">'+lvl+'</span>'
      +'<div class="detail-header-meta">'
      +'<span class="detail-header-dt">'+escapeHtml(d.datetime||'N/A')+'</span>'
      +'<span class="detail-header-env">'+escapeHtml(d.environment||'N/A')+'</span>'
      +'</div></div>';

    var info='<div class="detail-grid">'
      +field('Exception','alert-circle','<span class="text-danger fw-bold">'+escapeHtml(d.exception_type||'N/A')+'</span>')
      +(d.error_code?field('Error Code','tag','<code class="text-danger">'+escapeHtml(d.error_code)+'</code>'):'')
      +field('Location','map-pin','<code class="text-primary">'+escapeHtml(d.file||'N/A')+(d.line?':'+escapeHtml(d.line):'')+'</code>')
      +(d.user_id!==null&&d.user_id!==undefined&&d.user_id!==''?field('User','user','<span class="badge badge-primary">'+escapeHtml(d.user_name||'Unknown')+' <span style="opacity:.8">ID: '+escapeHtml(d.user_id)+'</span></span>'):'')
      +'</div>';

    var ctx='';
    if(d.context_method||d.context_url){
      ctx='<div class="detail-section">'
        +'<div class="detail-label"><i data-feather="globe" style="width:13px;height:13px"></i> Request Context</div>'
        +'<code class="detail-context-code">'+escapeHtml((d.context_method||'')+(d.context_method&&d.context_url?' ':'')+(d.context_url||''))+'</code>'
        +'</div>';
    }

    var msg='<div class="detail-section">'
      +'<div class="detail-label"><i data-feather="message-circle" style="width:13px;height:13px"></i> Message</div>'
      +'<pre class="detail-message">'+escapeHtml(d.message||'N/A')+'</pre>'
      +'</div>';

    var statusColor=d.bug_status==='solved'?'success':d.bug_status==='partial'?'warning':'danger';
    var statusLabel=d.bug_status==='solved'?'SOLVED':d.bug_status==='partial'?'PARTIAL':'OPEN';
    var statusHtml='<div class="detail-section">'
      +'<div class="detail-label"><i data-feather="check-square" style="width:13px;height:13px"></i> Bug Status</div>'
      +'<div><span class="badge badge-'+statusColor+'" style="font-size:.8rem;padding:.35rem .7rem">'+statusLabel+'</span></div>'
      +(d.solved_by?'<div class="detail-meta">Solved by '+escapeHtml(d.solved_by)+(d.solved_at?' at '+escapeHtml(d.solved_at):'')+'</div>':'')
      +(d.bug_notes?'<div class="detail-notes">'+escapeHtml(d.bug_notes)+'</div>':'')
      +'</div>';

    var stack='';
    if(d.stacktrace&&d.stacktrace.length){
      stack='<div class="detail-section">'
        +'<div class="detail-label"><i data-feather="layers" style="width:13px;height:13px"></i> Stack Trace <span class="text-muted">('+d.stacktrace.length+' frames)</span></div>'
        +'<div class="stacktrace">';
      d.stacktrace.forEach(function(t){
        stack+='<div class="stacktrace-line"><span class="stacktrace-idx">#'+escapeHtml(t.index)+'</span> '+escapeHtml(t.trace)+'</div>';
      });
      stack+='</div></div>';
    }

    return '<div class="detail-modal">'+header+info+ctx+msg+statusHtml+stack+'</div>';
  }
});
</script>
@endsection
