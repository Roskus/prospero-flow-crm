<?php

declare(strict_types=1);

return [
    [
        'url' => url('/'),
        'title' => __('Dashboard'),
        'icon_class' => 'las la-compass',
        'permissions' => ['read dashboard'],
    ],
    [
        'url' => url('/lead'),
        'title' => __('Leads'),
        'icon_class' => 'las la-filter',
        'permissions' => ['read lead'],
    ],
    [
        'url' => url('/customer'),
        'title' => __('Customers'),
        'icon_class' => 'las la-user-alt',
        'permissions' => ['read customer'],
    ],
    [
        'url' => url('/order'),
        'title' => __('Orders'),
        'icon_class' => 'las la-receipt',
        'permissions' => ['read order'],
    ],
    [
        'url' => url('/invoice'),
        'title' => __('Invoices'),
        'icon_class' => 'las la-file-invoice-dollar',
        'permissions' => ['read invoice'],
    ],
    [
        'url' => url('/product'),
        'title' => __('Products'),
        'icon_class' => 'las la-box',
        'permissions' => ['read product'],
    ],
    [
        'url' => url('/calendar'),
        'title' => __('Calendar'),
        'icon_class' => 'las la-calendar',
        'permissions' => ['read calendar'],
    ],
    [
        'is_drop_down' => true,
        'title' => 'E-mail',
        'icon_class' => 'las la-envelope-open-text',
        'permissions' => ['read email', 'create campaign'],
        'children' => [
            [
                'url' => url('/email'),
                'title' => 'E-mail',
                'icon_class' => 'las la-envelope-open-text',
                'permissions' => ['read email'],
            ],
            [
                'url' => url('/campaign'),
                'title' => __('Campaign'),
                'icon_class' => 'las la-mail-bulk',
                'permissions' => ['create campaign'],
            ],
        ],
    ],
    [
        'url' => url('/accounting'),
        'title' => __('Accounting'),
        'icon_class' => 'las la-coins',
        'permissions' => ['read accounting'],
    ],
    [
        'url' => url('/supplier/purchase'),
        'title' => __('Supplier invoices'),
        'icon_class' => 'las la-file-import',
        'permissions' => ['read transaction'],
    ],
    [
        'url' => url('/supplier'),
        'title' => __('Suppliers'),
        'icon_class' => 'las la-dolly',
        'permissions' => ['read supplier'],
    ],
    [
        'is_drop_down' => true,
        'title' => __('Inventory'),
        'icon_class' => 'las la-warehouse',
        'permissions' => ['read asset'],
        'children' => [
            [
                'url' => url('/inventory/vehicle'),
                'title' => __('Vehicles & machinery'),
                'icon_class' => 'las la-truck',
                'permissions' => ['read asset'],
            ],
            [
                'url' => url('/inventory/device'),
                'title' => __('Devices'),
                'icon_class' => 'las la-laptop',
                'permissions' => ['read asset'],
            ],
        ],
    ],
    [
        'url' => url('/ticket'),
        'title' => __('Tickets'),
        'icon_class' => 'las la-tools',
        'permissions' => ['read ticket'],
    ],
    [
        'url' => url('/report'),
        'title' => __('Reports'),
        'icon_class' => 'las la-chart-pie',
        'permissions' => ['read report', 'read hours report', 'manage own timesheet'],
    ],
    [
        'is_drop_down' => true,
        'title' => __('HR'),
        'icon_class' => 'las la-users-cog',
        'permissions' => ['read rrhh', 'read payroll', 'manage own timeoff', 'manage own timesheet', 'read own payroll'],
        'children' => [
            [
                'url' => url('/rrhh'),
                'title' => __('Employees'),
                'icon_class' => 'las la-user-tie',
                'permissions' => ['read rrhh'],
            ],
            [
                'url' => url('/rrhh/schedule'),
                'title' => __('Schedules'),
                'icon_class' => 'las la-clock',
                'permissions' => ['read rrhh'],
            ],
            [
                'url' => url('/rrhh/time-entries'),
                'title' => __('Time entry'),
                'icon_class' => 'las la-stopwatch',
                'permissions' => ['read rrhh', 'manage own timesheet'],
            ],
            [
                'url' => url('/rrhh/time-off'),
                'title' => __('Time off'),
                'icon_class' => 'las la-calendar-minus',
                'permissions' => ['read rrhh', 'manage own timeoff'],
            ],
            [
                'url' => url('/rrhh/approvals'),
                'title' => __('Approvals'),
                'icon_class' => 'las la-check-double',
                'permissions' => ['approve timeoff'],
            ],
            [
                'url' => url('/rrhh/holidays'),
                'title' => __('Holidays'),
                'icon_class' => 'las la-gift',
                'permissions' => ['read rrhh'],
            ],
            [
                'url' => url('/payroll'),
                'title' => __('Payroll'),
                'icon_class' => 'las la-file-invoice-dollar',
                'permissions' => ['read rrhh', 'read payroll', 'read own payroll'],
            ],
        ],
    ],
];
