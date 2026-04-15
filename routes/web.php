<?php

use App\Http\Controllers\AgentDashboardController;
use App\Http\Controllers\CompanyAgentController;
use App\Http\Controllers\CompanyBillController;
use App\Http\Controllers\CompanyDashboardController;
use App\Http\Controllers\CompanyInvoiceController;
use App\Http\Controllers\CompanyPaymentMethodController;
use App\Http\Controllers\PayloadWebhookController;
use App\Http\Controllers\ProcessingAccountController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicInvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return redirect(dashboard_route_for(request()->user()));
})->middleware(['auth'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/processing-account', [ProcessingAccountController::class, 'show'])->name('processing.show');
    Route::post('/processing-account/start', [ProcessingAccountController::class, 'start'])->name('processing.start');
    Route::post('/processing-account/token', [ProcessingAccountController::class, 'token'])->name('processing.token');
    Route::post('/processing-account/complete', [ProcessingAccountController::class, 'complete'])->name('processing.complete');
    Route::post('/processing-account/sync', [ProcessingAccountController::class, 'sync'])->name('processing.sync');
});

Route::middleware(['auth', 'actor:company'])->prefix('company')->name('company.')->group(function () {
    Route::get('/dashboard', CompanyDashboardController::class)->name('dashboard');
    Route::resource('agents', CompanyAgentController::class)->only(['index', 'store', 'destroy']);
    Route::resource('invoices', CompanyInvoiceController::class)->only(['index', 'create', 'store', 'show']);
    Route::resource('bills', CompanyBillController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('bills/{bill}/pay', [CompanyBillController::class, 'pay'])->name('bills.pay');
    Route::post('payment-methods/token', [CompanyPaymentMethodController::class, 'token'])->name('payment-methods.token');
    Route::resource('payment-methods', CompanyPaymentMethodController::class)->only(['index', 'store', 'update', 'destroy']);
});

Route::middleware(['auth', 'actor:agent'])->prefix('agent')->name('agent.')->group(function () {
    Route::get('/dashboard', AgentDashboardController::class)->name('dashboard');
});

Route::get('/pay/invoices/{token}', [PublicInvoiceController::class, 'show'])->name('invoices.public.show');
Route::get('/pay/invoices/{token}/payload/card-token', [PublicInvoiceController::class, 'payloadCardToken'])->name('invoices.public.payload.card-token');
// Plaid link-token route commented out — ACH payments now use Payload.js secure fields.
// Route::get('/pay/invoices/{token}/plaid/link-token', [PublicInvoiceController::class, 'plaidLinkToken'])->name('invoices.public.plaid.link-token');
Route::post('/pay/invoices/{token}', [PublicInvoiceController::class, 'pay'])->name('invoices.public.pay');
Route::get('/pay/invoices/{token}/result', [PublicInvoiceController::class, 'result'])->name('invoices.public.result');
Route::post('/webhooks/payload', PayloadWebhookController::class)->name('webhooks.payload');

require __DIR__.'/auth.php';