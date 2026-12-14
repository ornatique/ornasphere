<!DOCTYPE html>
<html lang="en">

<head>
  <!-- Required meta tags -->
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  @php
    $companyName = optional(optional(auth()->user())->company)->name ?: config('app.name', 'OrnaSphere');
  @endphp
  <title>{{ $companyName }} | Admin Panel</title>
  <!-- base:css -->
  <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/css/vendor.bundle.base.css') }}">
  <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/mdi/css/materialdesignicons.min.css') }}">
  <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/typicons.font/font/typicons.css') }}">
  <!-- endinject -->
  <!-- plugin css for this page -->
  <!-- End plugin css for this page -->
  <!-- inject:css -->
  <link rel="stylesheet" href="{{ asset('celestial/assets/css/vertical-layout-dark/style.css') }}">
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
  <!-- endinject -->
  <!-- <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css"> -->
  <link rel="shortcut icon" href="{{ asset('celestial/assets/images/favicon.png') }}" />
<link rel="stylesheet" href="{{ asset('celestial/assets/vendors/select2/select2.min.css') }}">
<link href="https://cdn.jsdelivr.net/npm/@ttskch/select2-bootstrap4-theme@1.5.2/dist/select2-bootstrap4.min.css" rel="stylesheet" />
<style>
  html,
  body,
  .container-scroller,
  .page-body-wrapper,
  .main-panel {
    background: #1e1e2f;
  }

  .container-scroller {
    min-height: 100vh;
  }

  .content-wrapper form > .alert.alert-danger {
    display: none !important;
  }

  .content-wrapper select.form-control:not(.form-control-sm):not([multiple]):not([size]),
  .content-wrapper select.form-select:not(.form-select-sm):not([multiple]):not([size]) {
    width: 100%;
    min-height: 44px;
    height: 44px;
    padding: 10px 12px;
    line-height: 1.4;
    color: #cfd3e6;
    background-color: #2f2e55;
    border-color: rgba(255, 255, 255, 0.08);
  }

  .content-wrapper select.form-control:not(.form-control-sm):not([multiple]):not([size]):focus,
  .content-wrapper select.form-select:not(.form-select-sm):not([multiple]):not([size]):focus {
    border-color: rgba(125, 145, 255, 0.75);
    box-shadow: none;
  }

  .content-wrapper .select2-container {
    width: 100% !important;
  }

  .content-wrapper .select2-container--default .select2-selection--single,
  .content-wrapper .select2-container--bootstrap4 .select2-selection--single {
    min-height: 44px;
    height: 44px;
    background-color: #2f2e55;
    border-color: rgba(255, 255, 255, 0.08);
  }

  .content-wrapper .select2-container--default .select2-selection--single .select2-selection__rendered,
  .content-wrapper .select2-container--bootstrap4 .select2-selection--single .select2-selection__rendered {
    min-height: 42px;
    line-height: 42px;
    padding-left: 12px;
    color: #cfd3e6;
  }

  .content-wrapper .select2-container--default .select2-selection--single .select2-selection__arrow,
  .content-wrapper .select2-container--bootstrap4 .select2-selection--single .select2-selection__arrow {
    height: 100%;
    top: 0;
    right: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .content-wrapper .select2-container--default .select2-selection--single .select2-selection__arrow b,
  .content-wrapper .select2-container--bootstrap4 .select2-selection--single .select2-selection__arrow b {
    position: static;
    margin: 0;
    transform: none;
  }

  .select2-container--default .select2-dropdown,
  .select2-container--bootstrap4 .select2-dropdown {
    background: #fff;
    color: #111;
  }

  .select2-container--default .select2-search--dropdown .select2-search__field,
  .select2-container--bootstrap4 .select2-search--dropdown .select2-search__field {
    color: #111;
    background: #fff;
  }

  .select2-container--default .select2-results__option,
  .select2-container--bootstrap4 .select2-results__option {
    color: #111;
  }

  .select2-container--default .select2-results__option--highlighted[aria-selected],
  .select2-container--bootstrap4 .select2-results__option--highlighted[aria-selected] {
    color: #fff;
  }

  html,
  body,
  .container-scroller,
  .page-body-wrapper,
  .main-panel,
  .content-wrapper,
  .content-wrapper *,
  .sidebar,
  .select2-results__options {
    scrollbar-width: thin;
    scrollbar-color: #7f8dff rgba(255, 255, 255, 0.08);
  }

  ::-webkit-scrollbar {
    width: 12px;
    height: 12px;
  }

  ::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.08);
    border-radius: 999px;
  }

  ::-webkit-scrollbar-thumb {
    background: #7f8dff;
    border: 3px solid rgba(255, 255, 255, 0.08);
    border-radius: 999px;
  }

  ::-webkit-scrollbar-thumb:hover {
    background: #9ba6ff;
  }

  html.app-modal-open,
  body.modal-open {
    overflow: hidden !important;
    padding-right: 0 !important;
  }

  body.modal-open .container-scroller,
  body.modal-open .page-body-wrapper,
  body.modal-open .main-panel {
    max-height: 100vh;
    overflow: hidden !important;
  }

  body.modal-open .modal {
    overflow-x: hidden;
    overflow-y: auto;
  }
