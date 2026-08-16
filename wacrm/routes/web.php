<?php

use App\Http\Controllers\AccountMemberController;
use App\Http\Controllers\BroadcastController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactCustomValueController;
use App\Http\Controllers\ContactNoteController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\WhatsAppConfigController;
use App\Http\Controllers\WhatsAppSendController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified', 'account'])->name('dashboard');

Route::get('/join/{token}', [JoinController::class, 'show'])->name('join.show');
Route::post('/join/{token}', [JoinController::class, 'redeem'])->middleware('auth')->name('join.redeem');

Route::middleware(['auth', 'account'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/account/members', [AccountMemberController::class, 'index'])->name('members.index');
    Route::patch('/account/members/{member}', [AccountMemberController::class, 'setRole'])->name('members.set-role');
    Route::delete('/account/members/{member}', [AccountMemberController::class, 'remove'])->name('members.remove');
    Route::post('/account/transfer-ownership', [AccountMemberController::class, 'transferOwnership'])->name('account.transfer-ownership');

    Route::get('/account/invitations', [InvitationController::class, 'index'])->name('invitations.index');
    Route::post('/account/invitations', [InvitationController::class, 'store'])->name('invitations.store');
    Route::delete('/account/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::post('/contacts/import', [ContactController::class, 'import'])->name('contacts.import');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
    Route::patch('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
    Route::post('/tags', [TagController::class, 'store'])->name('tags.store');
    Route::patch('/tags/{tag}', [TagController::class, 'update'])->name('tags.update');
    Route::delete('/tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');

    Route::post('/contacts/{contact}/tags', [TagController::class, 'attach'])->name('contacts.tags.attach');
    Route::delete('/contacts/{contact}/tags/{tag}', [TagController::class, 'detach'])->name('contacts.tags.detach');

    Route::get('/custom-fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');
    Route::post('/custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
    Route::patch('/custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('custom-fields.update');
    Route::delete('/custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');

    Route::put('/contacts/{contact}/custom-values', [ContactCustomValueController::class, 'upsert'])->name('contacts.custom-values.upsert');

    Route::get('/contacts/{contact}/notes', [ContactNoteController::class, 'index'])->name('contacts.notes.index');
    Route::post('/contacts/{contact}/notes', [ContactNoteController::class, 'store'])->name('contacts.notes.store');
    Route::patch('/contacts/{contact}/notes/{note}', [ContactNoteController::class, 'update'])->name('contacts.notes.update');
    Route::delete('/contacts/{contact}/notes/{note}', [ContactNoteController::class, 'destroy'])->name('contacts.notes.destroy');

    Route::get('/whatsapp/config', [WhatsAppConfigController::class, 'show'])->middleware('role:admin')->name('whatsapp.config.show');
    Route::post('/whatsapp/config', [WhatsAppConfigController::class, 'store'])->middleware('role:admin')->name('whatsapp.config.store');
    Route::delete('/whatsapp/config', [WhatsAppConfigController::class, 'destroy'])->middleware('role:admin')->name('whatsapp.config.destroy');
    Route::post('/whatsapp/send', [WhatsAppSendController::class, 'store'])->middleware('role:agent')->name('whatsapp.send');

    Route::get('/templates', [MessageTemplateController::class, 'index'])->name('templates.index');
    Route::post('/templates', [MessageTemplateController::class, 'store'])->middleware('role:admin')->name('templates.store');
    Route::get('/templates/{template}', [MessageTemplateController::class, 'show'])->name('templates.show');
    Route::patch('/templates/{template}', [MessageTemplateController::class, 'update'])->middleware('role:admin')->name('templates.update');
    Route::delete('/templates/{template}', [MessageTemplateController::class, 'destroy'])->middleware('role:admin')->name('templates.destroy');
    Route::post('/templates/{template}/submit', [MessageTemplateController::class, 'submit'])->middleware('role:admin')->name('templates.submit');

    Route::get('/broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
    Route::post('/broadcasts', [BroadcastController::class, 'store'])->middleware('role:agent')->name('broadcasts.store');
    Route::get('/broadcasts/{broadcast}', [BroadcastController::class, 'show'])->name('broadcasts.show');
    Route::post('/broadcasts/{broadcast}/send', [BroadcastController::class, 'send'])->middleware('role:agent')->name('broadcasts.send');
    Route::post('/broadcasts/{broadcast}/resume', [BroadcastController::class, 'resume'])->middleware('role:agent')->name('broadcasts.resume');
    Route::delete('/broadcasts/{broadcast}', [BroadcastController::class, 'destroy'])->middleware('role:agent')->name('broadcasts.destroy');
});

require __DIR__.'/auth.php';
