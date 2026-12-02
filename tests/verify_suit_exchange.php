<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$httpKernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$consoleKernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$consoleKernel->bootstrap();

use App\Http\Controllers\ReportingController;
use App\Http\Controllers\SaleExchangeController;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleExchange;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\WarehouseStock;
use App\Services\BalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

echo "========================================================================\n";
echo "           SUIT EXCHANGE & APP HEALTH VERIFICATION SUITE                \n";
echo "========================================================================\n\n";

$user = User::first();

$results = [
    'app_health' => false,
    'sales_menu_button' => false,
    'invoice_lookup' => false,
    'exchange_extra_payment' => false,
    'exchange_customer_credit' => false,
    'exchange_walkin_refund' => false,
    'exchange_damaged_stock' => false,
];

// =========================================================================
// 1. APP HEALTH & SALES MENU BUTTON VERIFICATION
// =========================================================================
echo "--- 1. Checking Core HTTP Routes & Sales Menu Exchange Button ---\n";
try {
    Auth::logout();
    $resRoot = $httpKernel->handle(Request::create('/', 'GET'));
    $resLogin = $httpKernel->handle(Request::create('/software', 'GET'));

    Auth::login($user);
    $resHome = $httpKernel->handle(Request::create('/home', 'GET'));
    $resSale = $httpKernel->handle(Request::create('/sale', 'GET'));
    $resExCreate = $httpKernel->handle(Request::create('/sale/exchange/create', 'GET'));
    $resExIndex = $httpKernel->handle(Request::create('/sale/exchange', 'GET'));

    echo "  GET /                     => HTTP {$resRoot->getStatusCode()}\n";
    echo "  GET /software (Login)     => HTTP {$resLogin->getStatusCode()}\n";
    echo "  GET /home (Dashboard)     => HTTP {$resHome->getStatusCode()}\n";
    echo "  GET /sale                 => HTTP {$resSale->getStatusCode()}\n";
    echo "  GET /sale/exchange/create => HTTP {$resExCreate->getStatusCode()}\n";
    echo "  GET /sale/exchange        => HTTP {$resExIndex->getStatusCode()}\n";

    if ($resRoot->getStatusCode() == 302 && $resLogin->getStatusCode() == 200 && $resHome->getStatusCode() == 200
        && $resSale->getStatusCode() == 200 && $resExCreate->getStatusCode() == 200 && $resExIndex->getStatusCode() == 200) {
        $results['app_health'] = true;
    }

    $saleHtml = $resSale->getContent();
    $hasBtn = (strpos($saleHtml, '/sale/exchange/create') !== false && strpos($saleHtml, 'Exchange') !== false);
    echo "  Sales Menu & Header contain Exchange button: " . ($hasBtn ? 'YES' : 'NO') . "\n";
    if ($hasBtn) {
        $results['sales_menu_button'] = true;
    }
} catch (\Throwable $e) {
    echo "  EXCEPTION: " . $e->getMessage() . "\n";
}
echo "\n";

$exCtrl = app(SaleExchangeController::class);
$repCtrl = app(ReportingController::class);
$balanceService = app(BalanceService::class);
$cashAccId = $balanceService->getCashAccountId();
$salesRevId = $balanceService->getSalesRevenueId();

// =========================================================================
// 2. ORIGINAL INVOICE & REPLACEMENT SEARCH VERIFICATION
// =========================================================================
echo "--- 2. Checking Original Invoice Lookup & Replacement Variant Search ---\n";
try {
    $invRes = json_decode($exCtrl->getInvoiceItems(25)->getContent(), true);
    $searchRes = json_decode($exCtrl->searchProducts(new Request(['q' => 'Bandal', 'warehouse_id' => 1]))->getContent(), true);

    echo "  Invoice #25 items loaded: " . count($invRes['items'] ?? []) . "\n";
    echo "  Search 'Bandal' variants returned: " . count($searchRes['products'] ?? []) . "\n";
    if (!empty($invRes['status']) && count($invRes['items']) > 0 && !empty($searchRes['status']) && count($searchRes['products']) >= 3) {
        echo "  Sample Invoice Item: {$invRes['items'][0]['product_name']} {$invRes['items'][0]['variant_label']} | Rate: {$invRes['items'][0]['price']} | Returnable: {$invRes['items'][0]['remaining_returnable']}\n";
        echo "  Sample Search Variant: {$searchRes['products'][0]['text']}\n";
        $results['invoice_lookup'] = true;
    }
} catch (\Throwable $e) {
    echo "  EXCEPTION: " . $e->getMessage() . "\n";
}
echo "\n";

