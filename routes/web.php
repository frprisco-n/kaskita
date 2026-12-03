<?php

use App\Http\Controllers\Admin\BillController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FinancialSummaryController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Member\BillController as MemberBillController;
use App\Http\Controllers\Member\DashboardController as MemberDashboardController;
use App\Http\Controllers\Member\PaymentController as MemberPaymentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('home')
        : redirect()->route('login');
});

Route::middleware(['auth', 'active'])->group(function () {

    // Redirect user to dashboard based on role.
    Route::get('/home', function (Request $request) {
        $user = $request->user();

        abort_unless($user, 401);

        return match ($user->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'member' => redirect()->route('member.dashboard'),
            default => abort(403),
        };
    })->name('home');

    // Admin routes.
    Route::middleware('role:admin')
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('/dashboard', [AdminDashboardController::class, 'index'])
                ->name('dashboard');

            Route::get('/financial-summary', [FinancialSummaryController::class, 'index'])
                ->name('financial-summary.index');

            Route::get('/members', [MemberController::class, 'index'])
                ->name('members.index');

            Route::get('/members/create', [MemberController::class, 'create'])
                ->name('members.create');

            Route::post('/members', [MemberController::class, 'store'])
                ->name('members.store');

            Route::get('/members/{member}', [MemberController::class, 'show'])
                ->name('members.show');

            Route::get('/members/{member}/edit', [MemberController::class, 'edit'])
                ->name('members.edit');

            Route::put('/members/{member}', [MemberController::class, 'update'])
                ->name('members.update');

            Route::patch('/members/{member}/deactivate', [MemberController::class, 'deactivate'])
                ->name('members.deactivate');

            Route::patch('/members/{member}/activate', [MemberController::class, 'activate'])
                ->name('members.activate');

            Route::get('/bills', [BillController::class, 'index'])
                ->name('bills.index');

            Route::get('/bills/create', [BillController::class, 'create'])
                ->name('bills.create');

            Route::post('/bills', [BillController::class, 'store'])
                ->name('bills.store');

            Route::get('/bills/{bill}', [BillController::class, 'show'])
                ->name('bills.show');

            Route::get('/bills/{bill}/edit', [BillController::class, 'edit'])
                ->name('bills.edit');

            Route::put('/bills/{bill}', [BillController::class, 'update'])
                ->name('bills.update');

            Route::patch('/bills/{bill}/publish', [BillController::class, 'publish'])
                ->name('bills.publish');

            Route::get('/payments', [AdminPaymentController::class, 'index'])
                ->name('payments.index');

            Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])
                ->name('payments.show');

            Route::get('/payments/{payment}/proof', [AdminPaymentController::class, 'proof'])
                ->name('payments.proof');

            Route::patch('/payments/{payment}/verify', [AdminPaymentController::class, 'verify'])
                ->name('payments.verify');

            Route::patch('/payments/{payment}/reject', [AdminPaymentController::class, 'reject'])
                ->name('payments.reject');
        });

    // Member routes.
    Route::middleware('role:member')
        ->prefix('member')
        ->name('member.')
        ->group(function () {
            Route::get('/dashboard', [MemberDashboardController::class, 'index'])
                ->name('dashboard');

            Route::get('/bills', [MemberBillController::class, 'index'])
                ->name('bills.index');

            Route::get('/bills/{billMember}', [MemberBillController::class, 'show'])
                ->name('bills.show');

            Route::post('/bills/{billMember}/payments', [MemberPaymentController::class, 'store'])
                ->name('bills.payments.store');

            Route::get('/payments', [MemberPaymentController::class, 'index'])
                ->name('payments.index');

            Route::get('/payments/{payment}/proof', [MemberPaymentController::class, 'proof'])
                ->name('payments.proof');
        });
});