<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkerAllowedDevice;
use App\Models\WorkerAccessLog;
use App\Services\CompanyPlanService;
use App\Services\OfficeAccessGuard;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;

class AuthController extends Controller
{
    private function twoFactorSetupRequired()
    {
        return response()->json([
            'success' => false,
            'code' => 'TWO_FACTOR_SETUP_REQUIRED',
            'message' => 'Two-factor authentication was reset or has not been set up. Your old code cannot be used. Log in to the ERP website, scan the new QR code and verify it, then log in to the app again.',
            'otp_required' => false,
            'setup_required' => true,
            'action' => 'setup_2fa_on_web',
        ], 403);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'company_id' => 'nullable|integer',
            'company_slug' => 'nullable|string|max:255',
        ]);

        $users = User::with('company')
            ->where('email', $request->email)
            ->when($request->filled('company_id'), function ($query) use ($request) {
                $query->where('company_id', (int) $request->input('company_id'));
            })
            ->when($request->filled('company_slug'), function ($query) use ($request) {
                $query->whereHas('company', function ($companyQuery) use ($request) {
                    $companyQuery->where('slug', (string) $request->input('company_slug'));
                });
            })
            ->get();

        $matchedUsers = $users
            ->filter(fn($candidate) => Hash::check($request->password, $candidate->password))
            ->values();

        if (
            !$request->filled('company_id')
            && !$request->filled('company_slug')
            && $matchedUsers->count() > 1
        ) {
            return response()->json([
                'success' => false,
                'code' => 'COMPANY_SELECTION_REQUIRED',
                'message' => 'Multiple companies use these credentials. Please select a company and log in again.',
                'companies' => $matchedUsers
                    ->filter(fn($candidate) => $candidate->company)
                    ->map(fn($candidate) => [
                        'id' => (int) $candidate->company->id,
                        'name' => $candidate->company->name,
                        'slug' => $candidate->company->slug,
                    ])
                    ->values(),
            ], 422);
        }

        $user = $matchedUsers->first();

        if (!$user) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        if (!\App\Services\CompanyBranches::isActive($user->company)) {
            return response()->json(['message' => 'Company inactive'], 403);
        }

        $planStatus = $this->companyPlanStatus($user->company);
        if ($planStatus['expired']) return response()->json(['success'=>false,'code'=>$planStatus['code'],'message'=>$planStatus['alert']['message'],'plan_alert'=>$planStatus['alert']],403);

        if ($user->is_active != 1) {
            return response()->json(['message' => 'User inactive'], 403);
        }

        if (!$user->two_factor_enabled || empty($user->two_factor_secret)) {
            return $this->twoFactorSetupRequired();
        }

        return response()->json([
            'otp_required' => true,
            'user_id' => $user->id,
            'company' => [
                'id' => (int) $user->company->id,
                'name' => $user->company->name,
                'slug' => $user->company->slug,
                'company_logo' => $user->company->company_logo,
                'company_logo_url' => $this->companyLogoUrl($user->company->company_logo),
                'plan' => $user->company->plan,
                'plan_started_at' => $planStatus['started_at'],
                'plan_expires_at' => $planStatus['expires_at'],
                'plan_expired' => $planStatus['expired'],
                'plan_alert' => CompanyPlanService::popupAlert($planStatus),
                'trial_countdown' => $planStatus['trial_countdown'] ?? null,
                'allowed_modules' => \App\Services\CompanyModules::allowed($user->company),
                'wholesale_price_enabled' => \App\Services\WholesalePrice::enabled($user->company),
            ],
        ]);
    }

    public function verifyOtp(Request $request, OfficeAccessGuard $officeAccessGuard)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'otp' => 'required|digits:6',
            'device_id' => 'nullable|string|max:191',
            'device_name' => 'nullable|string|max:255',
            'platform' => 'nullable|string|max:100',
            'app_version' => 'nullable|string|max:100',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $user = User::find($request->user_id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }
        if (!\App\Services\CompanyBranches::isActive($user->company) || (int) $user->is_active !== 1) {
            return response()->json(['success'=>false, 'message'=>'Company or user inactive. Contact administrator.'], 403);
        }

        // A reset clears the secret while an app may still have its OTP screen open.
        // Never pass a missing secret into the authenticator library.
        if (!$user->two_factor_enabled || empty($user->two_factor_secret)) {
            return $this->twoFactorSetupRequired();
        }

        $google2fa = new Google2FA();

        $valid = $google2fa->verifyKey(
            $user->two_factor_secret,
            $request->otp
        );

        if (!$valid) {
            return response()->json([
                'success' => false,
                'code' => 'INVALID_OTP',
                'message' => 'Invalid or expired OTP. Enter the current code from your authenticator.',
            ], 401);
        }

        $device = null;
        $deviceId = $officeAccessGuard->deviceId($request);
        $latitude = $officeAccessGuard->coordinate($request, 'latitude', 'X-Latitude');
        $longitude = $officeAccessGuard->coordinate($request, 'longitude', 'X-Longitude');

        if ($deviceId !== '' && $user->company_id) {
            $device = WorkerAllowedDevice::firstOrCreate(
                [
                    'company_id' => $user->company_id,
                    'user_id' => $user->id,
                    'device_id' => $deviceId,
                ],
                ['status' => WorkerAllowedDevice::STATUS_PENDING]
            );

            $devicePayload = [
                'device_name' => $request->input('device_name') ?: $request->header('X-Device-Name') ?: $device->device_name,
                'platform' => $request->input('platform') ?: $request->header('X-Platform') ?: $device->platform,
                'app_version' => $request->input('app_version') ?: $request->header('X-App-Version') ?: $device->app_version,
                'last_seen_at' => now(),
            ];

            $deviceLocationColumnsExist = Schema::hasColumn('worker_allowed_devices', 'last_latitude')
                && Schema::hasColumn('worker_allowed_devices', 'last_longitude');

            if ($deviceLocationColumnsExist) {
                $devicePayload['last_latitude'] = $latitude ?? $device->last_latitude;
                $devicePayload['last_longitude'] = $longitude ?? $device->last_longitude;
            }

            $device->forceFill($devicePayload)->save();
        }

        WorkerAccessLog::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'device_id' => $deviceId !== '' ? $deviceId : null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'distance_meters' => null,
            'status' => 'allowed',
            'reason' => 'otp_verified',
            'path' => '/' . ltrim($request->path(), '/'),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        $newToken = $user->createToken('api-token');
        $token = $newToken->plainTextToken;
        $plainDeviceName = $request->input('device_name') ?: $request->header('X-Device-Name');
        $plainPlatform = $request->input('platform') ?: $request->header('X-Platform');

        $user->forceFill([
            'active_api_token_id' => $newToken->accessToken->id,
            'active_device_id' => $deviceId !== '' ? $deviceId : null,
            'active_device_name' => $plainDeviceName ? substr((string) $plainDeviceName, 0, 255) : null,
            'active_platform' => $plainPlatform ? substr((string) $plainPlatform, 0, 100) : null,
            'active_login_at' => now(),
        ])->save();

        $planStatus = $this->companyPlanStatus($user->company);
        if ($planStatus['expired']) return response()->json(['success'=>false,'code'=>$planStatus['code'],'message'=>$planStatus['alert']['message'],'plan_alert'=>$planStatus['alert']],403);

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
            'device' => $device ? [
                'id' => (int) $device->id,
                'device_id' => $device->device_id,
                'status' => $device->status,
                'is_approved' => $device->isApproved(),
                'last_latitude' => $deviceLocationColumnsExist ? $device->last_latitude : null,
                'last_longitude' => $deviceLocationColumnsExist ? $device->last_longitude : null,
            ] : null,
            'mobile_access_allowed' => $officeAccessGuard->isMobileAccessAllowed($user),
            'office_access' => [
                'allowed' => true,
                'reason' => 'otp_location_check_skipped',
                'distance_meters' => null,
                'allowed_radius_meters' => null,
            ],
            'company' => [
                'id' => (int) optional($user->company)->id,
                'name' => optional($user->company)->name,
                'slug' => optional($user->company)->slug,
                'company_logo' => optional($user->company)->company_logo,
                'company_logo_url' => $this->companyLogoUrl(optional($user->company)->company_logo),
                'plan' => optional($user->company)->plan,
                'plan_started_at' => $planStatus['started_at'],
                'plan_expires_at' => $planStatus['expires_at'],
                'plan_expired' => $planStatus['expired'],
                'plan_alert' => CompanyPlanService::popupAlert($planStatus),
                'trial_countdown' => $planStatus['trial_countdown'] ?? null,
                'allowed_modules' => \App\Services\CompanyModules::allowed($user->company),
                'wholesale_price_enabled' => \App\Services\WholesalePrice::enabled($user->company),
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user && $token && (int) $user->active_api_token_id === (int) $token->id) {
            $user->forceFill([
                'active_api_token_id' => null,
                'active_device_id' => null,
                'active_device_name' => null,
                'active_platform' => null,
            ])->save();
        }

        $token?->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request)
    {
        $user = $request->user()->loadMissing(['roles:id,name', 'company']);
        $basePermissions = $this->basePermissionsForUser($user);
        $expandedPermissions = $basePermissions->flatMap(function ($permissionName) {
            $name = (string) $permissionName;

            if (!str_ends_with($name, '-manage')) {
                return [$name];
            }

            $module = substr($name, 0, -strlen('-manage'));

            return [
                $name,
                $module . '-view',
                $module . '-create',
                $module . '-edit',
                $module . '-delete',
            ];
        })->unique()->values();
        $expandedPermissions = $expandedPermissions
            ->filter(fn ($name) => \App\Services\CompanyModules::permissionAllowed($user->company, (string) $name))
            ->reject(fn ($permissionName) => $this->isDeprecatedPermission((string) $permissionName))
            ->values();

        $profile = $this->profilePayload($user, $expandedPermissions);
        $userData = $user->append('profile_image_url')->toArray();
        $userData['company'] = $profile['company'];

        return response()->json([
            'success' => true,
            'data' => $userData,
            'profile' => $profile,
            'company' => $profile['company'],
            'plan_alert' => $profile['company']['plan_alert'] ?? null,
            'role_names' => $user->roles->pluck('name')->values(),
            'permissions' => $expandedPermissions,
        ]);
    }

    public function profile(Request $request)
    {
        $user = $request->user()->loadMissing(['roles:id,name', 'company']);
        $basePermissions = $this->basePermissionsForUser($user);
        $expandedPermissions = $basePermissions->flatMap(function ($permissionName) {
            $name = (string) $permissionName;

            if (!str_ends_with($name, '-manage')) {
                return [$name];
            }

            $module = substr($name, 0, -strlen('-manage'));

            return [
                $name,
                $module . '-view',
                $module . '-create',
                $module . '-edit',
                $module . '-delete',
            ];
        })->unique()->values();
        $expandedPermissions = $expandedPermissions
            ->filter(fn ($name) => \App\Services\CompanyModules::permissionAllowed($user->company, (string) $name))
            ->reject(fn ($permissionName) => $this->isDeprecatedPermission((string) $permissionName))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $this->profilePayload($user, $expandedPermissions),
        ]);
    }

    private function profilePayload(User $user, $permissions): array
    {
        $company = $user->company;
        $planStatus = $this->companyPlanStatus($company);

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'role_names' => $user->roles->pluck('name')->values(),
            'permissions' => $permissions,
            'is_active' => (bool) $user->is_active,
            'mobile_access_allowed' => $this->mobileAccessAllowed($user),
            'status' => $user->is_active ? 'Active' : 'Inactive',
            'profile_image' => $user->profile_image,
            'profile_image_url' => $this->safeProfileImageUrl($user),
            'avatar_initials' => $this->initials($user->name),
            'can_manage_branches' => \App\Services\CompanyBranches::canManage($user),
            'parent_company_id' => $company?->parent_company_id,
            'person_code' => $user->person_code,
            'mobile_no' => $user->mobile_no,
            'phone_no' => $user->phone_no,
            'city' => $user->city,
            'address' => $user->address,
            'area' => $user->area,
            'landmark' => $user->landmark,
            'pincode' => $user->pincode,
            'contact_person1_name' => $user->contact_person1_name,
            'contact_person1_phone' => $user->contact_person1_phone,
            'contact_person2_name' => $user->contact_person2_name,
            'contact_person2_phone' => $user->contact_person2_phone,
            'gst_no' => $user->gst_no,
            'pan_no' => $user->pan_no,
            'aadhaar_no' => $user->aadhaar_no,
            'hallmark_license_no' => $user->hallmark_license_no,
            'birth_date' => $this->formatDate($user->birth_date),
            'anniversary_date' => $this->formatDate($user->anniversary_date),
            'reference' => $user->reference,
            'remarks' => $user->remarks,
            'created_at' => optional($user->created_at)->toDateTimeString(),
            'created_at_view' => $this->formatDateTime($user->created_at),
            'updated_at' => optional($user->updated_at)->toDateTimeString(),
            'updated_at_view' => $this->formatDateTime($user->updated_at),
            'company' => $company ? [
                'id' => (int) $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'email' => $company->email,
                'company_logo' => $company->company_logo,
                'company_logo_url' => $this->companyLogoUrl($company->company_logo),
                'max_users' => $company->max_users,
                'plan' => $company->plan,
                'plan_started_at' => $planStatus['started_at'],
                'plan_started_at_view' => $planStatus['started_at_view'],
                'plan_expires_at' => $planStatus['expires_at'],
                'plan_expires_at_view' => $planStatus['expires_at_view'],
                'plan_expired' => $planStatus['expired'],
                'plan_days_remaining' => $planStatus['days_remaining'],
                'plan_alert' => CompanyPlanService::popupAlert($planStatus),
                'trial_countdown' => $planStatus['trial_countdown'] ?? null,
                'allowed_modules' => \App\Services\CompanyModules::allowed($user->company),
                'wholesale_price_enabled' => \App\Services\WholesalePrice::enabled($user->company),
                'address_1' => $company->address_1,
                'address_2' => $company->address_2,
                'city' => $company->city,
                'state' => $company->state,
                'postcode' => $company->postcode,
                'country' => $company->country,
                'status' => $company->status == 1 ? 'Active' : 'Inactive',
            ] : null,
        ];
    }

    private function companyPlanStatus($company): array
    {
        if (!$company) {
            return [
                'started_at' => null,
                'started_at_view' => null,
                'expires_at' => null,
                'expires_at_view' => null,
                'expired' => false,
                'days_remaining' => null,
                'alert' => null,
            ];
        }

        return CompanyPlanService::status($company);
    }

    private function mobileAccessAllowed(User $user): bool
    {
        return app(OfficeAccessGuard::class)->isMobileAccessAllowed($user);
    }

    private function safeProfileImageUrl(User $user): ?string
    {
        $rawPath = trim((string) ($user->profile_image ?? ''));
        if ($rawPath === '') {
            return null;
        }

        $path = ltrim($rawPath, '/');
        if (str_starts_with($path, 'public/')) {
            $path = substr($path, 7);
        }

        if (file_exists(public_path($path))) {
            return asset('public/' . $path);
        }

        if (file_exists(storage_path('app/public/' . $path))) {
            return asset('storage/' . $path);
        }

        return null;
    }

    private function companyLogoUrl(?string $rawPath): ?string
    {
        $defaultLogo = asset('celestial/assets/images/ornasphere-auth-logo.png') . '?v=' . @filemtime(public_path('celestial/assets/images/ornasphere-auth-logo.png'));
        $rawPath = trim((string) $rawPath);
        if ($rawPath === '') {
            return $defaultLogo;
        }

        if (preg_match('/^https?:\/\//i', $rawPath)) {
            return $rawPath;
        }

        $path = ltrim($rawPath, '/');
        if (str_starts_with($path, 'public/')) {
            $path = substr($path, 7);
        }

        if (file_exists(public_path($path))) {
            return asset($path);
        }

        if (str_starts_with($path, 'storage/')) {
            return asset($path);
        }

        if (file_exists(storage_path('app/public/' . $path))) {
            return asset('storage/' . $path);
        }

        if (str_starts_with($path, 'uploads/') || str_starts_with($path, 'celestial/')) {
            return asset($path);
        }

        return $defaultLogo;
    }

    private function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name));
        $parts = array_values(array_filter($parts));

        if (empty($parts)) {
            return 'U';
        }

        $first = strtoupper(substr($parts[0], 0, 1));
        $second = isset($parts[1]) ? strtoupper(substr($parts[1], 0, 1)) : '';

        return $first . $second;
    }

    private function formatDate($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return date('d-m-Y', strtotime((string) $value));
    }

    private function formatDateTime($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return date('d-m-Y / h:i A', strtotime((string) $value));
    }

    private function basePermissionsForUser(User $user)
    {
        if ($user->hasRole('company_admin')) {
            $this->ensureWebPermissions();

            return collect($this->defaultPermissionModules())
                ->flatMap(function ($module) {
                    return collect($this->actionsForModule($module))->map(fn ($action) => "{$module}-{$action}");
                })
                ->values();
        }

        return $user->getAllPermissions()->pluck('name')->values();
    }

    private function ensureWebPermissions(): void
    {
        if (\App\Services\CompanyArchiveGate::readOnlyRequest()) return;
        foreach ($this->defaultPermissionModules() as $module) {
            foreach ($this->actionsForModule($module) as $action) {
                $permission = Permission::firstOrCreate([
                    'name' => "{$module}-{$action}",
                    'guard_name' => 'web',
                ]);

                if ($permission->company_id !== null) {
                    $permission->company_id = null;
                    $permission->save();
                }
            }
        }
    }

    private function defaultPermissionModules(): array
    {
        return [
            'dashboard',
            'user',
            'category-person',
            'role',
            'permission',
            'notification',
            'app-theme',
            'office-access',
            'person',
            'jobwork-issue',
            'jobwork-receive',
            'item',
            'item-set',
            'stock-gallery',
            'bullion',
            'gst-search',
            'label-config',
            'label-print',
            'other-charge',
            'production-cost',
            'labour-formula',
            'production-step',
            'vacuum-buch',
            'vacuum-process',
            'vacuum-voucher',
            'vacuum-live-dashboard',
            'casting-heating',
            'casting-metal-issue',
            'casting-release',
            'tree-cutting-office',
            'tree-cutting-issue',
            'tree-cutting-receive',
            'casting-sorting',
            'voucher-history',
            'sale',
            'sale-advance',
            'approval',
            'approval-return',
            'report-sales-summary',
            'report-purchase-receiver-summary',
            'report-stock-position',
            'report-approval-outstanding',
            'report-approval-return-register',
            'report-approval-summary',
            'report-outstanding-amount',
            'report-party-cr-dr',
            'report-barcode-history',
            'report-worker-loss',
            'report-visiting-cards',
        ];
    }

    private function isDeprecatedPermission(string $permissionName): bool
    {
        return str_starts_with($permissionName, 'return-')
            || str_starts_with($permissionName, 'customer-');
    }

    private function actionsForModule(string $module): array
    {
        return in_array($module, ['dashboard', 'notification', 'vacuum-live-dashboard', 'report-party-cr-dr', 'report-approval-summary', 'report-approval-return-register'], true)
            ? ['view']
            : ['view', 'create', 'edit', 'delete', 'manage'];
    }
}
