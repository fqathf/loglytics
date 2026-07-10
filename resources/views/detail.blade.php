@extends('loglytics::layout')

@section('title', 'Exception Detail')

@section('content')
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0 fw-bold">Exception Detail</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('loglytics.index') }}" class="text-decoration-none">Log Viewer</a></li>
                    <li class="breadcrumb-item active">{{ $exceptionShort }}</li>
                </ol>
            </nav>
        </div>
        <div>
            <a href="{{ route('loglytics.index', ['file' => $currentFile]) }}" class="btn btn-outline-secondary">
                <i data-feather="arrow-left" class="me-1"></i> Back
            </a>
        </div>
    </div>

    <!-- Exception Header Card -->
    <div class="card bg-danger mb-4">
        <div class="card-body text-white">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h4 class="text-white mb-1">
                        <i data-feather="alert-triangle" class="me-1"></i>
                        {{ $exceptionShort }}
                    </h4>
                    <p class="text-white mb-0" style="word-break: break-all; opacity: 0.9;">{{ $exceptionType }}</p>
                </div>
                <div class="col-md-4 text-md-end mt-3 mt-md-0">
                    <span class="badge bg-white text-dark fs-6 px-2 py-2 me-1">
                        {{ $totalOccurrences }} Total
                    </span>
                    <span class="badge bg-success text-white fs-6 px-2 py-2 me-1">
                        {{ $solvedCount }} Solved
                    </span>
                    <span class="badge bg-warning text-dark fs-6 px-2 py-2">
                        {{ $openCount }} Open
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Action Toolbar -->
    <div class="card border-primary mb-4" id="bulkActionToolbar" style="display: none;">
        <div class="card-body py-2 d-flex align-items-center justify-content-between">
            <div>
                <i data-feather="check-square" class="me-1 text-primary"></i>
                <span class="fw-bold text-primary" id="selectedCount">0</span>
                <span class="text-muted"> logs selected</span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-success btn-sm" id="btnBulkSolved">
                    <i data-feather="check-circle" class="me-1"></i> Set Solved
                </button>
                <button type="button" class="btn btn-danger btn-sm" id="btnBulkOpen">
                    <i data-feather="alert-circle" class="me-1"></i> Set Open
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnDeselectAll">
                    <i data-feather="x" class="me-1"></i> Deselect
                </button>
            </div>
        </div>
    </div>

    <!-- Error List Table -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">All Occurrences</h5>
            <small class="text-muted">File: {{ $currentFile }}</small>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="errorDetailTable">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:40px">
                                <input type="checkbox" class="form-check-input" id="selectAllCheckbox">
                            </th>
                            <th class="text-center" style="width:5%">No</th>
                            <th>Datetime</th>
                            <th class="text-center">Level</th>
                            <th class="text-center">Error Code</th>
                            <th>User</th>
                            <th>Message</th>
                            <th>Location</th>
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
    $(document).ready(function() {
        var exceptionBase64 = '{{ base64_encode($exceptionType) }}';
        var currentFile = '{{ $currentFile }}';
        var selectedHashes = [];

        var table = $('#errorDetailTable').DataTable({
            ajax: {
                url: '{{ route("loglytics.get-detail") }}',
                data: { 
                    file: currentFile,
                    exception: exceptionBase64
                }
            },
            columns: [
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    width: '40px',
                    render: function(data, type, row) {
                        var checked = selectedHashes.indexOf(row.hash) !== -1 ? 'checked' : '';
                        return '<input type="checkbox" class="form-check-input row-checkbox" data-hash="' + row.hash + '" ' + checked + '>';
                    }
                },
                { data: 'no', className: 'text-center', width: '5%' },
                { data: 'datetime' },
                { 
                    data: 'level',
                    className: 'text-center',
                    render: function(data) {
                        return '<span class="badge level-' + data + '">' + data + '</span>';
                    }
                },
                {
                    data: 'error_code',
                    className: 'text-center',
                    render: function(data) {
                        if (data) return '<code class="text-danger">' + escapeHtml(data) + '</code>';
                        return '<small class="text-muted">-</small>';
                    }
                },
                {
                    data: 'user_name',
                    render: function(data, type, row) {
                        if (data) {
                            return '<span class="badge bg-primary bg-opacity-10 text-primary" title="User ID: ' + (row.user_id || '-') + '">' +
                                   '<i data-feather="user" style="width:12px;height:12px" class="me-1"></i>' + escapeHtml(data) + '</span>';
                        }
                        return '<small class="text-muted">-</small>';
                    }
                },
                { 
                    data: 'message',
                    width: '25%',
                    render: function(data) {
                        var escaped = escapeHtml(data || 'N/A');
                        return '<div style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="' + escaped + '"><small>' + escaped + '</small></div>';
                    }
                },
                { 
                    data: 'file',
                    render: function(data) {
                        return '<code class="text-primary">' + escapeHtml(data || 'N/A') + '</code>';
                    }
                },
                {
                    data: 'bug_status',
                    className: 'text-center',
                    render: function(data, type, row) {
                        var badgeClass = data === 'solved' ? 'badge-status-solved' : 'badge-status-open';
                        var label = data === 'solved' ? 'SOLVED' : 'OPEN';
                        var tooltip = '';
                        if (data === 'solved' && row.solved_by) {
                            tooltip = 'title="Solved by ' + escapeHtml(row.solved_by) + (row.solved_at ? ' at ' + row.solved_at : '') + '"';
                        }
                        return '<span class="badge rounded-pill ' + badgeClass + ' btn-toggle-status" ' +
                               'data-hash="' + row.hash + '" ' +
                               'data-status="' + data + '" ' + tooltip + '>' + label + '</span>';
                    }
                },
                { 
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    render: function(data, type, row) {
                        return '<button type="button" class="btn btn-sm btn-outline-info btn-view-detail" data-hash="' + row.hash + '"><i data-feather="eye"></i></button>';
                    }
                }
            ],
            order: [[2, 'desc']],
            drawCallback: function() {
                feather.replace();
                updateBulkToolbar();
            },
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

        // Select All
        $('#selectAllCheckbox').on('change', function() {
            var isChecked = $(this).is(':checked');
            $('#errorDetailTable tbody .row-checkbox').each(function() {
                $(this).prop('checked', isChecked);
                var hash = $(this).data('hash');
                if (isChecked) {
                    if (selectedHashes.indexOf(hash) === -1) selectedHashes.push(hash);
                } else {
                    selectedHashes = selectedHashes.filter(function(h) { return h !== hash; });
                }
            });
            updateBulkToolbar();
        });

        // Individual Checkbox
        $(document).on('change', '.row-checkbox', function() {
            var hash = $(this).data('hash');
            if ($(this).is(':checked')) {
                if (selectedHashes.indexOf(hash) === -1) selectedHashes.push(hash);
            } else {
                selectedHashes = selectedHashes.filter(function(h) { return h !== hash; });
            }
            updateBulkToolbar();
            var allChecked = $('#errorDetailTable tbody .row-checkbox').length === 
                             $('#errorDetailTable tbody .row-checkbox:checked').length;
            $('#selectAllCheckbox').prop('checked', allChecked);
        });

        function updateBulkToolbar() {
            if (selectedHashes.length > 0) {
                $('#bulkActionToolbar').slideDown(200);
                $('#selectedCount').text(selectedHashes.length);
                feather.replace();
            } else {
                $('#bulkActionToolbar').slideUp(200);
            }
        }

        $('#btnDeselectAll').on('click', function() {
            selectedHashes = [];
            $('.row-checkbox').prop('checked', false);
            $('#selectAllCheckbox').prop('checked', false);
            updateBulkToolbar();
        });

        $('#btnBulkSolved').on('click', function() { bulkToggleStatus('solved'); });
        $('#btnBulkOpen').on('click', function() { bulkToggleStatus('open'); });

        function bulkToggleStatus(newStatus) {
            if (selectedHashes.length === 0) return;
            var actionText = newStatus === 'solved' ? 'mark ' + selectedHashes.length + ' logs as Solved' 
                : 'revert ' + selectedHashes.length + ' logs to Open';

            Swal.fire({
                title: 'Change Bug Status',
                text: 'Are you sure you want to ' + actionText + '?',
                icon: 'question',
                input: 'textarea',
                inputLabel: 'Notes (optional)',
                inputPlaceholder: 'Enter notes...',
                inputAttributes: { maxlength: 1000 },
                showCancelButton: true,
                confirmButtonColor: newStatus === 'solved' ? '#28a745' : '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: newStatus === 'solved' ? 'Yes, Set Solved!' : 'Yes, Set Open!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: '{{ route("loglytics.bulk-toggle-bug-status") }}',
                        method: 'POST',
                        data: {
                            log_hashes: selectedHashes,
                            status: newStatus,
                            notes: result.value || null,
                            exception_type: '{{ $exceptionType }}',
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            if (response.success) {
                                toastr.success(response.message, 'Success');
                                selectedHashes = [];
                                $('#selectAllCheckbox').prop('checked', false);
                                table.ajax.reload(null, false);
                                updateBulkToolbar();
                                setTimeout(function() { location.reload(); }, 800);
                            } else {
                                toastr.error(response.message || 'Failed to change status.', 'Error');
                            }
                        },
                        error: function() {
                            toastr.error('An error occurred while changing bug status.', 'Error');
                        }
                    });
                }
            });
        }

        // Single Toggle
        $(document).on('click', '.btn-toggle-status', function() {
            var $btn = $(this);
            var logHash = $btn.data('hash');
            var currentStatus = $btn.data('status');
            var newStatus = currentStatus === 'open' ? 'solved' : 'open';
            var actionText = newStatus === 'solved' ? 'mark this log as Solved' : 'revert this log to Open';

            Swal.fire({
                title: 'Change Bug Status',
                text: 'Are you sure you want to ' + actionText + '?',
                icon: 'question',
                input: 'textarea',
                inputLabel: 'Notes (optional)',
                inputPlaceholder: 'Enter notes...',
                inputAttributes: { maxlength: 1000 },
                showCancelButton: true,
                confirmButtonColor: newStatus === 'solved' ? '#28a745' : '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: newStatus === 'solved' ? 'Yes, Mark Solved!' : 'Yes, Set Open!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: '{{ route("loglytics.toggle-bug-status") }}',
                        method: 'POST',
                        data: {
                            log_hash: logHash,
                            status: newStatus,
                            notes: result.value || null,
                            exception_type: '{{ $exceptionType }}',
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            if (response.success) {
                                toastr.success(response.message, 'Success');
                                table.ajax.reload(null, false);
                                setTimeout(function() { location.reload(); }, 800);
                            } else {
                                toastr.error(response.message || 'Failed to change status.', 'Error');
                            }
                        },
                        error: function() {
                            toastr.error('An error occurred while changing bug status.', 'Error');
                        }
                    });
                }
            });
        });

        // View Detail Modal
        $(document).on('click', '.btn-view-detail', function() {
            var hash = $(this).data('hash');
            $('#logDetailModal').modal('show');
            $('#logDetailContent').html('<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>');
            
            $.ajax({
                url: '{{ route("loglytics.show") }}',
                data: { file: '{{ $currentFile }}', hash: hash },
                success: function(response) {
                    var html = buildDetailHtml(response);
                    $('#logDetailContent').html(html);
                    feather.replace();
                },
                error: function() {
                    $('#logDetailContent').html('<div class="alert alert-danger">Failed to load log detail.</div>');
                }
            });
        });

        function buildDetailHtml(data) {
            var stacktraceHtml = '';
            if (data.stacktrace && data.stacktrace.length > 0) {
                stacktraceHtml = '<div class="mt-3"><h6><i data-feather="layers" class="me-1"></i>Stack Trace</h6><div class="stacktrace-container">';
                data.stacktrace.forEach(function(trace) {
                    stacktraceHtml += '<div class="stacktrace-line"><span class="stacktrace-index">#' + trace.index + '</span> ' + escapeHtml(trace.trace) + '</div>';
                });
                stacktraceHtml += '</div></div>';
            }

            var userHtml = '';
            if (data.user_id) {
                userHtml = '<div class="col-md-4 mb-2"><label class="form-label text-muted"><i data-feather="user" class="me-1"></i>User</label><div><span class="badge bg-primary bg-opacity-10 text-primary">' + escapeHtml(data.user_name || 'Unknown') + ' (ID: ' + data.user_id + ')</span></div></div>';
            }

            var errorCodeHtml = '';
            if (data.error_code) {
                errorCodeHtml = '<div class="col-md-4 mb-2"><label class="form-label text-muted"><i data-feather="tag" class="me-1"></i>Error Code</label><div><code class="text-danger fw-bold">' + escapeHtml(data.error_code) + '</code></div></div>';
            }

            var contextHtml = '';
            if (data.context_url || data.context_method) {
                contextHtml = '<div class="mb-2"><label class="form-label text-muted"><i data-feather="globe" class="me-1"></i>Request Context</label><div><code class="text-info">' + escapeHtml(data.context_method || '') + ' ' + escapeHtml(data.context_url || '') + '</code></div></div>';
            }

            var statusBadge = data.bug_status === 'solved' ? '<span class="badge bg-success">SOLVED</span>' : '<span class="badge bg-danger">OPEN</span>';
            var solvedInfo = '';
            if (data.bug_status === 'solved' && data.solved_by) {
                solvedInfo = '<div class="mt-1"><small class="text-muted">By ' + escapeHtml(data.solved_by) + (data.solved_at ? ' at ' + data.solved_at : '') + '</small></div>';
            }
            var notesInfo = '';
            if (data.bug_notes) {
                notesInfo = '<div class="mt-1 alert alert-light text-muted p-2 small mb-0">' + escapeHtml(data.bug_notes) + '</div>';
            }

            return '<div class="row">' +
                '<div class="col-md-4 mb-2"><label class="form-label text-muted">Datetime</label><div class="fw-bold">' + (data.datetime || 'N/A') + '</div></div>' +
                '<div class="col-md-4 mb-2"><label class="form-label text-muted">Environment</label><div class="fw-bold">' + (data.environment || 'N/A') + '</div></div>' +
                '<div class="col-md-4 mb-2"><label class="form-label text-muted">Level</label><div><span class="badge level-' + data.level + '">' + (data.level || 'N/A') + '</span></div></div>' +
            '</div><div class="row">' +
                '<div class="col-md-4 mb-2"><label class="form-label text-muted">Exception Type</label><div class="fw-bold text-danger">' + (data.exception_type || 'N/A') + '</div></div>' +
                (errorCodeHtml || '<div class="col-md-4 mb-2"><label class="form-label text-muted">Exception Code</label><div class="fw-bold">' + (data.exception_code || 'N/A') + '</div></div>') +
                userHtml +
            '</div><div class="row"><div class="col-md-4 mb-2"><label class="form-label text-muted">Status</label><div>' + statusBadge + solvedInfo + notesInfo + '</div></div></div>' +
            '<div class="mb-2"><label class="form-label text-muted">Location</label><div><code class="text-primary">' + (data.file || 'N/A') + ':' + (data.line || '') + '</code></div></div>' +
            contextHtml +
            '<div class="mb-2"><label class="form-label text-muted">Message</label><div class="alert alert-danger mb-0 py-1">' + escapeHtml(data.message || 'N/A') + '</div></div>' +
            stacktraceHtml;
        }
    });
</script>
@endsection
