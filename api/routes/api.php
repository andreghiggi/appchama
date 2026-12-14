<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CityController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\DriverWalletController;
use App\Http\Controllers\Api\GeocodeController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RideController;
use App\Http\Controllers\Api\RideExtraController;
use App\Http\Controllers\Api\RidePaymentController;
use App\Http\Controllers\Api\SavedAddressController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Webhooks\AsaasWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['tenant'])->group(function () {
    Route::get('/brand-config', [\App\Http\Controllers\Api\BrandConfigController::class, 'show']);
    Route::get('/app-version', [\App\Http\Controllers\Api\AppVersionController::class, 'show']);
    Route::post('/auth/otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:otp-send');
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
    Route::post('/auth/passenger/login', [AuthController::class, 'passengerLogin'])->middleware('throttle:otp-verify');
    Route::post('/auth/driver/login', [AuthController::class, 'driverLogin']);
    Route::post('/auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:otp-verify');
    Route::post('/auth/driver/register', [AuthController::class, 'driverRegister']);
    Route::get('/cities', [CityController::class, 'index']);
    Route::get('/terms/{role}', [\App\Http\Controllers\Api\TermsController::class, 'show']);
    Route::get('/cities/nearby', [CityController::class, 'nearby']);
    Route::get('/cities/nearest', [CityController::class, 'nearest']);
    Route::get('/geocode/reverse', [GeocodeController::class, 'reverse']);
    Route::get('/geocode/search', [GeocodeController::class, 'search']);

    Route::post('/webhooks/asaas', [AsaasWebhookController::class, 'handle']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', fn (Request $request) => $request->user()->load('driver.vehicles'));
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::delete('/account', [\App\Http\Controllers\Api\AccountController::class, 'destroy'])->middleware('throttle:5,1');
        Route::put('/auth/password', [AuthController::class, 'setPassword'])->middleware('throttle:10,1');

        Route::get('/terms-status', [\App\Http\Controllers\Api\TermsController::class, 'status']);
        Route::post('/terms-accept', [\App\Http\Controllers\Api\TermsController::class, 'accept']);
        Route::get('/rides', [RideController::class, 'index']);
        Route::get('/rides/estimate', [RideController::class, 'estimate']);
        Route::get('/rides/active', [RideController::class, 'active']);
        Route::post('/rides', [RideController::class, 'store']);
        Route::get('/rides/{ride}', [RideController::class, 'show']);
        Route::post('/rides/{ride}/accept', [RideController::class, 'accept']);
        Route::post('/rides/{ride}/decline', [RideController::class, 'decline']);
        Route::post('/rides/{ride}/arrive', [RideController::class, 'arrive']);
        Route::post('/rides/{ride}/start', [RideController::class, 'start']);
        Route::post('/rides/{ride}/stops/{index}/arrive', [RideController::class, 'arriveStop'])->whereNumber('index');
        Route::post('/rides/{ride}/stops/{index}/depart', [RideController::class, 'departStop'])->whereNumber('index');
        Route::post('/rides/{ride}/complete', [RideController::class, 'complete']);
        Route::post('/rides/{ride}/cancel', [RideController::class, 'cancel']);
        Route::get('/rides/{ride}/extras', [RideExtraController::class, 'index']);
        Route::post('/rides/{ride}/extras', [RideExtraController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/rides/{ride}/extras/{extra}/accept', [RideExtraController::class, 'accept']);
        Route::post('/rides/{ride}/extras/{extra}/dispute', [RideExtraController::class, 'dispute']);
        Route::post('/rides/{ride}/extras/{extra}/cancel', [RideExtraController::class, 'cancel']);
        Route::post('/rides/{ride}/rate', [RideController::class, 'rate']);
        Route::get('/rides/{ride}/payment', [RidePaymentController::class, 'show']);
        Route::post('/rides/{ride}/pay', [RidePaymentController::class, 'pay']);
        Route::post('/rides/{ride}/payment/cancel', [RidePaymentController::class, 'cancel']);
        Route::post('/rides/{ride}/payment-method', [RidePaymentController::class, 'chooseMethod']);
        Route::post('/rides/{ride}/confirm-direct-payment', [RidePaymentController::class, 'confirmDirect']);
        Route::get('/rides/{ride}/direct-pix', [RidePaymentController::class, 'directPix']);
        Route::get('/drivers/withdrawals/quote', [DriverWalletController::class, 'withdrawalQuote']);

        Route::post('/devices', [\App\Http\Controllers\Api\DeviceTokenController::class, 'store']);
        Route::delete('/devices', [\App\Http\Controllers\Api\DeviceTokenController::class, 'destroy']);
        Route::get('/drivers/nearby', [DriverController::class, 'nearby']);
        Route::post('/drivers/location', [DriverController::class, 'updateLocation']);
        Route::post('/drivers/registration-code/confirm', [DriverController::class, 'confirmRegistrationCode']);
        Route::post('/drivers/online', [DriverController::class, 'goOnline']);
        Route::post('/drivers/offline', [DriverController::class, 'goOffline']);
        Route::get('/drivers/dashboard', [DriverController::class, 'dashboard']);
        Route::get('/drivers/offers', [DriverController::class, 'pendingOffer']);
        Route::get('/drivers/wallet', [DriverWalletController::class, 'show']);
        Route::put('/drivers/payout-account', [DriverWalletController::class, 'updatePayoutAccount']);
        Route::post('/drivers/wallet/recharges', [DriverWalletController::class, 'recharge']);
        Route::post('/drivers/withdrawals', [DriverWalletController::class, 'requestWithdrawal']);
        Route::get('/drivers/withdrawals', [DriverWalletController::class, 'listWithdrawals']);
        Route::get('/drivers/earnings-report', [DriverWalletController::class, 'earningsReport']);

        Route::get('/support/tickets', [SupportTicketController::class, 'index']);
        Route::post('/support/tickets', [SupportTicketController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/support/tickets/{supportTicket}', [SupportTicketController::class, 'show']);
        Route::post('/support/tickets/{supportTicket}/messages', [SupportTicketController::class, 'reply'])->middleware('throttle:30,1');
        Route::post('/support/tickets/{supportTicket}/close', [SupportTicketController::class, 'close']);
        Route::post('/rides/{ride}/en-route', [RideController::class, 'enRoute']);
        Route::get('/driver-prefs', [\App\Http\Controllers\Api\RideSocialController::class, 'prefs']);
        Route::post('/rides/{ride}/driver-pref', [\App\Http\Controllers\Api\RideSocialController::class, 'setPref']);
        Route::get('/drivers/earnings-chart', [DriverWalletController::class, 'earningsChart']);
        Route::get('/rides/{ride}/messages', [\App\Http\Controllers\Api\RideSocialController::class, 'messages']);
        Route::post('/rides/{ride}/messages', [\App\Http\Controllers\Api\RideSocialController::class, 'sendMessage'])->middleware('throttle:60,1');
        Route::post('/rides/{ride}/share', [\App\Http\Controllers\Api\RideSocialController::class, 'share']);
        Route::post('/rides/{ride}/sos', [\App\Http\Controllers\Api\RideSocialController::class, 'sos'])->middleware('throttle:10,1');
        Route::post('/rides/{ride}/receipt-link', [\App\Http\Controllers\Api\RideSocialController::class, 'receiptLink']);
        Route::get('/saved-addresses', [SavedAddressController::class, 'index']);
        Route::post('/saved-addresses', [SavedAddressController::class, 'store']);
        Route::delete('/saved-addresses/{savedAddress}', [SavedAddressController::class, 'destroy']);
    });
});
