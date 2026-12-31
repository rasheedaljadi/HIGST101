<?php

use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;
use Webkul\MobileApi\Http\Controllers\GraphQLController;

Route::group(['middleware' => ['web', PreventRequestsDuringMaintenance::class, 'throttle:60,1', 'storefront.key']], function () {
    Route::post('graphql', [GraphQLController::class, 'handle'])->name('mobile.graphql');
    Route::get('graphql', [GraphQLController::class, 'handle'])->name('mobile.graphql.get');
});
