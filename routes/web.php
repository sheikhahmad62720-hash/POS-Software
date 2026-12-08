<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');

    // Point of sale
    Route::middleware('permission:pos.access')->group(function () {
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
        Route::get('/pos/products', [PosController::class, 'products'])->name('pos.products');
        Route::get('/pos/lookup', [PosController::class, 'lookup'])->name('pos.lookup');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
    });

    // Sales
    Route::get('/sales', [SaleController::class, 'index'])
        ->middleware('permission:sales.view,sales.view_own')->name('sales.index');
    Route::get('/sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view,sales.view_own')->name('sales.show');
    Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt'])
        ->middleware('permission:sales.reprint,sales.view,sales.view_own')->name('sales.receipt');
    Route::post('/sales/{sale}/void', [SaleController::class, 'void'])
        ->middleware('permission:sales.void')->name('sales.void');

    // Sales returns
    Route::middleware('permission:sales.return')->group(function () {
        Route::get('/returns', [SaleReturnController::class, 'index'])->name('returns.index');
        Route::get('/returns/create', [SaleReturnController::class, 'create'])->name('returns.create');
        Route::post('/returns', [SaleReturnController::class, 'store'])->name('returns.store');
        Route::get('/returns/{saleReturn}', [SaleReturnController::class, 'show'])->name('returns.show');
        Route::get('/returns/{saleReturn}/receipt', [SaleReturnController::class, 'receipt'])->name('returns.receipt');
    });

    // Cash shifts
    Route::get('/shifts', [ShiftController::class, 'index'])
        ->middleware('permission:shifts.view,shifts.manage,shifts.open')->name('shifts.index');
    Route::get('/shifts/{shift}', [ShiftController::class, 'show'])
        ->middleware('permission:shifts.view,shifts.manage')->name('shifts.show');
    Route::post('/shifts/open', [ShiftController::class, 'open'])
        ->middleware('permission:shifts.open')->name('shifts.open');
    Route::post('/shifts/{shift}/close', [ShiftController::class, 'close'])
        ->middleware('permission:shifts.close,shifts.manage')->name('shifts.close');
    Route::post('/shifts/{shift}/payout', [ShiftController::class, 'payout'])
        ->middleware('permission:shifts.payout,shifts.manage')->name('shifts.payout');

    // Categories
    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:categories.view')->name('categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware('permission:categories.create')->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])
        ->middleware('permission:categories.edit')->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('permission:categories.delete')->name('categories.destroy');
    Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle'])
        ->middleware('permission:categories.edit')->name('categories.toggle');

    // Units
    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:units.view')->name('units.index');
    Route::post('/units', [UnitController::class, 'store'])
        ->middleware('permission:units.manage')->name('units.store');
    Route::put('/units/{unit}', [UnitController::class, 'update'])
        ->middleware('permission:units.manage')->name('units.update');
    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])
        ->middleware('permission:units.manage')->name('units.destroy');

    // Products
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])
        ->middleware('permission:products.create')->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')->name('products.store');
    Route::get('/products/export', [ProductController::class, 'export'])
        ->middleware('permission:products.import')->name('products.export');
    Route::post('/products/import', [ProductController::class, 'import'])
        ->middleware('permission:products.import')->name('products.import');
    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')->name('products.show');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
        ->middleware('permission:products.edit')->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])
        ->middleware('permission:products.edit')->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.delete')->name('products.destroy');
    Route::patch('/products/{product}/toggle', [ProductController::class, 'toggle'])
        ->middleware('permission:products.edit')->name('products.toggle');
    Route::get('/products/{product}/barcodes', [ProductController::class, 'barcodes'])
        ->middleware('permission:products.view')->name('products.barcodes');

    // Inventory
    Route::get('/inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view')->name('inventory.index');
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])
        ->middleware('permission:inventory.view')->name('inventory.movements');
    Route::get('/inventory/adjust', [InventoryController::class, 'adjustForm'])
        ->middleware('permission:inventory.adjust')->name('inventory.adjust');
    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])
        ->middleware('permission:inventory.adjust')->name('inventory.adjust.store');

    // Suppliers
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:suppliers.view')->name('suppliers.index');
    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:suppliers.manage')->name('suppliers.store');
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])
        ->middleware('permission:suppliers.view')->name('suppliers.show');
    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.manage')->name('suppliers.update');
    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('permission:suppliers.manage')->name('suppliers.destroy');
    Route::patch('/suppliers/{supplier}/toggle', [SupplierController::class, 'toggle'])
        ->middleware('permission:suppliers.manage')->name('suppliers.toggle');
    Route::post('/suppliers/{supplier}/payments', [SupplierController::class, 'payment'])
        ->middleware('permission:purchases.pay')->name('suppliers.payments.store');

    // Customers
    Route::get('/customers', [CustomerController::class, 'index'])
        ->middleware('permission:customers.view')->name('customers.index');
    Route::post('/customers', [CustomerController::class, 'store'])
        ->middleware('permission:customers.manage')->name('customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])
        ->middleware('permission:customers.view')->name('customers.show');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])
        ->middleware('permission:customers.manage')->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])
        ->middleware('permission:customers.manage')->name('customers.destroy');
    Route::patch('/customers/{customer}/toggle', [CustomerController::class, 'toggle'])
        ->middleware('permission:customers.manage')->name('customers.toggle');
    Route::post('/customers/{customer}/payments', [CustomerController::class, 'payment'])
        ->middleware('permission:customers.payments')->name('customers.payments.store');

    // Purchases
    Route::get('/purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.view')->name('purchases.index');
    Route::get('/purchases/create', [PurchaseController::class, 'create'])
        ->middleware('permission:purchases.create')->name('purchases.create');
    Route::post('/purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.create')->name('purchases.store');
    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])
        ->middleware('permission:purchases.view')->name('purchases.show');
    Route::get('/purchases/{purchase}/edit', [PurchaseController::class, 'edit'])
        ->middleware('permission:purchases.edit')->name('purchases.edit');
    Route::put('/purchases/{purchase}', [PurchaseController::class, 'update'])
        ->middleware('permission:purchases.edit')->name('purchases.update');
    Route::post('/purchases/{purchase}/receive', [PurchaseController::class, 'receive'])
        ->middleware('permission:purchases.receive')->name('purchases.receive');
    Route::post('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])
        ->middleware('permission:purchases.cancel')->name('purchases.cancel');
    Route::post('/purchases/{purchase}/payments', [PurchaseController::class, 'payment'])
        ->middleware('permission:purchases.pay')->name('purchases.payments.store');

    // Purchase returns
    Route::get('/purchase-returns', [PurchaseReturnController::class, 'index'])
        ->middleware('permission:purchases.return')->name('purchase-returns.index');
    Route::get('/purchases/{purchase}/return', [PurchaseReturnController::class, 'create'])
        ->middleware('permission:purchases.return')->name('purchase-returns.create');
    Route::post('/purchases/{purchase}/return', [PurchaseReturnController::class, 'store'])
        ->middleware('permission:purchases.return')->name('purchase-returns.store');
    Route::get('/purchase-returns/{purchaseReturn}', [PurchaseReturnController::class, 'show'])
        ->middleware('permission:purchases.return')->name('purchase-returns.show');

    // Expenses
    Route::get('/expenses', [ExpenseController::class, 'index'])
        ->middleware('permission:expenses.view')->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])
        ->middleware('permission:expenses.manage')->name('expenses.store');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])
        ->middleware('permission:expenses.manage')->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])
        ->middleware('permission:expenses.delete')->name('expenses.destroy');
    Route::post('/expense-categories', [ExpenseController::class, 'storeCategory'])
        ->middleware('permission:expenses.manage')->name('expense-categories.store');
    Route::put('/expense-categories/{expenseCategory}', [ExpenseController::class, 'updateCategory'])
        ->middleware('permission:expenses.manage')->name('expense-categories.update');

    // Reports
    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])
        ->middleware('permission:reports.export')->name('reports.export');

    // Users and permissions
    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.view')->name('users.index');
    Route::post('/users', [UserController::class, 'store'])
        ->middleware('permission:users.manage')->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])
        ->middleware('permission:users.manage')->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])
        ->middleware('permission:users.manage')->name('users.update');
    Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])
        ->middleware('permission:users.manage')->name('users.toggle');
    Route::put('/users/{user}/password', [UserController::class, 'resetPassword'])
        ->middleware('permission:users.manage')->name('users.password');
    Route::get('/permissions', [PermissionController::class, 'index'])
        ->middleware('permission:permissions.manage')->name('permissions.index');
    Route::put('/permissions/roles/{role}', [PermissionController::class, 'updateRole'])
        ->middleware('permission:permissions.manage')->name('permissions.roles.update');
    Route::put('/permissions/users/{user}', [PermissionController::class, 'updateUser'])
        ->middleware('permission:permissions.manage')->name('permissions.users.update');

    // Settings
    Route::get('/settings', [SettingController::class, 'index'])
        ->middleware('permission:settings.manage')->name('settings.index');
    Route::put('/settings', [SettingController::class, 'update'])
        ->middleware('permission:settings.manage')->name('settings.update');
    Route::post('/settings/logo', [SettingController::class, 'uploadLogo'])
        ->middleware('permission:settings.manage')->name('settings.logo');
    Route::post('/settings/payment-methods', [SettingController::class, 'storePaymentMethod'])
        ->middleware('permission:payment_methods.manage')->name('settings.payment-methods.store');
    Route::put('/settings/payment-methods/{paymentMethod}', [SettingController::class, 'updatePaymentMethod'])
        ->middleware('permission:payment_methods.manage')->name('settings.payment-methods.update');
    Route::delete('/settings/payment-methods/{paymentMethod}', [SettingController::class, 'destroyPaymentMethod'])
        ->middleware('permission:payment_methods.manage')->name('settings.payment-methods.destroy');

    // Audit logs
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.view')->name('audit.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
});
