<nav class="sidebar sidebar-offcanvas" id="sidebar">
    @php
    $authUser = auth()->user();
    $company = optional($authUser)->company;
    $defaultCompanyAvatar = asset('celestial/assets/images/faces/face29.png');
    $companyLogo = optional($company)->company_logo_url ?: $defaultCompanyAvatar;
    $isCompanyAdmin = $authUser && $authUser->hasRole('company_admin');
    $canNotifications = $authUser && ($isCompanyAdmin || $authUser->can('notification-view'));
    $routeName = (string) optional(request()->route())->getName();
    $isVisitingCardsRoute = str_starts_with($routeName, 'company.reports.visiting-cards.');
    $isSalesRoute = str_starts_with($routeName, 'company.sales.')
    || str_starts_with($routeName, 'company.returns.')
    || str_starts_with($routeName, 'company.approval.');
    $isReportRoute = str_starts_with($routeName, 'company.reports.') && !$isVisitingCardsRoute;

    $canModule = function (string $module, string $action = 'view') use ($authUser, $isCompanyAdmin) {
    if (!\App\Services\CompanyModules::permissionAllowed($authUser?->company, $module)) return false;
    if ($isCompanyAdmin) {
    return true;
    }

    if (!$authUser) {
    return false;
    }

    $moduleVariants = array_unique([
    $module,
    str_replace('-', '', $module),
    str_replace('-', '_', $module),
    str_replace('-', '.', $module),
    str_replace('-', ' ', $module),
    ]);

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

    return $authUser->hasAnyPermission(array_values(array_unique($candidates)));
    };

    $canUsers = $canModule('user');
    $canCategoryPerson = $canModule('category-person');
    $canPerson = $canModule('person') || $canModule('customer');
    $canJobworkIssueEntry = $canModule('jobwork-issue');
    $canJobworkReceive = $canModule('jobwork-receive');
    $canRoles = $canModule('role');
    $canPermissions = $canModule('permission');
    $canAppTheme = $canModule('app-theme');
    $canOfficeAccess = $canModule('office-access');

    $canItems = $canModule('item');
    $canItemSets = $canModule('item-set');
    $canStockGallery = $canModule('stock-gallery');
    $canLabelConfig = $canModule('label-config');
    $canLabelPrint = $canModule('label-print');
    $canOtherCharge = $canModule('other-charge');
    $canProductionCost = $canModule('production-cost');
    $canLabourFormula = $canModule('labour-formula');
    $canProductionStep = $canModule('production-step');
    $canVacuumBuch = $canModule('vacuum-buch');
    $canVacuumProcess = $canModule('vacuum-process');
    $canVacuumVoucher = $canModule('vacuum-voucher');
    $canVacuumLiveDashboard = $canModule('vacuum-live-dashboard');
    $canCastingHeating = $canModule('casting-heating');
    $canCastingMetalIssue = $canModule('casting-metal-issue');
    $canCastingRelease = $canModule('casting-release');
    $canTreeCuttingOffice = $canModule('tree-cutting-office');
    $canTreeCuttingIssue = $canModule('tree-cutting-issue');
    $canTreeCuttingReceive = $canModule('tree-cutting-receive');
    $canCastingSorting = $canModule('casting-sorting');
    $canVoucherHistory = $canModule('voucher-history');

    $canApproval = $canModule('approval');
    $canSales = $canModule('sale');
    $canSaleAdvance = $canModule('sale-advance');
    $canApprovalReturn = $canModule('approval-return');
    $canReportSalesSummary = $canModule('report-sales-summary');
    $canReportPurchaseReceiverSummary = $canModule('report-purchase-receiver-summary');
    $canReportStockPosition = $canModule('report-stock-position');
    $canReportApprovalSummary = $canModule('report-approval-summary');
    $canReportApprovalRegister = $canModule('report-approval-return-register') || $canModule('report-approval-outstanding');
    $canReportApprovalOutstanding = $canModule('report-approval-outstanding');
    $canReportOutstandingAmount = $canModule('report-outstanding-amount');
    $canReportPartyCrDr = $canModule('report-party-cr-dr');
    $canReportBarcodeHistory = $canModule('report-barcode-history');
    $canReportWorkerLoss = $canModule('report-worker-loss');
    $canReportVisitingCards = $canModule('report-visiting-cards');
    $notificationModules = (array) data_get($companyNotificationSummary ?? [], 'modules', []);
    $notifyCount = fn (string $module): int => (int) ($notificationModules[$module] ?? 0);
    $notifySum = fn (array $modules): int => array_sum(array_map(fn ($module) => (int) ($notificationModules[$module] ?? 0), $modules));
    @endphp

    <style>
        .sidebar-notification-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            margin-left: 8px;
            padding: 0 6px;
            border-radius: 999px;
            background: #ff1744;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            line-height: 1;
        }

        #sidebar-accordion > .nav-item {
            order: 90;
        }

        #sidebar-accordion > .nav-item:has(.sidebar-profile) {
            order: 1;
        }

        #sidebar-accordion > .nav-item:has(a[href*="dashboard"]) {
            order: 2;
        }

        #sidebar-accordion > .nav-item:has(a[href*="vacuum-live-dashboard"]) {
            order: 3;
        }

        #sidebar-accordion > .nav-item:has(a[href*="app-themes"]) {
            order: 4;
        }

        #sidebar-accordion > .nav-item:has(a[href="#user-management"]) {
            order: 5;
        }

        #sidebar-accordion > .nav-item:has(a[href="#vacuum-menu"]) {
            order: 6;
        }

        #sidebar-accordion > .nav-item:has(a[href="#jobwork-issue-menu"]) {
            order: 7;
        }

        #sidebar-accordion > .nav-item:has(a[href="#item-management"]) {
            order: 8;
        }
    </style>

    <ul class="nav" id="sidebar-accordion">
        @if($canModule('bullion'))
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('company.bullion.*') ? 'active' : '' }}" href="{{ route('company.bullion.index',auth()->user()->company->slug) }}"><i class="mdi mdi-gold menu-icon"></i><span class="menu-title">Bullion Management</span></a></li>
        @endif
        @if($canModule('gst-search'))
        <li class="nav-item {{ request()->routeIs('company.gst-search.*', 'company.customers.gst-search.*') ? 'active' : '' }}">
            <a class="nav-link {{ request()->routeIs('company.gst-search.*', 'company.customers.gst-search.*') ? 'active' : '' }}" href="{{ route('company.gst-search.create', auth()->user()->company->slug) }}">
                <i class="mdi mdi-magnify menu-icon"></i><span class="menu-title">GST Search</span>
            </a>
        </li>
        @endif
        @if($canModule('qr-making'))
        <li class="nav-item {{ request()->routeIs('company.qr-making.*') ? 'active' : '' }}">
            <a class="nav-link" href="{{ route('company.qr-making.index', auth()->user()->company->slug) }}"><i class="mdi mdi-qrcode menu-icon"></i><span class="menu-title">QR Making</span></a>
        </li>
        @endif
        {{-- Temporarily disabled: order production menu.
        @foreach(['customer-order' => ['orders', 'Customer Orders'], 'cad-design' => ['cad', 'CAD Designs'], 'rpt-production' => ['rpt', 'RPT Production']] as $module => $menu)
        @if($canModule($module))
        <li class="nav-item {{ request()->routeIs('company.'.$menu[0].'.*') ? 'active' : '' }}">
            <a class="nav-link" href="{{ route('company.'.$menu[0].'.index', auth()->user()->company->slug) }}"><i class="mdi mdi-clipboard-text menu-icon"></i><span class="menu-title">{{ $menu[1] }}</span></a>
        </li>
        @endif
        @endforeach
        --}}

        {{-- PROFILE --}}
        <li class="nav-item">
            <div class="d-flex sidebar-profile">
                <div class="sidebar-profile-image">
                    <img src="{{ $companyLogo }}" alt="company logo" onerror="this.onerror=null;this.src='{{ $defaultCompanyAvatar }}';">
                    <span class="sidebar-status-indicator"></span>
                </div>
                <div class="sidebar-profile-name">
                    <p class="sidebar-name">{{ auth()->user()->name }}</p>
                    <p class="sidebar-designation">Welcome</p>
                </div>
            </div>
        </li>

        {{-- DASHBOARD --}}
        <li class="nav-item {{ request()->routeIs('company.dashboard') ? 'active' : '' }}">
            <a class="nav-link"
                href="{{ route('company.dashboard', auth()->user()->company->slug) }}">
                <i class="typcn typcn-device-desktop menu-icon"></i>
                <span class="menu-title">Dashboard</span>
            </a>
        </li>

        @if($canVacuumLiveDashboard)
        <li class="nav-item {{ request()->routeIs('company.vacuum-live-dashboard.*') ? 'active' : '' }}">
            <a class="nav-link"
                href="{{ route('company.vacuum-live-dashboard.index', auth()->user()->company->slug) }}">
                <i class="typcn typcn-chart-line menu-icon"></i>
                <span class="menu-title">Production Monitor</span>
                <!-- @php
                $productionMonitorNotifications = $notifySum([
                    'vacuum_voucher',
                    'casting_heating',
                    'casting_metal_issue',
                    'casting_release',
                    'tree_cutting_issue',
                    'tree_cutting_receive',
                    'casting_sorting',
                ]);
                @endphp
                @if($canNotifications && $productionMonitorNotifications > 0)
                <span class="sidebar-notification-badge">{{ $productionMonitorNotifications > 99 ? '99+' : $productionMonitorNotifications }}</span>
                @endif -->
            </a>
        </li>
        @endif

        @if($canAppTheme)
        <li class="nav-item {{ request()->routeIs('company.app-themes.*') ? 'active' : '' }}">
            <a class="nav-link"
                href="{{ route('company.app-themes.index', auth()->user()->company->slug) }}">
                <i class="typcn typcn-brush menu-icon"></i>
                <span class="menu-title">App Theme</span>
                @if($canNotifications && $notifyCount('app_theme') > 0)
                <span class="sidebar-notification-badge">{{ $notifyCount('app_theme') > 99 ? '99+' : $notifyCount('app_theme') }}</span>
                @endif
            </a>
        </li>
        @endif

        {{-- ================= USERS MANAGEMENT ================= --}}
        @php
        $userManagementActive =
        request()->routeIs('company.roles.*') ||
        request()->routeIs('company.permissions.*') ||
        request()->routeIs('company.category-persons.*') ||
        request()->routeIs('company.customers.*') ||
        request()->routeIs('company.office-access.*') ||
        request()->routeIs('company.users.*');
        @endphp
        @if($canUsers || $canOfficeAccess || $canCategoryPerson || $canPerson || $canRoles || $canPermissions)
        <li class="nav-item {{ $userManagementActive ? 'active' : '' }}">
            <a class="nav-link"
                data-bs-toggle="collapse"
                href="#user-management"
                aria-expanded="{{ $userManagementActive ? 'true' : 'false' }}">
                <i class="typcn typcn-user menu-icon"></i>
                <span class="menu-title">User Management</span>
                @php $userManagementNotifications = $notifySum(['user', 'person', 'customer']); @endphp
                @if($canNotifications && $userManagementNotifications > 0)
                <span class="sidebar-notification-badge">{{ $userManagementNotifications > 99 ? '99+' : $userManagementNotifications }}</span>
                @endif
                <i class="typcn typcn-chevron-right menu-arrow"></i>
            </a>

            <div class="collapse {{ $userManagementActive ? 'show' : '' }}" id="user-management" data-bs-parent="#sidebar-accordion">
                <ul class="nav flex-column sub-menu">
                    @if($canUsers)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.users.*') ? 'active' : '' }}"
                            href="{{ route('company.users.index', auth()->user()->company->slug) }}">
                            Users
                        </a>
                    </li>
                    @endif

                    @if($canOfficeAccess)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.office-access.*') ? 'active' : '' }}"
                            href="{{ route('company.office-access.edit', auth()->user()->company->slug) }}">
                            Office Access
                        </a>
                    </li>
                    @endif

                    @if($canCategoryPerson)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.category-persons.*') ? 'active' : '' }}"
                            href="{{ route('company.category-persons.index', auth()->user()->company->slug) }}">
                            Category Person
                        </a>
                    </li>
                    @endif

                    @if($canPerson)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.customers.*') ? 'active' : '' }}"
                            href="{{ route('company.customers.index', auth()->user()->company->slug) }}">
                            Person
                            @php $personNotifications = $notifyCount('person') + $notifyCount('customer'); @endphp
                            @if($canNotifications && $personNotifications > 0)
                            <span class="sidebar-notification-badge">{{ $personNotifications > 99 ? '99+' : $personNotifications }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canRoles)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.roles.*') ? 'active' : '' }}"
                            href="{{ route('company.roles.index', auth()->user()->company->slug) }}">
                            Roles
                        </a>
                    </li>
                    @endif

                    @if($canPermissions)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.permissions.*') ? 'active' : '' }}"
                            href="{{ route('company.permissions.index', auth()->user()->company->slug) }}">
                            Permissions
                        </a>
                    </li>
                    @endif

                </ul>
            </div>
        </li>
        @endif

        {{-- ================= ITEM MANAGEMENT ================= --}}
        @php
        $currentRouteName = optional(request()->route())->getName();

        $labelItemsRoutes = [
        'company.list_itemset',
        'company.item_sets.index',
        'company.item_sets.saveCell',
        'company.item_sets.load',
        'company.item_sets.finalize',
        'company.item_sets.finalize.get',
        ];

        $labelPrintingRoutes = [
        'company.item_sets.qrList',
        'company.item_sets.printPdf',
        'company.item_sets.qrImage',
        ];

        $labelItemsActive = in_array($currentRouteName, $labelItemsRoutes, true);
        $labelPrintingActive = in_array($currentRouteName, $labelPrintingRoutes, true);
        $stockGalleryActive = request()->routeIs('company.stock-gallery.*');

        $itemActive =
        (
        request()->routeIs('company.items.*')
        ) ||
        request()->routeIs('company.label_config.*') ||
        $labelItemsActive ||
        $labelPrintingActive ||
        request()->routeIs('company.other-charge.*');
        @endphp
        @if($canItems || $canItemSets || $canLabelConfig || $canLabelPrint || $canOtherCharge)
        <li class="nav-item {{ $itemActive ? 'active' : '' }}">
            <a class="nav-link"
                data-bs-toggle="collapse"
                href="#item-management"
                aria-expanded="{{ $itemActive ? 'true' : 'false' }}">
                <i class="typcn typcn-shopping-bag menu-icon"></i>
                <span class="menu-title">Item Management</span>
                @php $itemManagementNotifications = $notifySum(['item', 'label_config', 'item_set', 'other_charge']); @endphp
                @if($canNotifications && $itemManagementNotifications > 0)
                <span class="sidebar-notification-badge">{{ $itemManagementNotifications > 99 ? '99+' : $itemManagementNotifications }}</span>
                @endif
                <i class="typcn typcn-chevron-right menu-arrow"></i>
            </a>

            <div class="collapse {{ $itemActive ? 'show' : '' }}" id="item-management" data-bs-parent="#sidebar-accordion">
                <ul class="nav flex-column sub-menu">
                    @if($canItems)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.items.*') ? 'active' : '' }}"
                            href="{{ route('company.items.index', auth()->user()->company->slug) }}">
                            Items List
                            @if($canNotifications && $notifyCount('item') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('item') > 99 ? '99+' : $notifyCount('item') }}</span>
                            @endif
                        </a>
                    </li>

                    @endif

                    @if($canLabelConfig)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.label_config.*') ? 'active' : '' }}"
                            href="{{ route('company.label_config.index', auth()->user()->company->slug) }}">
                            Label Config
                            @if($canNotifications && $notifyCount('label_config') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('label_config') > 99 ? '99+' : $notifyCount('label_config') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif


                    @if($canItemSets)
                    <li class="nav-item">
                        <a class="nav-link {{ $labelItemsActive ? 'active' : '' }}"
                            href="{{ route('company.list_itemset', auth()->user()->company->slug) }}">
                            Label Items
                            @if($canNotifications && $notifyCount('item_set') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('item_set') > 99 ? '99+' : $notifyCount('item_set') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif



                    @if($canLabelPrint)
                    <li class="nav-item">
                        <a class="nav-link {{ $labelPrintingActive ? 'active' : '' }}"
                            href="{{ route('company.item_sets.qrList', auth()->user()->company->slug) }}">
                            Label Printing
                        </a>
                    </li>
                    @endif

                    @if($canOtherCharge)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.other-charge.*') ? 'active' : '' }}"
                            href="{{ route('company.other-charge.index', auth()->user()->company->slug) }}">
                            Other Charges
                            @if($canNotifications && $notifyCount('other_charge') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('other_charge') > 99 ? '99+' : $notifyCount('other_charge') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                </ul>
            </div>
        </li>
        @endif

        @if($canStockGallery)
        <li class="nav-item {{ $stockGalleryActive ? 'active' : '' }}">
            <a class="nav-link {{ $stockGalleryActive ? 'active' : '' }}"
                href="{{ route('company.stock-gallery.index', auth()->user()->company->slug) }}">
                <i class="typcn typcn-image menu-icon"></i>
                <span class="menu-title">Stock Gallery</span>
            </a>
        </li>
        @endif

        {{-- ================= VACUUM ================= --}}
        @php
        $vacuumActive =
        request()->routeIs('company.vacuum-buchs.*') ||
        request()->routeIs('company.vacuum-processes.*') ||
        request()->routeIs('company.vacuum-vouchers.*') ||
        request()->routeIs('company.casting-heating.*') ||
        request()->routeIs('company.casting-metal-issue.*') ||
        request()->routeIs('company.casting-release.*') ||
        request()->routeIs('company.tree-cutting-office.*') ||
        request()->routeIs('company.tree-cutting-issue.*') ||
        request()->routeIs('company.tree-cutting-receive.*') ||
        request()->routeIs('company.casting-sorting.*') ||
        request()->routeIs('company.voucher-history.*');
        @endphp
        @if($canVacuumBuch || $canVacuumProcess || $canVacuumVoucher || $canCastingHeating || $canCastingMetalIssue || $canCastingRelease || $canTreeCuttingOffice || $canTreeCuttingIssue || $canTreeCuttingReceive || $canCastingSorting || $canVoucherHistory)
        <li class="nav-item {{ $vacuumActive ? 'active' : '' }}">
            <a class="nav-link"
                data-bs-toggle="collapse"
                href="#vacuum-menu"
                aria-expanded="{{ $vacuumActive ? 'true' : 'false' }}">
                <i class="typcn typcn-cog menu-icon"></i>
                <span class="menu-title">Casting</span>
                @php
                $vacuumNotifications = $notifySum([
                    'vacuum_buch',
                    'vacuum_process',
                    'vacuum_voucher',
                    'casting_heating',
                    'casting_metal_issue',
                    'casting_release',
                    'tree_cutting_office',
                    'tree_cutting_issue',
                    'tree_cutting_receive',
                    'casting_sorting',
                ]);
                @endphp
                @if($canNotifications && $vacuumNotifications > 0)
                <span class="sidebar-notification-badge">{{ $vacuumNotifications > 99 ? '99+' : $vacuumNotifications }}</span>
                @endif
                <i class="typcn typcn-chevron-right menu-arrow"></i>
            </a>

            <div class="collapse {{ $vacuumActive ? 'show' : '' }}" id="vacuum-menu" data-bs-parent="#sidebar-accordion">
                <ul class="nav flex-column sub-menu">
                    @if($canVacuumBuch)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.vacuum-buchs.*') ? 'active' : '' }}"
                            href="{{ route('company.vacuum-buchs.index', auth()->user()->company->slug) }}">
                            Buch
                            @if($canNotifications && $notifyCount('vacuum_buch') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('vacuum_buch') > 99 ? '99+' : $notifyCount('vacuum_buch') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canVacuumProcess)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.vacuum-processes.*') ? 'active' : '' }}"
                            href="{{ route('company.vacuum-processes.index', auth()->user()->company->slug) }}">
                            Process
                            @if($canNotifications && $notifyCount('vacuum_process') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('vacuum_process') > 99 ? '99+' : $notifyCount('vacuum_process') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canVacuumVoucher)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.vacuum-vouchers.*') ? 'active' : '' }}"
                            href="{{ route('company.vacuum-vouchers.index', auth()->user()->company->slug) }}">
                            Vacuum
                            @if($canNotifications && $notifyCount('vacuum_voucher') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('vacuum_voucher') > 99 ? '99+' : $notifyCount('vacuum_voucher') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canCastingHeating)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.casting-heating.*') ? 'active' : '' }}"
                            href="{{ route('company.casting-heating.index', auth()->user()->company->slug) }}">
                            Casting Heating
                            @if($canNotifications && $notifyCount('casting_heating') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('casting_heating') > 99 ? '99+' : $notifyCount('casting_heating') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canCastingMetalIssue)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.casting-metal-issue.*') ? 'active' : '' }}"
                            href="{{ route('company.casting-metal-issue.index', auth()->user()->company->slug) }}">
                            Casting Metal Issue
                            @if($canNotifications && $notifyCount('casting_metal_issue') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('casting_metal_issue') > 99 ? '99+' : $notifyCount('casting_metal_issue') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canCastingRelease)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.casting-release.*') ? 'active' : '' }}"
                            href="{{ route('company.casting-release.index', auth()->user()->company->slug) }}">
                            Casting Receive
                            @if($canNotifications && $notifyCount('casting_release') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('casting_release') > 99 ? '99+' : $notifyCount('casting_release') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canTreeCuttingOffice)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.tree-cutting-office.*') ? 'active' : '' }}"
                            href="{{ route('company.tree-cutting-office.index', auth()->user()->company->slug) }}">
                            Tree Cutting Issue Office
                            @if($canNotifications && $notifyCount('tree_cutting_office') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('tree_cutting_office') > 99 ? '99+' : $notifyCount('tree_cutting_office') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canTreeCuttingIssue)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.tree-cutting-issue.*') ? 'active' : '' }}"
                            href="{{ route('company.tree-cutting-issue.index', auth()->user()->company->slug) }}">
                            Tree Cutting Issue
                            @if($canNotifications && $notifyCount('tree_cutting_issue') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('tree_cutting_issue') > 99 ? '99+' : $notifyCount('tree_cutting_issue') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canTreeCuttingReceive)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.tree-cutting-receive.*') ? 'active' : '' }}"
                            href="{{ route('company.tree-cutting-receive.index', auth()->user()->company->slug) }}">
                            Tree Cutting Receive
                            @if($canNotifications && $notifyCount('tree_cutting_receive') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('tree_cutting_receive') > 99 ? '99+' : $notifyCount('tree_cutting_receive') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canCastingSorting)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.casting-sorting.*') ? 'active' : '' }}"
                            href="{{ route('company.casting-sorting.index', auth()->user()->company->slug) }}">
                            Casting Sorting
                            @if($canNotifications && $notifyCount('casting_sorting') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('casting_sorting') > 99 ? '99+' : $notifyCount('casting_sorting') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canVoucherHistory)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.voucher-history.*') ? 'active' : '' }}"
                            href="{{ route('company.voucher-history.index', auth()->user()->company->slug) }}">
                            Voucher History
                        </a>
                    </li>
                    @endif
                </ul>
            </div>
        </li>
        @endif

        {{-- ================= JOBWORK ================= --}}
        @php
        $jobworkIssueActive =
        request()->routeIs('company.jobwork-issue.*') ||
        request()->routeIs('company.jobwork-receive.*') ||
        request()->routeIs('company.production-cost.*') ||
        request()->routeIs('company.labour-formula.*') ||
        request()->routeIs('company.production-step.*');
        @endphp
        @if($canJobworkIssueEntry || $canJobworkReceive || $canProductionCost || $canLabourFormula || $canProductionStep)
        <li class="nav-item {{ $jobworkIssueActive ? 'active' : '' }}">
            <a class="nav-link"
                data-bs-toggle="collapse"
                href="#jobwork-issue-menu"
                aria-expanded="{{ $jobworkIssueActive ? 'true' : 'false' }}">
                <i class="typcn typcn-briefcase menu-icon"></i>
                <span class="menu-title">Jobwork</span>
                @php $jobworkNotifications = $notifySum(['labour_formula', 'production_cost', 'production_step', 'jobwork_issue', 'jobwork_receive']); @endphp
                @if($canNotifications && $jobworkNotifications > 0)
                <span class="sidebar-notification-badge">{{ $jobworkNotifications > 99 ? '99+' : $jobworkNotifications }}</span>
                @endif
                <i class="typcn typcn-chevron-right menu-arrow"></i>
            </a>

            <div class="collapse {{ $jobworkIssueActive ? 'show' : '' }}" id="jobwork-issue-menu" data-bs-parent="#sidebar-accordion">
                <ul class="nav flex-column sub-menu">

                    @if($canLabourFormula)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.labour-formula.*') ? 'active' : '' }}"
                            href="{{ route('company.labour-formula.index', auth()->user()->company->slug) }}">
                            Labour Formula
                            @if($canNotifications && $notifyCount('labour_formula') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('labour_formula') > 99 ? '99+' : $notifyCount('labour_formula') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canProductionCost)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.production-cost.*') ? 'active' : '' }}"
                            href="{{ route('company.production-cost.index', auth()->user()->company->slug) }}">
                            Production Cost
                            @if($canNotifications && $notifyCount('production_cost') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('production_cost') > 99 ? '99+' : $notifyCount('production_cost') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canProductionStep)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.production-step.*') ? 'active' : '' }}"
                            href="{{ route('company.production-step.index', auth()->user()->company->slug) }}">
                            Production Step
                            @if($canNotifications && $notifyCount('production_step') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('production_step') > 99 ? '99+' : $notifyCount('production_step') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canJobworkIssueEntry)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.jobwork-issue.*') ? 'active' : '' }}"
                            href="{{ route('company.jobwork-issue.index', auth()->user()->company->slug) }}">
                            Jobwork Issue
                            @if($canNotifications && $notifyCount('jobwork_issue') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('jobwork_issue') > 99 ? '99+' : $notifyCount('jobwork_issue') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canJobworkReceive)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.jobwork-receive.*') ? 'active' : '' }}"
                            href="{{ route('company.jobwork-receive.index', auth()->user()->company->slug) }}">
                            Jobwork Receive
                            @if($canNotifications && $notifyCount('jobwork_receive') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('jobwork_receive') > 99 ? '99+' : $notifyCount('jobwork_receive') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif
                </ul>
            </div>
        </li>
        @endif

        @if($canModule('order-management'))
        <li class="nav-item {{ request()->routeIs('company.order-management.*') ? 'active' : '' }}">
            <a class="nav-link" href="{{ route('company.order-management.index', auth()->user()->company->slug) }}">
                <i class="typcn typcn-clipboard menu-icon"></i><span class="menu-title">Order Management</span>
            </a>
        </li>
        @endif
        {{-- ================= SALES ================= --}}
        @php
        $salesActive = $isSalesRoute;
        $salesEstimateActive =
            str_starts_with($routeName, 'company.sales.')
            && !str_starts_with($routeName, 'company.sales.advance.');
        $salesAdvanceActive = str_starts_with($routeName, 'company.sales.advance.');
        @endphp
        @if($canApproval || $canSales || $canSaleAdvance || $canApprovalReturn)
        <li class="nav-item {{ $salesActive ? 'active' : '' }}">
            <a class="nav-link"
                data-bs-toggle="collapse"
                href="#sales-menu"
                aria-expanded="{{ $salesActive ? 'true' : 'false' }}">
                <i class="typcn typcn-chart-line menu-icon"></i>
                <span class="menu-title">Sales</span>
                @php $salesNotifications = $notifySum(['approval', 'approval_return', 'sale', 'sale_advance']); @endphp
                @if($canNotifications && $salesNotifications > 0)
                <span class="sidebar-notification-badge">{{ $salesNotifications > 99 ? '99+' : $salesNotifications }}</span>
                @endif
                <i class="typcn typcn-chevron-right menu-arrow"></i>
            </a>

            <div class="collapse {{ $salesActive ? 'show' : '' }}" id="sales-menu">
                <ul class="nav flex-column sub-menu">
                    @if($canApproval)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.approval.*') ? 'active' : '' }}"
                            href="{{ route('company.approval.index', auth()->user()->company->slug) }}">
                            Sale on Approval
                            @if($canNotifications && $notifyCount('approval') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('approval') > 99 ? '99+' : $notifyCount('approval') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canApprovalReturn)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.returns.*') ? 'active' : '' }}"
                            href="{{ route('company.returns.index', auth()->user()->company->slug) }}">
                            Approval Return
                            @if($canNotifications && $notifyCount('approval_return') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('approval_return') > 99 ? '99+' : $notifyCount('approval_return') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                    @if($canSales)
                    <li class="nav-item">
                        <a class="nav-link {{ $salesEstimateActive ? 'active' : '' }}"
                            href="{{ route('company.sales.index', auth()->user()->company->slug) }}">
                            Sales Estimate
                            @if($canNotifications && $notifyCount('sale') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('sale') > 99 ? '99+' : $notifyCount('sale') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif
                    @if($canSaleAdvance)
                    <li class="nav-item">
                        <a class="nav-link {{ $salesAdvanceActive ? 'active' : '' }}"
                            href="{{ route('company.sales.advance.index', auth()->user()->company->slug) }}">
                            Receive / Return / Purchase
                            @if($canNotifications && $notifyCount('sale_advance') > 0)
                            <span class="sidebar-notification-badge">{{ $notifyCount('sale_advance') > 99 ? '99+' : $notifyCount('sale_advance') }}</span>
                            @endif
                        </a>
                    </li>
                    @endif

                </ul>
            </div>
        </li>
        @endif

        {{-- ================= REPORTS ================= --}}
        @php $reportActive = $isReportRoute; @endphp
        @if($canReportApprovalSummary || $canReportSalesSummary || $canReportPurchaseReceiverSummary || $canReportStockPosition || $canReportApprovalOutstanding || $canReportOutstandingAmount || $canReportPartyCrDr || $canReportBarcodeHistory || $canReportWorkerLoss)
        <li class="nav-item {{ $reportActive ? 'active' : '' }}">
            <a class="nav-link"
                data-bs-toggle="collapse"
                href="#reports-menu"
                aria-expanded="{{ $reportActive ? 'true' : 'false' }}">
                <i class="typcn typcn-document-text menu-icon"></i>
                <span class="menu-title">Reports</span>
                <i class="typcn typcn-chevron-right menu-arrow"></i>
            </a>

            <div class="collapse {{ $reportActive ? 'show' : '' }}" id="reports-menu">
                <ul class="nav flex-column sub-menu">
                    @if($canReportSalesSummary)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.sales-summary.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.sales-summary.index', auth()->user()->company->slug) }}">
                            Sales Summary
                        </a>
                    </li>
                    @endif

                    @if($canReportPurchaseReceiverSummary)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.purchase-receiver-summary.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.purchase-receiver-summary.index', auth()->user()->company->slug) }}">
                            Purchase / Receiver Summary
                        </a>
                    </li>
                    @endif

                    @if($canReportStockPosition)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.stock-position.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.stock-position.index', auth()->user()->company->slug) }}">
                            Stock Position
                        </a>
                    </li>
                    @endif

                    @if($canReportApprovalRegister)
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('company.reports.approval-return-register.*') ? 'active' : '' }}" href="{{ route('company.reports.approval-return-register.index', auth()->user()->company->slug) }}">Approval &amp; Return Register</a></li>
                    @endif
                    @if($canReportApprovalSummary)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.approval-summary.*') ? 'active' : '' }}"
                           href="{{ route('company.reports.approval-summary.index', auth()->user()->company->slug) }}">Approval Summary</a>
                    </li>

                    @endif
                    @if($canReportApprovalOutstanding)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.approval-outstanding.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.approval-outstanding.index', auth()->user()->company->slug) }}">
                            Approval Outstanding
                        </a>
                    </li>
                    @endif

                    @if($canReportOutstandingAmount)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.outstanding-amount.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.outstanding-amount.index', auth()->user()->company->slug) }}">
                            Outstanding Amount
                        </a>
                    </li>
                    @endif

                    @if($canReportPartyCrDr)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.party-cr-dr.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.party-cr-dr.index', auth()->user()->company->slug) }}">
                            Party Cr / Dr Report
                        </a>
                    </li>
                    @endif

                    @if($canReportBarcodeHistory)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.barcode-history.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.barcode-history.index', auth()->user()->company->slug) }}">
                            Barcode History
                        </a>
                    </li>
                    @endif

                    @if($canReportWorkerLoss)
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('company.reports.worker-loss.*') ? 'active' : '' }}"
                            href="{{ route('company.reports.worker-loss.index', auth()->user()->company->slug) }}">
                            Worker Loss Report
                        </a>
                    </li>
                    @endif

                </ul>
            </div>
        </li>
        @endif

        {{-- ================= VISITING CARDS ================= --}}
        @if($canReportVisitingCards)
        <li class="nav-item {{ $isVisitingCardsRoute ? 'active' : '' }}">
            <a class="nav-link"
                href="{{ route('company.reports.visiting-cards.index', auth()->user()->company->slug) }}">
                <i class="typcn typcn-contacts menu-icon"></i>
                <span class="menu-title">Visiting Cards</span>
                @if($canNotifications && $notifyCount('visiting_card') > 0)
                <span class="sidebar-notification-badge">{{ $notifyCount('visiting_card') > 99 ? '99+' : $notifyCount('visiting_card') }}</span>
                @endif
            </a>
        </li>
        @endif

    </ul>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const salesToggle = document.querySelector('a[href="#sales-menu"]');
            const reportsToggle = document.querySelector('a[href="#reports-menu"]');
            const salesMenu = document.getElementById('sales-menu');
            const reportsMenu = document.getElementById('reports-menu');

            document.querySelectorAll('#sidebar a.nav-link[href]').forEach(function(link) {
                link.addEventListener('click', function() {
                    const href = link.getAttribute('href') || '';
                    if (!href || href.charAt(0) === '#') {
                        return;
                    }

                    try {
                        const url = new URL(link.href, window.location.origin);
                        url.searchParams.set('mark_notifications_read', '1');
                        link.href = url.toString();
                    } catch (e) {
                        // Keep the original link if URL parsing fails.
                    }
                });
            });

            if (!window.bootstrap || !salesMenu || !reportsMenu || !salesToggle || !reportsToggle) {
                return;
            }

            const salesCollapse = window.bootstrap.Collapse.getOrCreateInstance(salesMenu, {
                toggle: false
            });
            const reportsCollapse = window.bootstrap.Collapse.getOrCreateInstance(reportsMenu, {
                toggle: false
            });

            salesToggle.addEventListener('click', function() {
                if (reportsMenu.classList.contains('show')) {
                    reportsCollapse.hide();
                }
            });

            reportsToggle.addEventListener('click', function() {
                if (salesMenu.classList.contains('show')) {
                    salesCollapse.hide();
                }
            });
        });
    </script>
</nav>