</style>

  @stack('styles')

  <style>
    /* Small horizontally-scrollable DataTables should fill the viewport; wide ones keep their measured width. */
    .dataTables_wrapper .dataTables_scrollHeadInner {
      min-width: 100%;
    }

    .dataTables_wrapper .dataTables_scrollHeadInner > table.dataTable,
    .dataTables_wrapper .dataTables_scrollBody > table.dataTable {
      min-width: 100%;
    }
  </style>

</head>

<body>

  <div class="container-scroller">
    <!-- <div class="row p-0 m-0 proBanner" id="proBanner">
      <div class="col-md-12 p-0 m-0">
        <div class="card-body card-body-padding px-3 d-flex align-items-center justify-content-between">
          <div class="ps-lg-3">
            <div class="d-flex align-items-center justify-content-between">
              <p class="mb-0 fw-medium me-3 buy-now-text">Free 24/7 customer support, updates, and more with this template!</p>
              <a href="https://www.bootstrapdash.com/product/celestial-admin-template/" target="_blank" class="btn me-2 buy-now-btn border-0">Buy Now</a>
            </div>
          </div>
          <div class="d-flex align-items-center justify-content-between">
            <a href="https://www.bootstrapdash.com/product/celestial-admin-template/"><i class="typcn typcn-home me-3 text-white"></i></a>
            <button id="bannerClose" class="btn border-0 p-0">
              <i class="typcn typcn-delete text-white"></i>
            </button>
          </div>
        </div>
      </div>
    </div> -->
    <!-- partial:partials/_navbar.html -->
    @include('company_layout.header')
    <!-- partial -->
    <div class="container-fluid page-body-wrapper">
      <!-- partial:partials/_settings-panel.html -->
      <div class="theme-setting-wrapper">
        <div id="theme-settings" class="settings-panel">
          <i class="settings-close typcn typcn-delete-outline"></i>
          <p class="settings-heading">SIDEBAR SKINS</p>
          <div class="sidebar-bg-options" id="sidebar-light-theme">
            <div class="img-ss rounded-circle bg-light border me-3"></div>
            Light
          </div>
          <div class="sidebar-bg-options selected" id="sidebar-dark-theme">
            <div class="img-ss rounded-circle bg-dark border me-3"></div>
            Dark
          </div>
          <p class="settings-heading mt-2">HEADER SKINS</p>
          <div class="color-tiles mx-0 px-4">
            <div class="tiles success"></div>
            <div class="tiles warning"></div>
            <div class="tiles danger"></div>
            <div class="tiles primary"></div>
            <div class="tiles info"></div>
            <div class="tiles dark"></div>
            <div class="tiles default border"></div>
          </div>
        </div>
      </div>
      <!-- partial -->
      <!-- partial:partials/_sidebar.html -->
      @include('company_layout.sidebar')
      <!-- partial -->
      <div class="main-panel">
        @include('company_layout.management_branch_selector')
        @if(data_get($companyPlanStatus ?? [], 'alert.show_popup'))
