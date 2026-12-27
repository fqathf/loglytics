@extends('loglytics::layout')
@section('title', 'Log Entry Detail — Loglytics')

@php
  $exceptionType = $logDetail['exception_type'] ?? 'Unknown';
  $exceptionShort = class_basename($exceptionType) ?: $exceptionType;
  $isSolved = ($logDetail['bug_status'] ?? 'open') === 'solved';
  $detailRoute = route('loglytics.detail', [
      'file' => $currentFile,
      'exception' => base64_encode($exceptionType),
  ]);
@endphp

@section('content')
<!-- Header -->
<div class="d-flex align-center justify-between mb-3" style="flex-wrap:wrap;gap:1rem">
  <div>
    <h1 class="fw-bold" style="font-size:1.5rem;margin:0">Log Entry Detail</h1>
    <ul class="breadcrumb">
      <li><a href="{{ route('loglytics.index', ['file' => $currentFile]) }}">Log Viewer</a></li>
      <li><a href="{{ $detailRoute }}">{{ $exceptionShort }}</a></li>
      <li>Entry</li>
    </ul>
  </div>
  <div class="d-flex gap-1">
    <button type="button" class="btn btn-sm {{ $isSolved ? 'btn-outline-danger' : 'btn-success' }}" id="btnToggleSingleStatus">
      <i data-feather="{{ $isSolved ? 'rotate-ccw' : 'check-circle' }}" style="width:14px;height:14px"></i>
      {{ $isSolved ? 'Reopen Issue' : 'Mark as Solved' }}
    </button>
    <a href="{{ $detailRoute }}" class="btn btn-outline btn-sm">
      <i data-feather="arrow-left" style="width:14px;height:14px"></i> Back
    </a>
  </div>
</div>

<!-- Basic Info -->
<div class="card mb-4">
  <div class="card-header" style="background:{{ $isSolved ? 'var(--success)' : 'var(--danger)' }};border-color:{{ $isSolved ? 'var(--success)' : 'var(--danger)' }}">
    <h5 class="text-white fw-bold" style="margin:0">
      <i data-feather="{{ $isSolved ? 'check-circle' : 'alert-triangle' }}" style="width:16px;height:16px" class="me-1"></i>
      {{ $exceptionShort }}
    </h5>
  </div>
  <div class="card-body">
    <div class="row mb-2">
      <div class="col-4"><div class="form-label"><i data-feather="clock" style="width:12px;height:12px"></i> Datetime</div><div class="fw-bold">{{ $logDetail['datetime'] }}</div></div>
      <div class="col-4"><div class="form-label"><i data-feather="server" style="width:12px;height:12px"></i> Environment</div><div class="fw-bold">{{ $logDetail['environment'] }}</div></div>
      <div class="col-4"><div class="form-label"><i data-feather="flag" style="width:12px;height:12px"></i> Level</div><div><span class="badge level-{{ $logDetail['level'] }}">{{ $logDetail['level'] }}</span></div></div>
    </div>
    <div class="row mb-2">
      <div class="col-4"><div class="form-label"><i data-feather="alert-circle" style="width:12px;height:12px"></i> Exception Type</div><div class="fw-bold text-danger" style="word-break:break-all">{{ $exceptionType }}</div></div>
      @if(!empty($logDetail['error_code']))
      <div class="col-4"><div class="form-label"><i data-feather="tag" style="width:12px;height:12px"></i> Error Code</div><div><code class="text-danger fw-bold">{{ $logDetail['error_code'] }}</code></div></div>
      @else
      <div class="col-4"><div class="form-label"><i data-feather="hash" style="width:12px;height:12px"></i> Exception Code</div><div class="fw-bold">{{ $logDetail['exception_code'] ?? 'N/A' }}</div></div>
      @endif
      @if(isset($logDetail['user_id']) && $logDetail['user_id'] !== '')
      <div class="col-4"><div class="form-label"><i data-feather="user" style="width:12px;height:12px"></i> User</div><div><span class="badge badge-primary">{{ $logDetail['user_name'] ?? 'Unknown' }} (ID: {{ $logDetail['user_id'] }})</span></div></div>
      @endif
      <div class="col-4"><div class="form-label"><i data-feather="check-square" style="width:12px;height:12px"></i> Status</div><div>
        @if($isSolved)
          <span class="badge badge-success">SOLVED</span>
          @if(!empty($logDetail['solved_by']))<div class="small text-muted mt-1">Solved by {{ $logDetail['solved_by'] }} at {{ $logDetail['solved_at'] ?? '-' }}</div>@endif
          @if(!empty($logDetail['bug_notes']))<div class="alert alert-light small mt-1">{{ $logDetail['bug_notes'] }}</div>@endif
        @else
          <span class="badge badge-danger">OPEN</span>
        @endif
      </div></div>
    </div>
    <div class="mb-2"><div class="form-label"><i data-feather="map-pin" style="width:12px;height:12px"></i> Location</div><div><code class="text-primary">{{ $logDetail['file'] ?? 'N/A' }}{{ !empty($logDetail['line']) ? ':' . $logDetail['line'] : '' }}</code></div></div>
    @if(!empty($logDetail['context_url']) || !empty($logDetail['context_method']))
    <div class="mb-2"><div class="form-label"><i data-feather="globe" style="width:12px;height:12px"></i> Request Context</div><div><code class="text-info">{{ trim(($logDetail['context_method'] ?? '') . ' ' . ($logDetail['context_url'] ?? '')) }}</code></div></div>
    @endif
    <div class="mb-0"><div class="form-label"><i data-feather="message-circle" style="width:12px;height:12px"></i> Message</div><div class="alert alert-danger mb-0" style="word-break:break-word">{{ $logDetail['message'] }}</div></div>
  </div>
