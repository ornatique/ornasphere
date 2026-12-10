<?php

namespace App\Http\Middleware;

use App\Models\Permission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CompanyRoutePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->company_id) {
            return $next($request);
        }

        // Company admin keeps full access by default.
        if ($user->hasRole('company_admin')) {
            return $next($request);
        }

        $routeName = (string) optional($request->route())->getName();
        if ($routeName === '' || !Str::startsWith($routeName, 'company.')) {
            return $next($request);
        }

        if ($routeName === 'company.dashboard') {
            return $next($request);
        }

        $module = $this->moduleFromRouteName($routeName);
        if (!$module) {
            return $next($request);
        }

        $action = $this->actionFromRouteName($routeName, $request);
        $baseModules = array_unique(array_merge([$module], $this->modulePermissionAliases($module)));
        $moduleVariants = [];
        foreach ($baseModules as $baseModule) {
            $moduleVariants = array_merge($moduleVariants, [
                $baseModule,
                str_replace('-', '', $baseModule),
                str_replace('-', '_', $baseModule),
                str_replace('-', '.', $baseModule),
                str_replace('-', ' ', $baseModule),
            ]);
        }
        $moduleVariants = array_unique($moduleVariants);

        $candidates = [];
        foreach ($moduleVariants as $m) {
            $candidates[] = "{$m}-{$action}";
            $candidates[] = "{$m}.{$action}";
            $candidates[] = "{$m}_{$action}";
            $candidates[] = "{$m} {$action}";
            $candidates[] = "{$action}-{$m}";
            $candidates[] = "{$action}.{$m}";
            $candidates[] = "{$action}_{$m}";
            $candidates[] = "{$action} {$m}";
        }
        $candidates = array_values(array_unique($candidates));

        if ($user->hasAnyPermission($candidates)) {
            return $next($request);
        }

        abort(403, 'You do not have permission to access this module.');
    }

    public function moduleFromRouteName(string $routeName): ?string
    {
        $map = [
            'company.gst-search.' => 'gst-search',
            'company.customers.gst-search.' => 'gst-search',
            'company.bullion.' => 'bullion',
            'company.qr-making.' => 'qr-making',
            'company.order-management.' => 'order-management',
            'company.orders.' => 'customer-order',
            'company.cad.' => 'cad-design',
            'company.rpt.' => 'rpt-production',
            'company.dashboard.' => 'dashboard',
            'company.dashboard' => 'dashboard',
            'company.users.' => 'user',
            'company.office-access.' => 'office-access',
            'company.category-persons.' => 'category-person',
            'company.app-themes.' => 'app-theme',
            'company.customers.' => 'person',
            'company.job-workers.' => 'job-worker',
            'company.jobwork-issue.' => 'jobwork-issue',
            'company.jobwork-receive.' => 'jobwork-receive',
            'company.items.' => 'item',
            'company.label_config.' => 'label-config',
            'company.label.print' => 'label-print',
            'company.label.generate' => 'label-print',
            'company.other-charge.' => 'other-charge',
            'company.production-cost.' => 'production-cost',
            'company.labour-formula.' => 'labour-formula',
            'company.production-step.' => 'production-step',
            'company.vacuum-buchs.' => 'vacuum-buch',
            'company.vacuum-processes.' => 'vacuum-process',
            'company.vacuum-vouchers.' => 'vacuum-voucher',
            'company.vacuum-live-dashboard.' => 'vacuum-live-dashboard',
            'company.casting-heating.' => 'casting-heating',
            'company.casting-metal-issue.' => 'casting-metal-issue',
            'company.casting-release.' => 'casting-release',
            'company.tree-cutting-office.' => 'tree-cutting-office',
            'company.tree-cutting-issue.' => 'tree-cutting-issue',
            'company.tree-cutting-receive.' => 'tree-cutting-receive',
            'company.casting-sorting.' => 'casting-sorting',
            'company.voucher-history.' => 'voucher-history',
            'company.item_sets.' => 'item-set',
            'company.itemsets.' => 'item-set',
            'company.list_itemset' => 'item-set',
            'company.get-item-details' => 'item-set',
            'company.stock-gallery.' => 'stock-gallery',
            'company.sales.advance.' => 'sale-advance',
            'company.sales.' => 'sale',
            'company.returns.' => 'approval-return',
            'company.roles.' => 'role',
            'company.permissions.' => 'permission',
            'company.notifications.' => 'notification',
            'company.approval-sales.' => 'sale',
            'company.approval.return.' => 'approval',
            'company.approval.' => 'approval',
            'company.reports.sales-summary.' => 'report-sales-summary',
            'company.reports.party-cr-dr.' => 'report-party-cr-dr',
            'company.reports.purchase-receiver-summary.' => 'report-purchase-receiver-summary',
            'company.reports.stock-position.' => 'report-stock-position',
            'company.reports.approval-return-register.' => 'report-approval-return-register',
            'company.reports.approval-summary.' => 'report-approval-summary',
            'company.reports.approval-outstanding.' => 'report-approval-outstanding',
            'company.reports.outstanding-amount.' => 'report-outstanding-amount',
            'company.reports.barcode-history.' => 'report-barcode-history',
            'company.reports.worker-loss.' => 'report-worker-loss',
            'company.reports.visiting-cards.' => 'report-visiting-cards',
        ];

        foreach ($map as $prefix => $module) {
            if (Str::startsWith($routeName, $prefix)) {
                return $module;
            }
        }

        return null;
    }

    private function modulePermissionAliases(string $module): array
    {
        return match ($module) {
            'person' => ['customer'],
            'customer' => ['person'],
            'report-approval-return-register' => ['report-approval-outstanding'],
            default => [],
        };
    }

    private function actionFromRouteName(string $routeName, Request $request): string
    {
        if (Str::startsWith($routeName, ['company.gst-search.', 'company.customers.gst-search.'])) return 'view';
        $lastSegment = Str::afterLast($routeName, '.');
        $verb = strtoupper($request->method());

        $viewActions = ['index', 'data', 'list', 'list_data', 'show', 'view', 'qrcode', 'qrList', 'qrImage', 'search', 'read', 'read-module'];
        $createActions = ['create', 'store', 'generate', 'finalize', 'processSelected', 'sale', 'return', 'fromApproval', 'options'];
        $editActions = ['edit', 'update', 'saveCell', 'activate'];
        $deleteActions = ['delete', 'destroy', 'toggle', 'remove'];

        if (in_array($lastSegment, $deleteActions, true)) {
            return 'delete';
        }

        if (in_array($lastSegment, $editActions, true)) {
            return 'edit';
        }

        if (in_array($lastSegment, $createActions, true)) {
            return 'create';
        }

        if (in_array($verb, ['PUT', 'PATCH'], true)) {
            return 'edit';
        }

        if ($verb === 'DELETE') {
            return 'delete';
        }

        if ($verb === 'POST') {
            return 'create';
        }

        if (in_array($lastSegment, $viewActions, true) || $verb === 'GET') {
            return 'view';
        }

        return 'view';
    }
}