<div class="alert alert-warning" role="alert" style="margin:16px 24px">{{ data_get($companyPlanStatus, 'alert.message') }}</div>
@endif
{{-- @if(request()->attributes->get('company_archive_read_only'))
<div class="alert alert-info" role="status" style="margin:16px 24px">
    <strong>Archive mode — view only.</strong> You can open lists and reports. Adding, editing and deleting are disabled until the archive is restored or cancelled. Removed records will remain absent until restore.
</div>
@endif --}}
@yield('content')
        <!-- content-wrapper ends -->
        <!-- partial:partials/_footer.html -->
        @include('company_layout.footer')
        <!-- partial -->
      </div>
      <!-- main-panel ends -->
    </div>
    <!-- page-body-wrapper ends -->
  </div>
  <!-- container-scroller -->


  </script>
  <!-- base:js -->
  <script src="{{ asset('celestial/assets/vendors/js/vendor.bundle.base.js') }}"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
  <script>
    // Keep DataTables controls (search, pagination, length) outside the horizontal table scroller.
    if (window.jQuery && jQuery.fn.dataTable) {
      jQuery.extend(jQuery.fn.dataTable.defaults, { scrollX: true });
    }
  </script>

  <!-- endinject -->
  <!-- Plugin js for this page-->
  <!-- End plugin js for this page-->
  <!-- inject:js -->
  <script src="{{ asset('celestial/assets/js/off-canvas.js') }}"></script>
  <script src="{{ asset('celestial/assets/js/hoverable-collapse.js') }}"></script>
  <script src="{{ asset('celestial/assets/js/template.js') }}?v={{ @filemtime(public_path('celestial/assets/js/template.js')) }}"></script>
  <script src="{{ asset('celestial/assets/js/settings.js') }}"></script>
  <script src="{{ asset('celestial/assets/js/todolist.js') }}"></script>
  <!-- endinject -->
  <!-- plugin js for this page -->
  <script src="{{ asset('celestial/assets/vendors/progressbar.js/progressbar.min.js') }}"></script>
  <script src="{{ asset('celestial/assets/vendors/chart.js/chart.umd.js') }}"></script>
  <script src="{{ asset('celestial/assets/js/jquery.cookie.js') }}"></script>
  <!-- End plugin js for this page -->
  <!-- Custom js for this page-->
  <script src="{{ asset('celestial/assets/js/dashboard.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script> -->
<script src="{{ asset('celestial/assets/vendors/select2/select2.min.js') }}"></script>
<script>
document.addEventListener('blur', function (event) {
    const input = event.target;

    if (!(input instanceof HTMLInputElement) || input.dataset.skipDecimalFormat === '1') {
        return;
    }

    const step = String(input.getAttribute('step') || '').trim();
    const explicitPlaces = input.dataset.decimalPlaces ? parseInt(input.dataset.decimalPlaces, 10) : null;
    let decimalPlaces = Number.isInteger(explicitPlaces) ? explicitPlaces : null;

    if (decimalPlaces === null) {
        if (step === '0.001' || step === '.001') {
            decimalPlaces = 3;
        } else if (step === '0.01' || step === '.01') {
            decimalPlaces = 2;
        }
    }

    if (decimalPlaces === null || input.value.trim() === '') {
        return;
    }

    const number = parseFloat(input.value);
    if (!Number.isFinite(number)) {
        return;
    }

    const zeroThreshold = Math.pow(10, -(decimalPlaces + 1)) / 2;
    input.value = (Math.abs(number) < zeroThreshold ? 0 : number).toFixed(decimalPlaces);
}, true);

document.addEventListener('shown.bs.modal', function () {
    document.documentElement.classList.add('app-modal-open');
});