</div>

<!-- Stack Trace -->
@if(!empty($logDetail['stacktrace']))
<div class="card mb-4">
  <div class="card-header">
    <h5 style="margin:0;font-weight:600"><i data-feather="layers" style="width:16px;height:16px" class="me-1"></i> Stack Trace</h5>
    <span class="small text-muted">{{ count($logDetail['stacktrace']) }} frames</span>
  </div>
  <div class="card-body" style="padding:0">
    <div class="stacktrace" style="border-radius:0 0 8px 8px">
      @foreach($logDetail['stacktrace'] as $trace)
      <div class="stacktrace-line"><span class="stacktrace-idx">#{{ $trace['index'] }}</span> {{ $trace['trace'] }}</div>
      @endforeach
    </div>
  </div>
</div>
@endif

<!-- Raw Log -->
<div class="card">
  <div class="card-header">
    <h5 style="margin:0;font-weight:600"><i data-feather="code" style="width:16px;height:16px" class="me-1"></i> Raw Log Entry</h5>
    <button type="button" class="btn btn-sm btn-outline" onclick="copyRaw()"><i data-feather="copy" style="width:13px;height:13px"></i> Copy</button>
  </div>
  <div class="card-body">
    <pre id="rawLog">{{ $logDetail['raw'] }}</pre>
  </div>
</div>
@endsection

@section('scripts')
<script>
function copyRaw(){
  var text=document.getElementById('rawLog').textContent;
  copyToClipboard(text)
    .then(function(){showToast('Copied to clipboard!','success')})
    .catch(function(){showToast('Failed to copy.','error')});
}

$('#btnToggleSingleStatus').on('click',function(){
  var nextStatus=@json($isSolved ? 'open' : 'solved');
  var logHash=@json($logDetail['hash']);
  var exceptionType=@json($exceptionType);
  var toggleUrl=@json(route('loglytics.toggle-bug-status'));
  var csrfToken=@json(csrf_token());

  Swal.fire({
    title:nextStatus==='solved'?'Mark as Solved?':'Reopen Issue?',
    text:'Change this log occurrence status to '+nextStatus+'?',
    icon:'question',
    input:'textarea',
    inputLabel:'Notes (optional)',
    inputPlaceholder:'Notes...',
    inputAttributes:{maxlength:1000},
    showCancelButton:true,
    confirmButtonColor:nextStatus==='solved'?'#22c55e':'#ef4444',
    confirmButtonText:nextStatus==='solved'?'Set Solved!':'Set Open!',
    cancelButtonText:'Cancel'
  }).then(function(r){
    if(!r.isConfirmed)return;
    $.ajax({
      url:toggleUrl,
      method:'POST',
      data:{
        log_hash:logHash,
        status:nextStatus,
        notes:r.value||null,
        exception_type:exceptionType,
        _token:csrfToken
      },
      success:function(res){
        if(res.success){showToast(res.message,'success');location.reload()}
        else{showToast(res.message||'Failed to update status.','error')}
      },
      error:function(xhr){
        var msg=(xhr.responseJSON&&xhr.responseJSON.message)||'Failed to update status.';
        showToast(msg,'error');
      }
    });
  });
});
</script>
@endsection