// =========================================================================
// 3. TEST A: EXTRA PAYMENT (Replacement Suit More Expensive, Walk-in Inv #24)
// =========================================================================
echo "--- 3. Test A: New Suit More Expensive (+500 Extra Payment, Walk-in) ---\n";
DB::beginTransaction();
try {
    $sale24Item = SaleItem::where('sale_id', 24)->first(); // Prod #7 (price 1000)
    $prod1 = Product::find(1); // Price 1500, Stock 1
    $prod1Variant = base64_encode(json_encode(json_decode($prod1->color, true)[0]));

    $initP7Wh = (float)WarehouseStock::where('product_id', 7)->where('warehouse_id', 1)->value('total_pieces');
    $initP1Wh = (float)WarehouseStock::where('product_id', 1)->where('warehouse_id', 1)->value('total_pieces');
    $initP7OnHand = (float)DB::table('v_stock_onhand')->where('product_id', 7)->value('onhand_qty');
    $initP1OnHand = (float)DB::table('v_stock_onhand')->where('product_id', 1)->value('onhand_qty');
    $initCashBal = (float)Account::find($cashAccId)->current_balance;
    $initRevBal = (float)Account::find($salesRevId)->current_balance;

    $req = new Request([
        'original_sale_id' => 24,
        'customer_id' => 'walkin',
        'warehouse_id' => 1,
        'exchange_date' => date('Y-m-d'),
        'action' => 'save_and_print',
        'ret_sale_item_id' => [$sale24Item->id],
        'ret_product_id' => [$sale24Item->product_id],
        'ret_color' => [$sale24Item->color],
        'ret_qty' => [1],
        'ret_price' => [1000],
        'ret_disc' => [0],
        'ret_condition' => ['good'],
        'rep_product_id' => [1],
        'rep_color' => [$prod1Variant],
        'rep_qty' => [1],
        'rep_price' => [1500],
        'rep_disc' => [0],
        'extra_discount' => 0,
        'settlement_type' => 'extra_cash',
        'payment_account_id' => $cashAccId,
        'remarks' => 'Walk-in exchange test to higher priced suit',
    ]);

    $res = $exCtrl->store($req);
    $ex = SaleExchange::latest('id')->first();
    $postP7Wh = (float)WarehouseStock::where('product_id', 7)->where('warehouse_id', 1)->value('total_pieces');
    $postP1Wh = (float)WarehouseStock::where('product_id', 1)->where('warehouse_id', 1)->value('total_pieces');
    $postP7OnHand = (float)DB::table('v_stock_onhand')->where('product_id', 7)->value('onhand_qty');
    $postP1OnHand = (float)DB::table('v_stock_onhand')->where('product_id', 1)->value('onhand_qty');
    $postCashBal = (float)Account::find($cashAccId)->current_balance;
    $postRevBal = (float)Account::find($salesRevId)->current_balance;

    $printCheck = $httpKernel->handle(Request::create('/sale/exchange/' . $ex->id . '/print', 'GET'));
    $viewCheck = $httpKernel->handle(Request::create('/sale/exchange/' . $ex->id . '/view', 'GET'));

    echo "  Exchange #{$ex->exchange_no}: Return={$ex->return_total}, Replacement={$ex->replacement_total}, Diff={$ex->difference_amount}, Paid={$ex->paid_amount}\n";
    echo "  Prod #7 WH Stock: {$initP7Wh} -> {$postP7Wh} (Expected +1) | OnHand: {$initP7OnHand} -> {$postP7OnHand}\n";
    echo "  Prod #1 WH Stock: {$initP1Wh} -> {$postP1Wh} (Expected -1) | OnHand: {$initP1OnHand} -> {$postP1OnHand}\n";
    echo "  Cash Bal Diff: " . ($postCashBal - $initCashBal) . " (Expected +500) | Revenue Bal Diff: " . ($postRevBal - $initRevBal) . " (Expected -500 Credit)\n";
    echo "  Print Status: {$printCheck->getStatusCode()}, View Status: {$viewCheck->getStatusCode()}\n";

    if ($ex->difference_amount == 500 && $ex->paid_amount == 500
        && ($postP7Wh - $initP7Wh) == 1 && ($postP1Wh - $initP1Wh) == -1
        && ($postP7OnHand - $initP7OnHand) == 1 && ($postP1OnHand - $initP1OnHand) == -1
        && ($postCashBal - $initCashBal) == 500 && abs(($postRevBal - $initRevBal) - (-500)) < 0.01
        && $printCheck->getStatusCode() == 200 && $viewCheck->getStatusCode() == 200
        && strpos($res->headers->get('Location'), '/print') !== false) {
        echo "  RESULT: PASS\n";
        $results['exchange_extra_payment'] = true;
    } else {
        echo "  RESULT: FAIL (Session err: " . session('error') . ")\n";
    }
} catch (\Throwable $e) {
    echo "  EXCEPTION: " . $e->getMessage() . "\n";
} finally {
    DB::rollBack();
}
echo "\n";

