@extends('loglytics::layout')

@section('title', 'Dashboard')

@section('stylesheets')
<style>
    .preset-btn.active { background-color: #0d6efd; color: #fff; border-color: #0d6efd; }
    .level-filter-btn.active { box-shadow: 0 0 0 2px currentColor; }
</style>
@endsection

@section('content')
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0 fw-bold">Log Viewer</h1>
            <small class="text-muted">Crashlytics-like error tracking</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('loglytics.export', array_filter(['file' => $currentFile, 'start_date' => $startDate, 'end_date' => $endDate, 'range_preset' => $rangePreset, 'level' => $currentLevel])) }}" 
               class="btn btn-outline-success btn-sm">
                <i data-feather="download" style="width:14px;height:14px;" class="me-1"></i> Export CSV
            </a>
            <div class="dropdown">
                <button class="btn btn-primary dropdown-toggle" type="button" id="fileDropdown" data-bs-toggle="dropdown">
                    <i data-feather="file-text" class="me-1" style="width:16px;height:16px;"></i>
                    {{ $currentFile }}
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="fileDropdown">
                    @foreach($logFiles as $file)
                        <li>
                            <a class="dropdown-item {{ $file['name'] === $currentFile ? 'active' : '' }}" 
                               href="{{ route('loglytics.index', array_merge(['file' => $file['name']], array_filter(['start_date' => $startDate, 'end_date' => $endDate, 'range_preset' => $rangePreset, 'level' => $currentLevel]))) }}">
                                {{ $file['name'] }}
                                <small class="d-block text-muted">{{ $file['size'] }} - {{ $file['modified'] }}</small>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-lg-3 col-sm-6 col-12">
            <div class="card stat-card">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="text-danger mb-0">{{ number_format($statistics['total_errors']) }}</h2>
                        <p class="card-text text-muted mb-0">Total Errors</p>
                    </div>
                    <div class="bg-danger bg-opacity-10 rounded-circle p-3">
                        <i data-feather="alert-circle" class="text-danger"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6 col-12">
            <div class="card stat-card">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="text-warning mb-0">{{ number_format($statistics['unique_exceptions']) }}</h2>
                        <p class="card-text text-muted mb-0">Unique Exceptions</p>
                    </div>
                    <div class="bg-warning bg-opacity-10 rounded-circle p-3">
                        <i data-feather="alert-triangle" class="text-warning"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6 col-12">
            <div class="card stat-card">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="text-success mb-0">{{ number_format($statistics['bugs_solved'] ?? 0) }}</h2>
                        <p class="card-text text-muted mb-0">Solved</p>
                    </div>
                    <div class="bg-success bg-opacity-10 rounded-circle p-3">
                        <i data-feather="check-circle" class="text-success"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6 col-12">
            <div class="card stat-card">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="text-info mb-0">{{ number_format($statistics['bugs_open'] ?? 0) }}</h2>
                        <p class="card-text text-muted mb-0">Open</p>
                    </div>
                    <div class="bg-info bg-opacity-10 rounded-circle p-3">
                        <i data-feather="alert-octagon" class="text-info"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Level Filter -->
    <div class="card mb-4">
        <div class="card-body py-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="text-muted me-2">
                    <i data-feather="flag" style="width:14px;height:14px;"></i> Level:
                </span>
                @php $levels = ['ERROR', 'WARNING', 'INFO', 'DEBUG']; @endphp
                @foreach($levels as $lvl)
                    <a href="{{ route('loglytics.index', array_filter(['file' => $currentFile, 'start_date' => $startDate, 'end_date' => $endDate, 'range_preset' => $rangePreset, 'level' => $lvl])) }}" 
                       class="btn btn-sm level-filter-btn level-{{ $lvl }} {{ ($currentLevel ?? '') === $lvl ? 'active' : '' }}" 
                       style="color:#fff;">
                        {{ $lvl }}
                    </a>
                @endforeach
                @if(!empty($currentLevel))
                    <a href="{{ route('loglytics.index', array_filter(['file' => $currentFile, 'start_date' => $startDate, 'end_date' => $endDate, 'range_preset' => $rangePreset])) }}" 
                       class="btn btn-outline-secondary btn-sm">
                        <i data-feather="x" style="width:12px;height:12px;" class="me-1"></i>Clear
                    </a>
                @endif
            </div>
        </div>
    </div>

    <!-- Date Range Filter -->
    <div class="card mb-4">
        <div class="card-body py-2">
            <form id="dateRangeForm" method="GET" action="{{ route('loglytics.index') }}">
                <input type="hidden" name="file" value="{{ $currentFile }}">
                <input type="hidden" name="start_date" id="startDateInput" value="{{ $startDate ?? '' }}">
                <input type="hidden" name="end_date" id="endDateInput" value="{{ $endDate ?? '' }}">
                <input type="hidden" name="range_preset" id="rangePresetInput" value="{{ $rangePreset ?? '' }}">
                <input type="hidden" name="level" id="levelInput" value="{{ $currentLevel ?? '' }}">
                
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="text-muted">
                        <i data-feather="calendar" class="me-1" style="width:14px;height:14px;"></i>Range:
                    </span>
                    
                    <div class="btn-group btn-group-sm" role="group" id="presetBtnGroup">
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === '1d' ? 'active' : '' }}" data-preset="1d">1 Day</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === '3d' ? 'active' : '' }}" data-preset="3d">3 Days</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === '1w' ? 'active' : '' }}" data-preset="1w">1 Week</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === '1m' ? 'active' : '' }}" data-preset="1m">1 Month</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === '3m' ? 'active' : '' }}" data-preset="3m">3 Months</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === '6m' ? 'active' : '' }}" data-preset="6m">6 Months</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === 'all' ? 'active' : '' }}" data-preset="all">All</button>
                        <button type="button" class="btn btn-outline-primary preset-btn {{ ($rangePreset ?? '') === 'custom' ? 'active' : '' }}" data-preset="custom" id="btnCustomRange">
                            <i data-feather="edit-2" style="width:12px;height:12px;" class="me-1"></i>Custom
                        </button>
                    </div>

                    @if(!empty($startDate) || !empty($endDate) || !empty($currentLevel))
                    <a href="{{ route('loglytics.index', ['file' => $currentFile]) }}" class="btn btn-outline-secondary btn-sm">
                        <i data-feather="x" style="width:12px;height:12px;" class="me-1"></i>Reset
                    </a>
                    @endif

                    @if(!empty($startDate) && !empty($endDate))
                    <span class="badge bg-primary">
                        {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}
                    </span>
                    @endif
                </div>

                <!-- Custom Range Picker -->
                <div id="customRangeContainer" class="mt-2" style="display: {{ ($rangePreset ?? '') === 'custom' ? 'block' : 'none' }};">
                    <div class="d-flex align-items-end gap-2 flex-wrap">
                        <div>
                            <label class="form-label form-label-sm text-muted mb-1">From</label>
                            <input type="text" class="form-control form-control-sm flatpickr-date" id="customStartDate" 
                                   placeholder="Start date" value="{{ ($rangePreset ?? '') === 'custom' ? ($startDate ?? '') : '' }}" style="width:160px;">
                        </div>
                        <div>
                            <label class="form-label form-label-sm text-muted mb-1">To</label>
                            <input type="text" class="form-control form-control-sm flatpickr-date" id="customEndDate" 
                                   placeholder="End date" value="{{ ($rangePreset ?? '') === 'custom' ? ($endDate ?? '') : '' }}" style="width:160px;">
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="btnApplyCustomRange">
                            <i data-feather="check" style="width:12px;height:12px;" class="me-1"></i>Apply
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Error Summary Table -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Error Summary by Exception Type</h5>
            <div class="d-flex gap-2">
                <a href="{{ route('loglytics.download', ['file' => $currentFile]) }}" 
                   class="btn btn-outline-primary btn-sm">
                    <i data-feather="download" class="me-1" style="width:14px;height:14px;"></i> Download
                </a>
                @if($currentFile === 'laravel.log')
                <button type="button" class="btn btn-outline-danger btn-sm" id="btnArchiveLog">
                    <i data-feather="archive" class="me-1" style="width:14px;height:14px;"></i> Archive
                </button>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="errorSummaryTable">
                    <thead class="table-light">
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
    $(document).ready(function() {
        var currentLevel = '{{ $currentLevel ?? "" }}';

        var table = $('#errorSummaryTable').DataTable({
            ajax: {
                url: '{{ route("loglytics.get-summary") }}',
                data: { 
                    file: '{{ $currentFile }}',
                    start_date: '{{ $startDate ?? '' }}',
                    end_date: '{{ $endDate ?? '' }}',
                    range_preset: '{{ $rangePreset ?? '' }}',
                    level: currentLevel
                }
            },
            columns: [
                { data: 'no', className: 'text-center', width: '5%' },
                { 
                    data: 'exception_short',
                    render: function(data, type, row) {
                        return '<span class="badge bg-secondary" title="' + escapeHtml(row.exception_type) + '">' + escapeHtml(data) + '</span>';
                    }
                },
                { 
                    data: 'count', 
                    className: 'text-center',
                    render: function(data) { return '<strong>' + data + '</strong>'; }
                },
                { 
                    data: 'severity',
                    className: 'text-center',
                    render: function(data) {
                        return '<span class="badge severity-' + data + '">' + data.toUpperCase() + '</span>';
                    }
                },
                { 
                    data: 'trend',
                    className: 'text-center',
                    render: function(data) {
                        var icon = data === 'increasing' ? 'trending-up' : (data === 'decreasing' ? 'trending-down' : 'minus');
                        return '<span class="trend-' + data + '"><i data-feather="' + icon + '" style="width:18px;height:18px;"></i></span>';
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    render: function(data, type, row) {
                        return '<span class="badge bg-success bg-opacity-10 text-success me-1">' + row.solved_count + ' Solved</span>' +
                               '<span class="badge bg-danger bg-opacity-10 text-danger">' + row.open_count + ' Open</span>';
                    }
                },
                { data: 'latest_occurrence' },
                { 
                    data: 'latest_message',
                    render: function(data) {
                        return '<small class="text-muted">' + escapeHtml(data || 'N/A') + '</small>';
                    }
                },
                { 
                    data: 'action',
                    orderable: false,
                    className: 'text-center',
                    render: function(data) {
                        return '<a href="' + data + '" class="btn btn-sm btn-outline-primary"><i data-feather="eye" class="me-1" style="width:14px;height:14px;"></i>Detail</a>';
                    }
                }
            ],
            order: [[2, 'desc']],
            drawCallback: function() { feather.replace(); },
            language: {
                emptyTable: "No errors found",
                zeroRecords: "No matching records",
                info: "Showing _START_ to _END_ of _TOTAL_ entries",
                infoEmpty: "Showing 0 to 0 of 0 entries",
                infoFiltered: "(filtered from _MAX_ total entries)",
                lengthMenu: "Show _MENU_ entries",
                search: "Search:",
                paginate: { first: "First", last: "Last", next: "Next", previous: "Previous" }
            }
        });

        $('.flatpickr-date').flatpickr({
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'j F Y',
            allowInput: true
        });

        $('.preset-btn').on('click', function() {
            var preset = $(this).data('preset');
            if (preset === 'custom') {
                $('#customRangeContainer').slideToggle(200);
                $('.preset-btn').removeClass('active');
                $(this).addClass('active');
                $('#rangePresetInput').val('custom');
            } else {
                $('#customRangeContainer').slideUp(200);
                $('.preset-btn').removeClass('active');
                $(this).addClass('active');
                $('#rangePresetInput').val(preset);
                $('#startDateInput').val('');
                $('#endDateInput').val('');
                $('#dateRangeForm').submit();
            }
        });

        $('#btnApplyCustomRange').on('click', function() {
            var start = $('#customStartDate').val();
            var end = $('#customEndDate').val();
            if (!start || !end) { toastr.warning('Please select both dates.'); return; }
            if (new Date(start) > new Date(end)) { toastr.error('Start date cannot be after end date.'); return; }
            $('#startDateInput').val(start);
            $('#endDateInput').val(end);
            $('#rangePresetInput').val('custom');
            $('#dateRangeForm').submit();
        });

        $('#btnArchiveLog').on('click', function() {
            Swal.fire({
                title: 'Archive Log?',
                text: 'This will archive the current log file.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, Archive!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: '{{ route("loglytics.archive") }}',
                        method: 'POST',
                        data: { file: '{{ $currentFile }}', _token: '{{ csrf_token() }}' },
                        success: function(response) {
                            if (response.success) {
                                toastr.success(response.message, 'Success');
                                setTimeout(function() { location.reload(); }, 1000);
                            } else {
                                toastr.error(response.message, 'Error');
                            }
                        },
                        error: function() { toastr.error('Failed to archive log.', 'Error'); }
                    });
                }
            });
        });
    });
</script>
@endsection
