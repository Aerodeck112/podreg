<?php

use App\Domain\Chat\ChatServiceProvider;
use App\Http\Controllers\Chat\ChatController;
use Illuminate\Support\Facades\Route;

/*
 | Asistent AI — endpoint fără limbă (limba vine în cerere, din pagina curentă).
 | Sesiunea de chat este pe token anonim (în browser: sessionStorage); nu folosește cookie-uri opționale.
 */
app()->register(ChatServiceProvider::class);

Route::post('chat/message', [ChatController::class, 'message'])->middleware('throttle:chat')->name('chat.message');