// =========================================================================
// 4. TEST B: CHEAPER SUIT -> CUSTOMER LEDGER CREDIT (Registered Inv #25)
// =========================================================================
echo "--- 4. Test B: Replacement Suit Cheaper -> Customer Ledger Credit (Registered Inv #25) ---\n";
DB::beginTransaction();
try {
    $sale25 = Sale::find(25);
    $sale25Item = SaleItem::where('sale_id', 25)->where('total_pieces', 5)->first(); // Product #5 Roll 3, rate 200/pc, 5 pcs = 1000
    $prod6 = Product::find(6); // Price 150
    $prod6Variant = base64_encode(json_encode(json_decode($prod6->color, true)[0]));

    $cust = Customer::find($sale25->customer_id);
    $initCustBal = (float)$cust->previous_balance;
    $initP5Wh = (float)WarehouseStock::where('product_id', 5)->where('warehouse_id', 1)->value('total_pieces');
    $initP6Wh = (float)WarehouseStock::where('product_id', 6)->where('warehouse_id', 1)->value('total_pieces');

    $req = new Request([
        'original_sale_id' => 25,
        'customer_id' => $sale25->customer_id,
        'warehouse_id' => 1,
        'exchange_date' => date('Y-m-d'),
        'action' => 'save',
        'ret_sale_item_id' => [$sale25Item->id],
        'ret_product_id' => [$sale25Item->product_id],
        'ret_color' => [$sale25Item->color],
        'ret_qty' => [5],
        'ret_price' => [200],
        'ret_disc' => [0],
        'ret_condition' => ['good'],
        'rep_product_id' => [6],
        'rep_color' => [$prod6Variant],
        'rep_qty' => [2],
        'rep_price' => [150],
        'rep_disc' => [0],
        'settlement_type' => 'customer_credit',
    ]);

    $res = $exCtrl->store($req);
    $ex = SaleExchange::latest('id')->first();
    $cust->refresh();
    $postCustBal = (float)$cust->previous_balance;
    $postP5Wh = (float)WarehouseStock::where('product_id', 5)->where('warehouse_id', 1)->value('total_pieces');
    $postP6Wh = (float)WarehouseStock::where('product_id', 6)->where('warehouse_id', 1)->value('total_pieces');

    // Check ReportingController Item Stock Report for Product #5 & #6
    $repP5 = json_decode($repCtrl->fetchItemStock(new Request(['product_id' => 5, 'warehouse_id' => 1]))->getContent(), true);
    $repP6 = json_decode($repCtrl->fetchItemStock(new Request(['product_id' => 6, 'warehouse_id' => 1]))->getContent(), true);

    echo "  Exchange #{$ex->exchange_no}: Return={$ex->return_total}, Replacement={$ex->replacement_total}, Diff={$ex->difference_amount}, Credit={$ex->credit_amount}\n";
    echo "  Customer Balance: {$initCustBal} -> {$postCustBal} (Expected -700 credit)\n";
    echo "  Prod #5 WH Stock: {$initP5Wh} -> {$postP5Wh} (Expected +5) | Report Total: {$repP5['total_current_stock']}\n";
    echo "  Prod #6 WH Stock: {$initP6Wh} -> {$postP6Wh} (Expected -2) | Report Total: {$repP6['total_current_stock']}\n";

    if ($ex->difference_amount == -700 && $ex->credit_amount == 700
        && ($postCustBal - $initCustBal) == -700
        && ($postP5Wh - $initP5Wh) == 5 && ($postP6Wh - $initP6Wh) == -2
        && (float)$repP6['total_current_stock'] == 6) {
        echo "  RESULT: PASS\n";
        $results['exchange_customer_credit'] = true;
    } else {
        echo "  RESULT: FAIL (Session err: " . session('error') . ")\n";
    }
} catch (\Throwable $e) {
    echo "  EXCEPTION: " . $e->getMessage() . "\n";
} finally {
    DB::rollBack();
}
echo "\n";

