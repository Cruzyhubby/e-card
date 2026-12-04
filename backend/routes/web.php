<?php

use App\Http\Controllers\PublicInvitationController;
use App\Http\Controllers\RootController;
use Illuminate\Support\Facades\Route;

Route::get('/', RootController::class);

// Plain-text health check: the framework default loads a CDN script and fonts
// that production CSP blocks anyway.
Route::get('/up', fn () => response('OK', 200, ['Content-Type' => 'text/plain']));

Route::get('/i/{token}', [PublicInvitationController::class, 'show'])->name('invitation.show');
