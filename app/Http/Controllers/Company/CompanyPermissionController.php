<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Permission;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class CompanyPermissionController extends Controller
{
    public function index(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $this->ensureWebPermissions($company->id);

        if ($request->ajax()) {
            $permissions = Permission::where('guard_name', 'web')
                ->whereIn('id', \App\Services\CompanyModules::permissionIds($company))
                ->where(function ($q) use ($company) {
                    $q->whereNull('company_id')
                        ->orWhere('company_id', $company->id);
                })
                ->where(function ($q) {
                    foreach ($this->deprecatedPermissionModules() as $module) {
                        $q->where('name', 'not like', "{$module}-%");
                    }
                })
                ->withCount('roles');

            return DataTables::of($permissions)
                ->addIndexColumn()

                ->editColumn('name', function ($permission) {
                    return $this->displayPermissionName((string) $permission->name);
                })

                ->addColumn('roles_count', function ($permission) {
                    return $permission->roles_count;
                })

                ->addColumn('action', function ($permission) use ($company) {
                    $encryptedId = encrypt($permission->id);

                    $editUrl = route('company.permissions.edit', [
                        $company->slug,
                        $encryptedId
                    ]);

                    $deleteUrl = route('company.permissions.destroy', [
                        $company->slug,
                        $encryptedId
                    ]);

                    $deleteBtn = $permission->roles_count > 0
                        ? '<button class="btn btn-sm btn-secondary" disabled>In Use</button>'
                        : '<form method="POST" action="' . $deleteUrl . '" style="display:inline">
                        ' . csrf_field() . method_field('DELETE') . '
                        <button class="btn btn-sm btn-danger"
                            onclick="return confirm(\'Delete this permission?\')">
                            Delete
                        </button>
                       </form>';

                    return '
                    <a href="' . $editUrl . '" class="btn btn-sm btn-primary">Edit</a>
                    ' . $deleteBtn . '
                ';
                })

                ->rawColumns(['action'])
                ->make(true);
        }

        return view('company.permissions.index', compact('company'));
    }

    public function create($slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $this->ensureWebPermissions($company->id);

        return view('company.permissions.create', compact('company'));
    }

    public function store(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        $request->validate([
            'name' => 'required|string'
        ]);

        $name = $this->normalizePermissionName(trim((string) $request->name));
        $existing = Permission::where('name', $name)
            ->where('guard_name', 'web')
            ->where(function ($q) use ($company) {
                $q->whereNull('company_id')
                    ->orWhere('company_id', $company->id);
            })
            ->first();

        if ($existing) {
            return redirect()
                ->route('company.permissions.index', $company->slug)
                ->with('success', 'Permission already exists, using existing permission.');
        }

        Permission::create([
            'name' => $name,
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);

        return redirect()
            ->route('company.permissions.index', $company->slug)
            ->with('success', 'Permission created successfully');
    }

    public function edit($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        $permissionId = decrypt($encryptedId);

        $permission = Permission::where('id', $permissionId)->firstOrFail();

        return view('company.permissions.edit', compact('company', 'permission'));
    }


    public function update(Request $request, $slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        $permissionId = decrypt($encryptedId);

        $permission = Permission::where('id', $permissionId)->firstOrFail();

        $request->validate([
            'name' => 'required|string'
        ]);

        $newName = $this->normalizePermissionName(trim((string) $request->name));
        $exists = Permission::where('name', $newName)
            ->where('guard_name', 'web')
            ->where('id', '!=', $permission->id)
            ->exists();

        if ($exists) {
            return back()->withErrors('Permission name already exists.')->withInput();
        }

        $permission->update(['name' => $newName]);

        return redirect()
            ->route('company.permissions.index', $company->slug)
            ->with('success', 'Permission updated');
    }


    public function destroy($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        $permissionId = decrypt($encryptedId);

        $permission = Permission::where('id', $permissionId)->firstOrFail();

        if ($permission->roles()->count() > 0) {
            return back()->withErrors('Permission is assigned to roles and cannot be deleted.');
        }

        $permission->delete();

        return back()->with('success', 'Permission deleted successfully');
    }

    private function ensureWebPermissions(int $companyId): void
    {
        if (\App\Services\CompanyArchiveGate::readOnlyRequest()) return;
        $this->normalizeLegacyPermissionNames();

        $defaultModules = [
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
            'qr-making',
            'order-management',
            // Temporarily disabled: 'customer-order',
            // Temporarily disabled: 'cad-design',
            // Temporarily disabled: 'rpt-production',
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

        foreach ($defaultModules as $module) {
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

    private function normalizeLegacyPermissionNames(): void
    {
        $legacyToCanonical = [
            'item-set-set' => 'item-set-view',
            'label-print-print' => 'label-print-view',
            'label-config-config' => 'label-config-view',
            'other-charge-charge' => 'other-charge-view',
        ];

        foreach ($legacyToCanonical as $legacy => $canonical) {
            $legacyPermission = Permission::where('guard_name', 'web')->where('name', $legacy)->first();
            if (!$legacyPermission) {
                continue;
            }

            $canonicalPermission = Permission::where('guard_name', 'web')->where('name', $canonical)->first();

            if ($canonicalPermission) {
                \DB::table('role_has_permissions')
                    ->where('permission_id', $legacyPermission->id)
                    ->update(['permission_id' => $canonicalPermission->id]);

                $legacyPermission->delete();
                continue;
            }

            $legacyPermission->name = $canonical;
            $legacyPermission->save();
        }
    }

    private function deprecatedPermissionModules(): array
    {
        return ['return', 'customer', 'job-worker', 'customer-order', 'cad-design', 'rpt-production'];
    }

    private function actionsForModule(string $module): array
    {
        if ($module === 'order-management') return ['view', 'create', 'edit'];
        if ($module === 'bullion') return ['view', 'create'];
        if ($module === 'report-approval-summary') return ['view'];
        if ($module === 'report-approval-return-register') return ['view'];
        if ($module === 'report-party-cr-dr') return ['view'];
        if ($module === 'gst-search') return ['view'];
        return in_array($module, ['dashboard', 'notification', 'vacuum-live-dashboard'], true)
            ? ['view']
            : ['view', 'create', 'edit', 'delete', 'manage'];
    }

    private function normalizePermissionName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/\s+/', '-', $name);
        $name = preg_replace('/_+/', '-', $name);
        $name = preg_replace('/-+/', '-', $name);

        return $name;
    }

    private function displayPermissionName(string $name): string
    {
        $actionLabels = [
            'view' => 'View',
            'create' => 'Create',
            'edit' => 'Edit',
            'delete' => 'Delete',
            'manage' => 'Manage',
        ];

        $moduleLabels = [
            'vacuum-live-dashboard' => 'Production Monitor',
            'vacuum-voucher' => 'Vacuum',
            'order-management' => 'Order Management',
            'approval' => 'Sale on Approval',
            'jobwork-issue' => 'Jobwork',
            'office-access' => 'Office Access',
            'stock-gallery' => 'Stock Gallery',
            'report-party-cr-dr' => 'Party Cr / Dr Report',
            'report-approval-summary' => 'Approval Summary',
            'report-approval-return-register' => 'Approval & Return Register',
            'bullion' => 'Bullion Management',
            'gst-search' => 'GST Search',
            'qr-making' => 'QR Making',
            // Temporarily disabled: 'customer-order' => 'Customer Orders',
            // Temporarily disabled: 'cad-design' => 'CAD Designs',
            // Temporarily disabled: 'rpt-production' => 'RPT Production',
        ];

        $normalized = $this->normalizePermissionName($name);
        $action = null;
        $module = $normalized;

        foreach (array_keys($actionLabels) as $knownAction) {
            $suffix = '-' . $knownAction;
            if (str_ends_with($normalized, $suffix)) {
                $action = $knownAction;
                $module = substr($normalized, 0, -strlen($suffix));
                break;
            }
        }

        $moduleLabel = $moduleLabels[$module] ?? ucwords(str_replace('-', ' ', $module));

        return trim($moduleLabel . ' ' . ($actionLabels[$action] ?? ''));
    }
}
