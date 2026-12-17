<?php

use App\Http\Controllers\PlatformApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/remitova')->middleware('throttle:60,1')->group(function(){
    Route::get('/openapi.json',[PlatformApiController::class,'openApiSpec'])->name('remitova.api.openapi');
    Route::get('/health',[PlatformApiController::class,'health'])->name('remitova.api.health');
    Route::middleware('remitova.api')->group(function(){
        Route::get('/clients',[PlatformApiController::class,'clients'])->middleware('remitova.scope:clients:read');
        Route::get('/clients/{id}',[PlatformApiController::class,'client'])->whereNumber('id')->middleware('remitova.scope:clients:read');
        Route::patch('/clients/{id}',[PlatformApiController::class,'updateClient'])->whereNumber('id')->middleware('remitova.scope:clients:write');
        Route::get('/transactions',[PlatformApiController::class,'transactions'])->middleware('remitova.scope:transactions:read');
        Route::get('/invoices',[PlatformApiController::class,'invoices'])->middleware('remitova.scope:invoices:read');
        Route::get('/invoices/{id}',[PlatformApiController::class,'invoice'])->whereNumber('id')->middleware('remitova.scope:invoices:read');
        Route::post('/orders',[PlatformApiController::class,'createOrder'])->middleware('remitova.scope:orders:write');
        Route::get('/tickets',[PlatformApiController::class,'tickets'])->middleware('remitova.scope:tickets:read');
        Route::get('/tickets/{id}',[PlatformApiController::class,'ticket'])->whereNumber('id')->middleware('remitova.scope:tickets:read');
        Route::post('/tickets',[PlatformApiController::class,'openTicket'])->middleware('remitova.scope:tickets:write');
        Route::post('/tickets/{id}/reply',[PlatformApiController::class,'replyToTicket'])->whereNumber('id')->middleware('remitova.scope:tickets:write');
        Route::post('/emails',[PlatformApiController::class,'sendEmail'])->middleware(['remitova.scope:emails:write','throttle:10,1']);
    });
});
