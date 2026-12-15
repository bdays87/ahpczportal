<?php

use App\Http\Controllers\Api\SageConnectorController;
use App\Http\Middleware\VerifySageConnectorApiKey;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sage Connector API Routes
|--------------------------------------------------------------------------
|
| These routes implement the Portal API Contract expected by the SageConnector
| middleware service. All routes require X-Api-Key authentication.
|
| See: SAGE_PASTEL_INTEGRATION_GUIDE.md for complete documentation
|
*/

Route::prefix('api/connector')->middleware(VerifySageConnectorApiKey::class)->group(function () {
    
    // PULL endpoints - Connector fetches pending records
    Route::get('/customers/pending', [SageConnectorController::class, 'getPendingCustomers'])
         ->name('connector.customers.pending');
    
    Route::get('/orders/pending', [SageConnectorController::class, 'getPendingOrders'])
         ->name('connector.orders.pending');
    
    Route::get('/receipts/pending', [SageConnectorController::class, 'getPendingReceipts'])
         ->name('connector.receipts.pending');

    // The cashbook accounts and receipt codes Sage offers, so staff can pick them on the Sage items page
    Route::post('/cashbook-accounts', [SageConnectorController::class, 'receiveCashbookAccounts'])
         ->name('connector.cashbook.push');

    // ACK endpoint - Connector acknowledges sync results
    Route::post('/ack', [SageConnectorController::class, 'receiveAck'])
         ->name('connector.ack');
    
    // PUSH endpoints - Connector pushes data from Sage
    Route::post('/invoices', [SageConnectorController::class, 'receiveInvoice'])
         ->name('connector.invoices.push');
    
    Route::post('/statements', [SageConnectorController::class, 'receiveStatement'])
         ->name('connector.statements.push');

    // Balances not in Sage's list are paid off
    Route::post('/statements/complete', [SageConnectorController::class, 'completeStatements'])
         ->name('connector.statements.complete');

    // Statements asked for on a customer profile: connector fetches the requests and sends the lines back
    Route::get('/statements/requests', [SageConnectorController::class, 'getStatementRequests'])
         ->name('connector.statements.requests');

    Route::post('/statements/transactions', [SageConnectorController::class, 'receiveTransactions'])
         ->name('connector.statements.transactions');
});
