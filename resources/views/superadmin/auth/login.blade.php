<!DOCTYPE html>
<html lang="en">

<head>
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Super Admin Login</title>
    <!-- base:css -->
    <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/typicons.font/font/typicons.css') }}">
    <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/mdi/css/materialdesignicons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/css/vendor.bundle.base.css') }}">
    <!-- endinject -->
    <!-- plugin css for this page -->
    <!-- End plugin css for this page -->
    <!-- inject:css -->
    <link rel="stylesheet" href="{{ asset('celestial/assets/css/vertical-layout-dark/style.css') }}">
    <!-- endinject -->
    <link rel="stylesheet" href="{{ asset('celestial/assets/images/favicon.png') }}">
    <style>
        .auth.content-wrapper {
            min-height: 100vh;
            background: radial-gradient(ellipse at top, #253356 0%, #141a2b 55%, #101522 100%);
        }
        .superadmin-card {
            background: #1c2438;
            border: 1px solid #37435d;
            border-top: 3px solid #e3b762;
            border-radius: 18px;
            box-shadow: 0 24px 70px rgba(0, 0, 0, .28);
            margin: 32px 0;
        }
        .superadmin-badge {
            display: inline-block;
            color: #f0cc89;
            background: rgba(227, 183, 98, .1);
            border: 1px solid rgba(227, 183, 98, .3);
            border-radius: 20px;
            padding: 7px 14px;
            font-size: 11px;
            letter-spacing: 1.5px;
            margin-bottom: 16px;
        }
        .superadmin-card h4 { color: #fff; font-size: 25px; }
        .superadmin-card .form-control { border-color: #495773; border-radius: 8px; color: #fff; }
        .superadmin-card .form-control:focus { border-color: #e3b762; box-shadow: 0 0 0 3px rgba(227, 183, 98, .15); }
        .superadmin-card .auth-form-btn { background: #e3b762; border-color: #e3b762; color: #172035; border-radius: 8px; }
        .superadmin-card .auth-form-btn:hover { background: #f0cc89; border-color: #f0cc89; }
        .superadmin-footer { color: #aab6cc; font-size: 12px; border-top: 1px solid #37435d; padding-top: 20px; }
        .superadmin-login-logo-wrap {
            margin-bottom: 8px !important;
            text-align: center;
            line-height: 0;
        }

        .auth .brand-logo img.superadmin-login-logo,
        .superadmin-login-logo {
            width: 340px !important;
            max-width: 100% !important;
            height: auto !important;
            max-height: none !important;
            aspect-ratio: 1319 / 729;
            object-fit: contain;
            display: block;
            margin-left: auto;
            margin-right: auto;
        }

        @media (max-width: 575.98px) {
            .auth .brand-logo img.superadmin-login-logo,
            .superadmin-login-logo {
                width: 280px !important;
            }
        }
    </style>
</head>

<body>
    <div class="container-scroller">
        <div class="container-fluid page-body-wrapper full-page-wrapper">
            <div class="content-wrapper d-flex align-items-center auth px-0">
                <div class="row w-100 mx-0">
                    <div class="col-lg-4 mx-auto">
                        <div class="auth-form-transparent superadmin-card text-left py-5 px-4 px-sm-5">
                            <div class="brand-logo superadmin-login-logo-wrap">
                                <img src="{{ asset('celestial/assets/images/ornasphere-auth-logo.svg') }}?v={{ @filemtime(public_path('celestial/assets/images/ornasphere-auth-logo.svg')) }}" alt="logo" class="superadmin-login-logo">
                            </div>
                            <div class="text-center"><span class="superadmin-badge">SUPERADMIN PORTAL</span></div>
                            <h4>Administration sign in</h4>
                            <h6 class="fw-light mb-4">Manage companies and platform settings.</h6>
                            <form method="POST" action="{{ route('superadmin.login.store') }}">
                                @csrf
                                <div class="form-group">
                                    <label for="exampleInputEmail1">Admin email</label>
                                    <input type="email" name="email" class="form-control form-control-lg" id="exampleInputEmail1" placeholder="Enter your admin email" autocomplete="username" value="{{ old('email') }}" required>
                                </div>
                                <div class="form-group">
                                    <label for="exampleInputPassword1">Password</label>
                                    <input type="password" name="password" class="form-control form-control-lg" id="exampleInputPassword1" placeholder="Enter your password" autocomplete="current-password" required>
                                </div>
                                <div class="mt-3 d-grid gap-2">
                                    <button type="submit" class="btn btn-primary btn-lg fw-medium auth-form-btn">Sign in as Superadmin</button>
                                </div>
                                <div class="my-2 d-flex justify-content-between align-items-center">
                                    <div class="form-check">
                                        <label class="form-check-label text-muted">
                                            <input type="checkbox" class="form-check-input">
                                            Keep me signed in
                                        </label>
                                    </div>
                                    <a href="#" class="auth-link text-light">Forgot password?</a>
                                </div>
                                <div class="text-center mt-4 superadmin-footer">
                                    Authorized administrators only.<br>Use your company login to access a company account.
                                </div>
                            </form>
                            @if ($errors->any())
                            <p style="color:red">{{ $errors->first() }}</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            <!-- content-wrapper ends -->
        </div>
        <!-- page-body-wrapper ends -->
    </div>
    <!-- container-scroller -->
    <!-- base:js -->
    <script src="{{ asset('celestial/assets/vendors/js/vendor.bundle.base.js') }}"></script>

    <!-- endinject -->
    <!-- inject:js -->
    <script src="{{ asset('celestial/assets/js/off-canvas.js') }}"></script>
    <script src="{{ asset('celestial/assets/js/hoverable-collapse.js') }}"></script>
    <script src="{{ asset('celestial/assets/js/template.js') }}"></script>
    <script src="{{ asset('celestial/assets/js/settings.js') }}"></script>
    <script src="{{ asset('celestial/assets/js/todolist.js') }}"></script>
    <!-- endinject -->
</body>

</html>
