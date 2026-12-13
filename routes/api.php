<?php

use App\Http\Controllers\Api\V1\AttendanceRecordController;
use Illuminate\Support\Facades\Route;

Route::controller(AttendanceRecordController::class)->prefix('v1')->group(function () {
    Route::get('/attendance-records', 'index');
    Route::get('/attendance-records/{attendanceRecord}', 'show');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/attendance-records', 'store');
        Route::match(['put', 'patch'], '/attendance-records/{attendanceRecord}', 'update');
        Route::delete('/attendance-records/{attendanceRecord}', 'destroy');
    });
});