// =========================================================================
// 5. TEST C: CHEAPER SUIT -> WALK-IN CASH REFUND (Inv #24)
// =========================================================================
echo "--- 5. Test C: Replacement Suit Cheaper -> Walk-in Cash Refund (Inv #24) ---\n";
DB::beginTransaction();
try {
    $sale24Item = SaleItem::where('sale_id', 24)->first();
    $prod6 = Product::find(6);
    $prod6Variant = base64_encode(json_encode(json_decode($prod6->color, true)[0]));

    $initCashBal = (float)Account::find($cashAccId)->current_balance;
    $initLedgerCount = CustomerLedger::count();

    $req = new Request([
        'original_sale_id' => 24,
        'customer_id' => 'walkin',
        'warehouse_id' => 1,
        'exchange_date' => date('Y-m-d'),
        'action' => 'save',
        'ret_sale_item_id' => [$sale24Item->id],
        'ret_product_id' => [$sale24Item->product_id],
        'ret_color' => [$sale24Item->color],
        'ret_qty' => [1],
        'ret_price' => [1000],
        'ret_disc' => [0],
        'ret_condition' => ['good'],
        'rep_product_id' => [6],
        'rep_color' => [$prod6Variant],
        'rep_qty' => [2],
        'rep_price' => [150],
        'rep_disc' => [0],
        'settlement_type' => 'cash_refund',
        'payment_account_id' => $cashAccId,
    ]);

    $exCtrl->store($req);
    $ex = SaleExchange::latest('id')->first();
    $postCashBal = (float)Account::find($cashAccId)->current_balance;
    $postLedgerCount = CustomerLedger::count();

    echo "  Exchange #{$ex->exchange_no}: Return={$ex->return_total}, Replacement={$ex->replacement_total}, Diff={$ex->difference_amount}, Refund={$ex->refund_amount}\n";
    echo "  Cash Bal Diff: " . ($postCashBal - $initCashBal) . " (Expected -700) | CustomerLedger Count Changed: " . ($postLedgerCount - $initLedgerCount) . " (Expected 0)\n";

    if ($ex->difference_amount == -700 && $ex->refund_amount == 700
        && ($postCashBal - $initCashBal) == -700 && $postLedgerCount === $initLedgerCount) {
        echo "  RESULT: PASS\n";
        $results['exchange_walkin_refund'] = true;
    } else {
        echo "  RESULT: FAIL\n";
    }
} catch (\Throwable $e) {
    echo "  EXCEPTION: " . $e->getMessage() . "\n";
} finally {
    DB::rollBack();
}
echo "\n";

