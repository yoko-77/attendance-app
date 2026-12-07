<?php

use App\Http\Controllers\AdminStaffAttendanceController;
use App\Http\Controllers\ApplicationDetailController;
use App\Http\Controllers\UserAttendanceController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::get('/', function () {
    return redirect('/login');
});

Route::view('/admin/login', 'admin.admin-login')->middleware('guest');
Route::post('/admin/login', [AuthenticatedSessionController::class, 'store'])->middleware(['guest', 'throttle:login']);
Route::post('/admin/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth');

Route::controller(UserAttendanceController::class)->middleware(['auth', 'verified', 'can:general'])->group(function () {
    Route::get('/attendance', 'create');
    Route::post('/attendance', 'store');
    Route::get('/attendance/list', 'index');
});
Route::controller(UserAttendanceController::class)->middleware(['auth', 'can:general'])->group(function () {
    Route::get('/attendance/report', 'report');
});

Route::controller(ApplicationDetailController::class)->middleware('auth')->group(function () {
    Route::get('/attendance/{id}', 'show');
    Route::post('/attendance/{id}', 'store');
    Route::get('/stamp_correction_request/list', 'index');
    Route::get('/application/{id}', 'showApplication')->middleware('can:general');
    Route::get('/stamp_correction_request/approve/{id}', 'showApproval')->middleware('can:admin');
    Route::post('/stamp_correction_request/approve/{id}', 'approve')->middleware('can:admin');
});
Route::controller(AdminStaffAttendanceController::class)->middleware(['auth', 'can:admin'])->group(function () {
    Route::get('/admin/attendance/list', 'index');
    Route::get('/admin/staff/list', 'staffIndex');
    Route::get('/admin/attendance/staff/{id}', 'staffAttendanceIndex');
    Route::post('/export', 'export');
});
