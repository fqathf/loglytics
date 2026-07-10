@extends('loglytics::layout')

@section('title', 'Log Entry Detail')

@section('content')
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0 fw-bold">Log Entry Detail</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('loglytics.index') }}" class="text-decoration-none">Log Viewer</a></li>
                    <li class="breadcrumb-item active">Detail</li>
                </ol>
            </nav>
        </div>
        <div>
            <button onclick="history.back()" class="btn btn-outline-secondary">
                <i data-feather="arrow-left" class="me-1"></i> Back
            </button>
        </div>
    </div>

    <!-- Basic Info Card -->
    <div class="card mb-4">
        <div class="card-header bg-danger">
            <h5 class="card-title text-white mb-0">
                <i data-feather="alert-triangle" class="me-1"></i>
                {{ class_basename($logDetail['exception_type']) }}
            </h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="clock" class="me-1" style="width:14px;height:14px;"></i>Datetime
                    </label>
                    <div class="fw-bold">{{ $logDetail['datetime'] }}</div>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="server" class="me-1" style="width:14px;height:14px;"></i>Environment
                    </label>
                    <div class="fw-bold">{{ $logDetail['environment'] }}</div>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="flag" class="me-1" style="width:14px;height:14px;"></i>Level
                    </label>
                    <div>
                        <span class="badge level-{{ $logDetail['level'] }}">{{ $logDetail['level'] }}</span>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="alert-circle" class="me-1" style="width:14px;height:14px;"></i>Exception Type
                    </label>
                    <div class="fw-bold text-danger">{{ $logDetail['exception_type'] }}</div>
                </div>
                @if(!empty($logDetail['error_code']))
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="tag" class="me-1" style="width:14px;height:14px;"></i>Error Code
                    </label>
                    <div><code class="text-danger fw-bold">{{ $logDetail['error_code'] }}</code></div>
                </div>
                @else
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="hash" class="me-1" style="width:14px;height:14px;"></i>Exception Code
                    </label>
                    <div class="fw-bold">{{ $logDetail['exception_code'] ?? 'N/A' }}</div>
                </div>
                @endif
                @if(!empty($logDetail['user_id']))
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="user" class="me-1" style="width:14px;height:14px;"></i>User
                    </label>
                    <div>
                        <span class="badge bg-primary bg-opacity-10 text-primary">
                            {{ $logDetail['user_name'] ?? 'Unknown' }} (ID: {{ $logDetail['user_id'] }})
                        </span>
                    </div>
                </div>
                @endif
                <div class="col-md-4 mb-3">
                    <label class="form-label text-muted">
                        <i data-feather="check-square" class="me-1" style="width:14px;height:14px;"></i>Status Bug
                    </label>
                    <div>
                        @if(($logDetail['bug_status'] ?? 'open') === 'solved')
                            <span class="badge bg-success">SOLVED</span>
                            @if(!empty($logDetail['solved_by']))
                                <div class="mt-1"><small class="text-muted">Solved by {{ $logDetail['solved_by'] }} at {{ $logDetail['solved_at'] ?? '-' }}</small></div>
                            @endif
                            @if(!empty($logDetail['bug_notes']))
                                <div class="alert alert-light p-2 mt-1 text-muted small mb-0">{{ $logDetail['bug_notes'] }}</div>
                            @endif
                        @else
                            <span class="badge bg-danger">OPEN</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label text-muted">
                    <i data-feather="map-pin" class="me-1" style="width:14px;height:14px;"></i>Location
                </label>
                <div>
                    <code class="text-primary">{{ $logDetail['file'] ?? 'N/A' }}:{{ $logDetail['line'] ?? '' }}</code>
                </div>
            </div>

            @if(!empty($logDetail['context_url']) || !empty($logDetail['context_method']))
            <div class="mb-3">
                <label class="form-label text-muted">
                    <i data-feather="globe" class="me-1" style="width:14px;height:14px;"></i>Request Context
                </label>
                <div>
                    <code class="text-info">{{ $logDetail['context_method'] ?? '' }} {{ $logDetail['context_url'] ?? '' }}</code>
                </div>
            </div>
            @endif

            <div class="mb-3">
                <label class="form-label text-muted">
                    <i data-feather="message-circle" class="me-1" style="width:14px;height:14px;"></i>Message
                </label>
                <div class="alert alert-danger mb-0 py-1">
                    {{ $logDetail['message'] }}
                </div>
            </div>
        </div>
    </div>

    <!-- Stack Trace Card -->
    @if(!empty($logDetail['stacktrace']))
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">
                <i data-feather="layers" class="me-1"></i> Stack Trace
            </h5>
            <small class="text-muted">{{ count($logDetail['stacktrace']) }} frames</small>
        </div>
        <div class="card-body p-0">
            <div class="stacktrace-container" style="border-radius: 0 0 .375rem .375rem;">
                @foreach($logDetail['stacktrace'] as $trace)
                    <div class="stacktrace-line">
                        <span class="stacktrace-index">#{{ $trace['index'] }}</span>
                        <span>{{ $trace['trace'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- Raw Log Card -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">
                <i data-feather="code" class="me-1"></i> Raw Log Entry
            </h5>
            <button class="btn btn-sm btn-outline-primary" onclick="copyRawLog()">
                <i data-feather="copy" class="me-1" style="width:14px;height:14px;"></i> Copy
            </button>
        </div>
        <div class="card-body">
            <pre class="bg-light p-3 rounded mb-0" id="rawLogContent" style="max-height: 300px; overflow-y: auto; white-space: pre-wrap; word-wrap: break-word; font-size: 0.8rem;">{{ $logDetail['raw'] }}</pre>
        </div>
    </div>
@endsection

@section('scripts')
<script>
    function copyRawLog() {
        var rawLog = document.getElementById('rawLogContent').textContent;
        navigator.clipboard.writeText(rawLog).then(function() {
            toastr.success('Raw log copied to clipboard!');
        }).catch(function() {
            toastr.error('Failed to copy log.');
        });
    }
</script>
@endsection
