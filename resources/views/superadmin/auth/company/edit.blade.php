@extends('layout.admin')

@section('content')
@php
    $defaultCompanyLogo = asset('celestial/assets/images/ornasphere-auth-logo.png') . '?v=' . @filemtime(public_path('celestial/assets/images/ornasphere-auth-logo.png'));
    $previewLogo = $company->company_logo_url ?: $defaultCompanyLogo;
    if ($company->company_logo && !str_contains($previewLogo, '?')) {
        $previewLogo .= '?v=' . optional($company->updated_at)->timestamp;
    }
@endphp

<div class="content-wrapper">
    <div class="row">
        <div class="col-12 grid-margin">
            <div class="card company-form-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <h3 class="mb-1">Edit Company</h3>
                        <p class="mb-0 text-muted">Update company account and admin login details.</p>
                    </div>
                    <a href="{{ route('superadmin.companies.index') }}" class="btn btn-info">Back</a>
                </div>

                <form method="POST" enctype="multipart/form-data" action="{{ route('superadmin.companies.update', $company->id) }}">
                    @csrf
                    @method('PUT')

                    <div class="card-body">
                        @if ($errors->has('error'))
                            <div class="alert alert-danger">{{ $errors->first('error') }}</div>
                        @endif

                        <div class="company-form-section">
                            <div class="section-heading">
                                <h5>Company Details</h5>
                                <span>Basic company profile and access limit</span>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Company Name <span class="text-danger">*</span></label>
                                        <input type="text" name="name" value="{{ old('name', $company->name) }}" class="form-control @error('name') is-invalid @enderror" placeholder="Enter company name">
                                        @error('name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Company Email <span class="text-danger">*</span></label>
                                        <input type="email" name="email" value="{{ old('email', $company->email) }}" class="form-control @error('email') is-invalid @enderror" placeholder="company@example.com">
                                        @error('email')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>User Allow <span class="text-danger">*</span></label>
                                        <input type="number" min="1" name="max_users" value="{{ old('max_users', $company->max_users) }}" class="form-control @error('max_users') is-invalid @enderror">
                                        @error('max_users')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Plan <span class="text-danger">*</span></label>
                                        <select name="plan" class="form-select @error('plan') is-invalid @enderror">
                                            <option value="">Select Plan</option>
                                            <option value="trial" {{ old('plan', $company->plan) === 'trial' ? 'selected' : '' }}>10-day Trial</option>
                                            <option value="yearly" {{ old('plan', $company->plan) === 'yearly' ? 'selected' : '' }}>Yearly</option>
                                            @foreach([2, 3, 4, 5] as $years)
                                                <option value="{{ $years }}_years" {{ old('plan', $company->plan) === $years . '_years' ? 'selected' : '' }}>{{ $years }} Years</option>
                                            @endforeach
                                            <option value="custom" {{ old('plan', $company->plan) === 'custom' ? 'selected' : '' }}>Custom Dates</option>
                                        </select>
                                        @error('plan')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Status</label>
                                        <select name="status" class="form-select @error('status') is-invalid @enderror">
                                            <option value="1" {{ old('status', (string) (int) $company->status) == '1' ? 'selected' : '' }}>Active</option>
                                            <option value="0" {{ old('status', (string) (int) $company->status) == '0' ? 'selected' : '' }}>Inactive</option>
                                        </select>
                                        @error('status')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Company Logo</label>
                                        <input type="file" name="company_logo" accept="image/png,image/jpeg,image/webp" class="form-control @error('company_logo') is-invalid @enderror" id="companyLogoInput">
                                        @error('company_logo')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <small class="text-muted">Leave blank to keep current logo. JPG, PNG, WEBP. Max 2MB.</small>
                                    </div>
                                </div>
                            </div>

                            <div class="row" id="customPlanDates" style="display:none">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="planStartDate">Plan From Date</label>
                                        <input type="date" id="planStartDate" name="plan_start_date" value="{{ old('plan_start_date', optional($company->plan_started_at)->format('Y-m-d')) }}" class="form-control @error('plan_start_date') is-invalid @enderror">
                                        @error('plan_start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="planEndDate">Plan To Date</label>
                                        <input type="date" id="planEndDate" name="plan_end_date" value="{{ old('plan_end_date', optional($company->plan_expires_at)->format('Y-m-d')) }}" class="form-control @error('plan_end_date') is-invalid @enderror">
                                        @error('plan_end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="company-form-section">
                            <div class="section-heading">
                                <h5>Admin Login Details</h5>
                                <span>Leave password blank to keep current password</span>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Admin Name</label>
                                        <input type="text" name="admin_name" value="{{ old('admin_name', optional($adminUser)->name) }}" class="form-control @error('admin_name') is-invalid @enderror" placeholder="Default: Company Name Admin">
                                        @error('admin_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="logo-preview-box">
                                        <img id="companyLogoPreview" src="{{ $previewLogo }}" alt="Company Logo Preview" onerror="this.onerror=null;this.src='{{ $defaultCompanyLogo }}';">
                                        <div>
                                            <strong>Logo Preview</strong>
                                            <p class="mb-0 text-muted">Selected logo will appear on company list.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Admin Password</label>
                                        <input type="password" name="admin_password" autocomplete="new-password" class="form-control @error('admin_password') is-invalid @enderror" placeholder="Leave blank to keep current password">
                                        @error('admin_password')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Confirm Password</label>
                                        <input type="password" name="admin_password_confirmation" autocomplete="new-password" class="form-control" placeholder="Re-enter admin password">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="company-form-section">
                            <div class="section-heading">
                                <h5>Address</h5>
                                <span>Optional company location details</span>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Address 1</label>
                                        <input type="text" name="address_1" id="address_1" value="{{ old('address_1', $company->address_1) }}" class="form-control @error('address_1') is-invalid @enderror">
                                        @error('address_1')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Address 2</label>
                                        <input type="text" name="address_2" value="{{ old('address_2', $company->address_2) }}" class="form-control">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>City</label>
                                        <input type="text" name="city" id="city" value="{{ old('city', $company->city) }}" class="form-control @error('city') is-invalid @enderror">
                                        @error('city')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>State</label>
                                        <input type="text" name="state" id="state" value="{{ old('state', $company->state) }}" class="form-control @error('state') is-invalid @enderror">
                                        @error('state')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Postcode</label>
                                        <input type="text" name="postcode" id="postcode" value="{{ old('postcode', $company->postcode) }}" class="form-control @error('postcode') is-invalid @enderror">
                                        @error('postcode')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Country</label>
                                        <select name="country" id="country" class="form-select @error('country') is-invalid @enderror">
                                            <option value="">Select Country</option>
                                            <option value="America" {{ old('country', $company->country) == 'America' ? 'selected' : '' }}>America</option>
                                            <option value="India" {{ old('country', $company->country ?: 'India') == 'India' ? 'selected' : '' }}>India</option>
                                            <option value="Italy" {{ old('country', $company->country) == 'Italy' ? 'selected' : '' }}>Italy</option>
                                            <option value="Russia" {{ old('country', $company->country) == 'Russia' ? 'selected' : '' }}>Russia</option>
                                            <option value="Britain" {{ old('country', $company->country) == 'Britain' ? 'selected' : '' }}>Britain</option>
                                        </select>
                                        @error('country')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    @include('superadmin.auth.company.allowed_modules')
                    <div class="form-group company-pricing-panel">
                        <input type="hidden" name="wholesale_price_enabled" value="0">
                        <label><input type="checkbox" name="wholesale_price_enabled" value="1" @checked(old('wholesale_price_enabled', $company->wholesale_price_enabled ?? false))> Enable Wholesale Price</label>
                        <small class="d-block">Use Wholesale Price for new approvals and sales. Branches inherit this setting. Stickers use Sale Price.</small>
                    </div>
                    <div class="card-footer d-flex justify-content-end gap-2">
                        <a href="{{ route('superadmin.companies.index') }}" class="btn btn-info">Back</a>
                        <button type="submit" class="btn btn-primary">Update Company</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .company-form-card .card-header {
        padding: 22px 26px;
    }

    .company-form-card .card-body {
        padding: 26px;
    }

    .company-form-section {
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 8px;
        padding: 22px;
        margin-bottom: 22px;
        background: rgba(255, 255, 255, 0.02);
    }

    .section-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        margin-bottom: 18px;
        padding-bottom: 14px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    .section-heading h5 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        color: #fff;
    }

    .section-heading span {
        color: #9aa3b2;
        font-size: 13px;
    }

    .company-form-card label {
        color: #cbd3df;
        font-weight: 600;
        margin-bottom: 8px;
    }

    .logo-preview-box {
        min-height: 88px;
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 14px 16px;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 8px;
        background: rgba(0, 0, 0, 0.08);
    }

    .logo-preview-box img {
        width: 58px;
        height: 58px;
        border-radius: 8px;
        object-fit: cover;
        background: #fff;
    }

    @media (max-width: 767px) {
        .section-heading {
            align-items: flex-start;
            flex-direction: column;
        }
    }
</style>
@endpush

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const planSelect = document.querySelector('select[name="plan"]');
        const customPlanDates = document.getElementById('customPlanDates');
        const planStartDate = document.getElementById('planStartDate');
        const planEndDate = document.getElementById('planEndDate');

        function syncCustomPlanFields() {
            const isCustom = planSelect && planSelect.value === 'custom';
            if (customPlanDates) customPlanDates.style.display = isCustom ? '' : 'none';
            if (planStartDate) planStartDate.required = !!isCustom;
            if (planEndDate) planEndDate.required = !!isCustom;
        }

        if (planSelect) {
            planSelect.addEventListener('change', syncCustomPlanFields);
            syncCustomPlanFields();
        }

        const input = document.getElementById('companyLogoInput');
        const preview = document.getElementById('companyLogoPreview');
        const fallbackLogo = @json($defaultCompanyLogo);

        if (!input || !preview) {
            return;
        }

        input.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) {
                preview.src = fallbackLogo;
                return;
            }

            preview.src = URL.createObjectURL(file);
        });
    });
</script>
@endpush

@include('superadmin.auth.company.partials.address_autofill')