// =========================================================================
// 6. TEST D: DAMAGED RETURN IN EXCHANGE DOES NOT INCREASE SALABLE STOCK
// =========================================================================
echo "--- 6. Test D: Damaged Returned Suit Stays Separate From Salable Stock ---\n";
DB::beginTransaction();
try {
    $sale24Item = SaleItem::where('sale_id', 24)->first();
    $prod6 = Product::find(6);
    $prod6Variant = base64_encode(json_encode(json_decode($prod6->color, true)[0]));

    $initP7Wh = (float)WarehouseStock::where('product_id', 7)->where('warehouse_id', 1)->value('total_pieces');
    $initP7OnHand = (float)DB::table('v_stock_onhand')->where('product_id', 7)->value('onhand_qty');
    $initP6Wh = (float)WarehouseStock::where('product_id', 6)->where('warehouse_id', 1)->value('total_pieces');

    $req = new Request([
        'original_sale_id' => 24,
        'customer_id' => 'walkin',
        'warehouse_id' => 1,
        'exchange_date' => date('Y-m-d'),
        'action' => 'save',
        'ret_sale_item_id' => [$sale24Item->id],
        'ret_product_id' => [$sale24Item->product_id],
        'ret_color' => [$sale24Item->color],
        'ret_qty' => [1],
        'ret_price' => [1000],
        'ret_disc' => [0],
        'ret_condition' => ['damaged'],
        'rep_product_id' => [6],
        'rep_color' => [$prod6Variant],
        'rep_qty' => [1],
        'rep_price' => [150],
        'rep_disc' => [0],
        'settlement_type' => 'cash_refund',
        'payment_account_id' => $cashAccId,
    ]);

    $exCtrl->store($req);
    $ex = SaleExchange::latest('id')->first();
    $postP7Wh = (float)WarehouseStock::where('product_id', 7)->where('warehouse_id', 1)->value('total_pieces');
    $postP7OnHand = (float)DB::table('v_stock_onhand')->where('product_id', 7)->value('onhand_qty');
    $postP6Wh = (float)WarehouseStock::where('product_id', 6)->where('warehouse_id', 1)->value('total_pieces');
    $damagedMov = DB::table('stock_movements')->where('ref_id', $ex->sale_return_id)->where('ref_type', 'SALE_RETURN_DAMAGED')->first();

    echo "  Damaged Prod #7 WH Stock: {$initP7Wh} -> {$postP7Wh} (Expected 0 change) | OnHand: {$initP7OnHand} -> {$postP7OnHand}\n";
    echo "  Replacement Prod #6 WH Stock: {$initP6Wh} -> {$postP6Wh} (Expected -1)\n";
    echo "  Damaged Movement recorded (qty=0): " . ($damagedMov && (float)$damagedMov->qty == 0 ? 'YES' : 'NO') . "\n";

    if ($postP7Wh == $initP7Wh && $postP7OnHand == $initP7OnHand && ($postP6Wh - $initP6Wh) == -1 && $damagedMov && (float)$damagedMov->qty == 0) {
        echo "  RESULT: PASS\n";
        $results['exchange_damaged_stock'] = true;
    } else {
        echo "  RESULT: FAIL\n";
    }
} catch (\Throwable $e) {
    echo "  EXCEPTION: " . $e->getMessage() . "\n";
} finally {
    DB::rollBack();
}
echo "\n";

// Verify zero test rows remain in DB
$remainingExchanges = SaleExchange::count();
echo "Remaining SaleExchange rows in DB after rollbacks: {$remainingExchanges} (Expected: 0)\n\n";

echo "==================== SUMMARY ====================\n";
foreach ($results as $k => $v) {
    echo strtoupper($k) . ": " . ($v ? "PASS" : "FAIL") . "\n";
}
