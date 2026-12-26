<?php

use App\Http\Controllers\ClosingPdfController;
use App\Http\Controllers\ExpenseCsvExportController;
use App\Http\Controllers\ParticipantClosingPdfController;
use App\Http\Controllers\SwitchLanguageController;
use App\Http\Middleware\EnsureHouseholdAdmin;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::passkeys();
Route::get('/language/{locale}', SwitchLanguageController::class)->name('language.switch');
Route::get('/expenses/export.csv', ExpenseCsvExportController::class)
    ->middleware(['auth', EnsureHouseholdAdmin::class, 'throttle:30,1'])->name('expenses.export.csv');
Route::get('/closings/{closing}/pdf', ClosingPdfController::class)
    ->middleware(['auth', EnsureHouseholdAdmin::class, 'throttle:30,1'])->name('closings.pdf');
Route::get('/closings/{closing}/participants/{participant}/pdf', ParticipantClosingPdfController::class)
    ->middleware(['auth', EnsureHouseholdAdmin::class, 'throttle:30,1'])->name('closings.participant.pdf');