document.addEventListener('hidden.bs.modal', function () {
    if (!document.querySelector('.modal.show')) {
        document.documentElement.classList.remove('app-modal-open');
    }
});
</script>

  <!-- End custom js for this page-->
  @stack('scripts')
  <script>
  document.addEventListener('click', function (event) {
      if (event.target.closest('.branch-read-only')) { event.preventDefault(); event.stopImmediatePropagation(); }
  }, true);
  </script>
  @if(isset($company) && auth()->user() && !\App\Services\BranchReadOnly::canWrite(auth()->user(), (int)$company->id))
  <script>
  document.addEventListener('DOMContentLoaded', function () {
      document.querySelectorAll('form').forEach(function (form) {
          if ((form.method || 'get').toLowerCase() === 'get') return;
          form.querySelectorAll('button,input[type=submit]').forEach(function (button) {
              button.disabled = true; button.title = @json(\App\Services\BranchReadOnly::MESSAGE);
          });
      });
      document.querySelectorAll('a[href]').forEach(function (link) {
          if (/\/(create|edit)(\/|$|\?)/.test(link.getAttribute('href'))) {
              link.removeAttribute('href'); link.classList.add('disabled','branch-read-only');
              link.setAttribute('aria-disabled','true'); link.title = @json(\App\Services\BranchReadOnly::MESSAGE);
          }
      });
  });
  </script>
  @endif
@if(session('success') || session('error') || session('warning') || session('info'))
<script>
document.addEventListener("DOMContentLoaded", function () {

    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.onmouseenter = Swal.stopTimer
            toast.onmouseleave = Swal.resumeTimer
        }
    });

    @if(session('success'))
        Toast.fire({
            icon: 'success',
            title: "{{ session('success') }}"
        });
    @endif

    @if(session('error'))
        Toast.fire({
            icon: 'error',
            title: "{{ session('error') }}"
        });
    @endif

    @if(session('warning'))
        Toast.fire({
            icon: 'warning',
            title: "{{ session('warning') }}"
        });
    @endif

    @if(session('info'))
        Toast.fire({
            icon: 'info',
            title: "{{ session('info') }}"
        });
    @endif

});
</script>
@endif
@if(data_get($companyPlanStatus ?? [], 'alert.show_popup'))
<script>
document.addEventListener("DOMContentLoaded", function () {
    const planAlert = @json(data_get($companyPlanStatus, 'alert'));
    const isBlockingPlanAlert = Boolean(planAlert && planAlert.blocking);

    if (isBlockingPlanAlert) {
        document.addEventListener('contextmenu', function (event) {
            event.preventDefault();
        });

        document.addEventListener('keydown', function (event) {
            const key = String(event.key || '').toLowerCase();
            const blocked =
                event.key === 'F12' ||
                (event.ctrlKey && event.shiftKey && ['i', 'j', 'c'].includes(key)) ||
                (event.ctrlKey && key === 'u') ||
                (event.ctrlKey && key === 's');

            if (blocked) {
                event.preventDefault();
                event.stopPropagation();
                return false;
            }
        }, true);
    }

    if (!window.Swal) {
        alert(planAlert.message);
        return;
    }

    Swal.fire({
        icon: isBlockingPlanAlert ? 'warning' : 'info',
        title: planAlert.title || 'Plan alert',
        text: planAlert.message || '',
        confirmButtonText: 'OK',
        showConfirmButton: !isBlockingPlanAlert,
        showCancelButton: false,
        showCloseButton: false,
        allowOutsideClick: !isBlockingPlanAlert,
        allowEscapeKey: !isBlockingPlanAlert,
        allowEnterKey: !isBlockingPlanAlert,
        backdrop: true,
        customClass: {
            confirmButton: 'btn btn-primary'
        }
    });
});
</script>
@endif
@if(request()->attributes->get('company_archive_read_only'))
<script src="{{ asset('js/company-archive-readonly.js') }}?v={{ @filemtime(public_path('js/company-archive-readonly.js')) }}"></script>
@endif
</body>

</html>
