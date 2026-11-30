<?php

use Illuminate\Support\Facades\Route;

// Outside the `web` group: no cookies, no CSRF, no setup redirect. (The MCP endpoint itself is in routes/ai.php.)
// A node accepts pushes from the main LabMan here (it has its own bearer token and answers 404 unless in node mode).
Route::post('/node/push', \App\Http\Controllers\NodePushController::class)->middleware('throttle:60,1')->name('node.push');
