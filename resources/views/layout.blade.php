<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Loglytics') - Log Viewer</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YcnS/1feSot0bGpNJ7NY7RfNhHmVH2K2k7l" crossorigin="anonymous">
    <!-- DataTables Bootstrap 5 -->
    <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet">
    <!-- Toastr -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.0.1/toastr.min.css" rel="stylesheet">
    <!-- Flatpickr -->
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">

    <style>
        [data-bs-theme="light"] body { background-color: #f8f9fa; }
        [data-bs-theme="dark"] body { background-color: #1a1d21; color: #d0d2d6; }
        [data-bs-theme="dark"] .card { background-color: #283046; }
        [data-bs-theme="dark"] .card-header { background-color: #2c3450; border-bottom-color: #3b4260; }
        [data-bs-theme="dark"] .table { color: #d0d2d6; }
        [data-bs-theme="dark"] .table-light, [data-bs-theme="dark"] .table thead { background-color: #2c3450; color: #d0d2d6; }
        [data-bs-theme="dark"] .form-control, [data-bs-theme="dark"] .form-select { background-color: #283046; border-color: #3b4260; color: #d0d2d6; }
        [data-bs-theme="dark"] .text-muted { color: #a0a8c0 !important; }
        [data-bs-theme="dark"] .navbar-dark { background-color: #1a1d21 !important; border-bottom: 1px solid #3b4260; }
        [data-bs-theme="dark"] .btn-outline-secondary { color: #a0a8c0; border-color: #3b4260; }
        [data-bs-theme="dark"] .btn-outline-secondary:hover { background-color: #3b4260; color: #fff; }
        [data-bs-theme="dark"] .bg-light { background-color: #283046 !important; }
        [data-bs-theme="dark"] .modal-content { background-color: #283046; }
        [data-bs-theme="dark"] .modal-header { background-color: #2c3450; }

        .navbar-brand { font-weight: 700; font-size: 1.25rem; }
        .card { border: none; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,.075); border-radius: .5rem; }
        .card-header { background-color: #fff; border-bottom: 1px solid rgba(0,0,0,.06); }
        
        .severity-critical { background-color: #dc3545 !important; }
        .severity-high { background-color: #ff9f43 !important; }
        .severity-medium { background-color: #ffc107 !important; color: #000; }
        .severity-low { background-color: #28a745 !important; }

        .trend-increasing { color: #dc3545; }
        .trend-stable { color: #6c757d; }
        .trend-decreasing { color: #28a745; }

        .level-ERROR { background-color: #dc3545 !important; }
        .level-WARNING { background-color: #ff9f43 !important; }
        .level-INFO { background-color: #17a2b8 !important; }
        .level-DEBUG { background-color: #6c757d !important; }

        .badge-status-solved { background-color: #28a745 !important; cursor: pointer; }
        .badge-status-open { background-color: #dc3545 !important; cursor: pointer; }
        .badge-status-solved:hover, .badge-status-open:hover { opacity: 0.85; }

        .stacktrace-container {
            background: #283046;
            color: #d0d2d6;
            padding: 1rem;
            border-radius: .375rem;
            font-family: 'SFMono-Regular', Menlo, Monaco, Consolas, monospace;
            font-size: 0.8rem;
            max-height: 400px;
            overflow-y: auto;
        }
        .stacktrace-line {
            padding: 0.25rem 0;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .stacktrace-line:hover { background: rgba(255,255,255,0.05); }
        .stacktrace-index {
            color: #ff9f43;
            display: inline-block;
            width: 40px;
        }

        .stat-card h2 { font-size: 1.5rem; font-weight: 700; }
        .stat-card .card-body { padding: 1.25rem; }

        .level-filter-btn.active { font-weight: 700; box-shadow: 0 0 0 2px currentColor; }
    </style>
    @yield('stylesheets')
</head>
<body>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="{{ route('loglytics.index') }}">
                <i data-feather="activity" style="width:20px;height:20px;"></i> Loglytics
            </a>
            <button class="btn btn-sm btn-outline-secondary" id="btnToggleTheme" title="Toggle dark mode">
                <i data-feather="moon" style="width:16px;height:16px;"></i>
            </button>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container py-4">
        @yield('content')
    </div>

    <!-- Modal Detail (shared) -->
    <div class="modal fade" id="logDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i data-feather="file-text" class="me-1"></i> Log Detail
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="logDetailContent">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.0.1/toastr.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        // Feather icons
        feather.replace();

        // Toastr
        toastr.options = { "closeButton": true, "progressBar": true, "positionClass": "toast-top-right" };

        // Dark mode toggle
        (function() {
            var theme = localStorage.getItem('loglytics-theme') || 'light';
            document.documentElement.setAttribute('data-bs-theme', theme);

            document.getElementById('btnToggleTheme').addEventListener('click', function() {
                var current = document.documentElement.getAttribute('data-bs-theme');
                var next = current === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-bs-theme', next);
                localStorage.setItem('loglytics-theme', next);
                feather.replace();
            });
        })();

        function escapeHtml(text) {
            if (!text) return '';
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(text));
            return div.innerHTML;
        }
    </script>
    @yield('scripts')
</body>
</html>
