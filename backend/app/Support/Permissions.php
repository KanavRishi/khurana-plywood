<?php

namespace App\Support;

final class Permissions
{
    /** slug => [group, what the owner reads on the roles screen] */
    public const ALL = [
        'dashboard.view' => ['Overview', 'See the dashboard'], 'reports.view' => ['Overview', 'See and export reports and insights'], 'costs.view' => ['Overview', 'See purchase cost and profit'], 'audit.view' => ['Overview', 'See the activity log'],
        'catalogue.manage' => ['Catalogue', 'Add and edit products, categories, brands and attributes'], 'prices.manage' => ['Catalogue', 'Change prices, price lists and volume discounts'], 'promotions.manage' => ['Catalogue', 'Manage coupons and promotions'], 'content.manage' => ['Catalogue', 'Manage homepage banners and reviews'],
        'inventory.view' => ['Stock', 'See stock and stock history'], 'inventory.adjust' => ['Stock', 'Adjust, transfer and import stock'], 'purchases.manage' => ['Stock', 'Manage suppliers, purchase orders and receipts'], 'purchases.approve' => ['Stock', 'Approve purchase orders'],
        'orders.view' => ['Sales', 'See orders'], 'orders.manage' => ['Sales', 'Process, dispatch and cancel orders'], 'payments.manage' => ['Sales', 'Record payments and issue refunds'], 'quotations.manage' => ['Sales', 'Answer quotation requests'],
        'customers.view' => ['Customers', 'See customers'], 'customers.manage' => ['Customers', 'Edit customers and answer support requests'], 'business.approve' => ['Customers', 'Approve wholesale accounts and set credit'],
        'settings.manage' => ['Setup', 'Change shop settings and delivery areas'], 'staff.manage' => ['Setup', 'Manage staff and roles'],
    ];

    public const ROLES = [
        'super-admin' => ['Super Admin', '*'],
        'store-manager' => ['Store Manager', ['dashboard.view', 'reports.view', 'costs.view', 'catalogue.manage', 'prices.manage', 'promotions.manage', 'content.manage', 'inventory.view', 'inventory.adjust', 'purchases.manage', 'purchases.approve', 'orders.view', 'orders.manage', 'payments.manage', 'quotations.manage', 'customers.view', 'customers.manage', 'business.approve']],
        'inventory-manager' => ['Inventory Manager', ['dashboard.view', 'inventory.view', 'inventory.adjust', 'purchases.manage', 'orders.view']],
        'sales-manager' => ['Sales Manager', ['dashboard.view', 'reports.view', 'promotions.manage', 'orders.view', 'orders.manage', 'quotations.manage', 'customers.view', 'customers.manage', 'inventory.view']],
        'accountant' => ['Accountant', ['dashboard.view', 'reports.view', 'costs.view', 'orders.view', 'payments.manage', 'customers.view', 'inventory.view']],
        'order-manager' => ['Order Manager', ['orders.view', 'orders.manage', 'inventory.view', 'customers.view']],
        'content-manager' => ['Content Manager', ['catalogue.manage', 'content.manage']],
    ];
}
