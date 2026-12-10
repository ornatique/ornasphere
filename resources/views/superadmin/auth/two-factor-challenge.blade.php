<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Superadmin Two-Factor Verification</title>

    {{-- CSS --}}
    <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/typicons.font/font/typicons.css') }}">
    <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/mdi/css/materialdesignicons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('celestial/assets/vendors/css/vendor.bundle.base.css') }}">
    <link rel="stylesheet" href="{{ asset('celestial/assets/css/vertical-layout-dark/style.css') }}">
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

        .auth .brand-logo img.two-factor-logo,
        .two-factor-logo {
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

        .two-factor-logo-wrap {
            margin-bottom: 8px !important;
            text-align: center;
            line-height: 0;
        }

        .two-factor-panel {
            text-align: center;
        }

        @media (max-width: 575.98px) {
            .auth .brand-logo img.two-factor-logo,
            .two-factor-logo {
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

                    <div class="auth-form-transparent superadmin-card py-5 px-4 px-sm-5 two-factor-panel">

                        <div class="brand-logo two-factor-logo-wrap">
                            <img src="{{ asset('celestial/assets/images/ornasphere-auth-logo.svg') }}?v={{ @filemtime(public_path('celestial/assets/images/ornasphere-auth-logo.svg')) }}" alt="logo" class="two-factor-logo">
                        </div>

                        <div><span class="superadmin-badge">SUPERADMIN PORTAL</span></div><h4>Verify your identity</h4>
                        <h6 class="fw-light">Enter the 6-digit code from Google Authenticator.</h6>

                        <form method="POST" action="/superadmin/two-factor-challenge">
                            @csrf

                            <div class="form-group mt-4">
                                <input type="text"
                                       name="code" aria-label="6-digit verification code"
                                       class="form-control form-control-lg text-center js-otp-code"
                                       placeholder="Enter 6 digit OTP"
                                       inputmode="numeric"
                                       pattern="[0-9]{6}"
                                       autocomplete="one-time-code"
                                       maxlength="6"
                                       required>
                            </div>

                            <div class="mt-3 d-grid gap-2">
                                <button type="submit"
                                        class="btn btn-primary btn-lg fw-medium auth-form-btn">
                                    Verify and continue
                                </button>
                            </div>
                        </form>
                        <div class="superadmin-footer mt-4">Superadmin account verification</div>

                        @if ($errors->any())
                            <div class="alert alert-danger mt-3 text-center">
                                {{ $errors->first() }}
                            </div>
                        @endif

                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

{{-- JS --}}
<script src="{{ asset('celestial/assets/vendors/js/vendor.bundle.base.js') }}"></script>
<script src="{{ asset('celestial/assets/js/off-canvas.js') }}"></script>
<script src="{{ asset('celestial/assets/js/template.js') }}"></script>
<script>
    document.querySelectorAll('.js-otp-code').forEach(function(input) {
        input.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 6);
        });
    });
</script>

</body>
</html>
