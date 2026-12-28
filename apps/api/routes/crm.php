<?php

use App\Http\Controllers\Api\V1\Crm\CrmWorkspaceController;
use App\Http\Controllers\Api\V1\Organisations\OrganisationDashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'account.active', 'verified'])
    ->prefix('organisations/{organisation}')
    ->middleware('tenant.organisation')
    ->group(function (): void {
        Route::get('/overview', [OrganisationDashboardController::class, 'show']);
        Route::get('/customers', [CrmWorkspaceController::class, 'customers']);
        Route::get('/customers/{customer}', [CrmWorkspaceController::class, 'customer']);
        Route::get('/invoices', [CrmWorkspaceController::class, 'invoices']);
        Route::post('/bookings/{booking}/invoices', [CrmWorkspaceController::class, 'issueInvoice'])->middleware('throttle:10,1,invoice-issue');
        Route::get('/invoices/{invoice}', [CrmWorkspaceController::class, 'invoice']);
        Route::get('/invoices/{invoice}/document', [CrmWorkspaceController::class, 'invoiceDocument'])->middleware('throttle:30,1,invoice-document');
        Route::get('/communications', [CrmWorkspaceController::class, 'conversations']);
        Route::post('/communications', [CrmWorkspaceController::class, 'createConversation'])->middleware('throttle:20,1,crm-conversation');
        Route::get('/communications/{conversation}/messages', [CrmWorkspaceController::class, 'messages']);
        Route::post('/communications/{conversation}/messages', [CrmWorkspaceController::class, 'createMessage'])->middleware('throttle:20,1,crm-message');
        Route::post('/communications/{conversation}/read', [CrmWorkspaceController::class, 'markConversationRead'])->middleware('throttle:60,1,crm-conversation-read');
    });
