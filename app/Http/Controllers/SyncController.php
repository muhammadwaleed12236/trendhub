<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncController extends Controller
{
    /**
     * Check whether outbound cloud sync is enabled (paused by default to prevent unintended sync).
     */
    private function isSyncEnabled(): bool
    {
        return filter_var(env('CLOUD_SYNC_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Standard response when outbound sync is paused.
     */
    private function syncPausedResponse()
    {
        return response()->json([
            'status' => 'paused',
            'sync_paused' => true,
            'message' => 'Cloud sync is currently paused.',
            'synced_sales' => 0,
            'synced_customers' => 0,
            'pulled_count' => 0,
            'updated_count' => 0,
            'created_count' => 0,
        ]);
    }

    /**
     * Get the configured cloud sync URL with fallback.
     */
    private function getCloudSyncUrl(): string
    {
        return rtrim(env('CLOUD_SYNC_URL', 'https://trendhubstore.pk'), '/');
    }

    /**
     * Get the configured sync token with fallback.
     */
    private function getSyncToken(): string
    {
        return env('SYNC_TOKEN', 'trendhub_sync_default_token_2026');
    }

    /**
     * Returns current sync & network status for the frontend POS and dashboard.
     */
    public function syncStatus()
    {
        $pendingSales = Sale::where('is_synced', 0)->count();
        $pendingCustomers = Customer::where('is_synced', 0)->count();
        $pendingReturns = \App\Models\SaleReturn::where('is_synced', 0)->count();
        $pendingExchanges = \App\Models\SaleExchange::where('is_synced', 0)->count();
        $totalPending = $pendingSales + $pendingCustomers + $pendingReturns + $pendingExchanges;
        $cloudUrl = $this->getCloudSyncUrl();

        if (!$this->isSyncEnabled()) {
            return response()->json([
                'status' => 'paused',
                'sync_paused' => true,
                'is_online' => false,
                'pending_sales' => $pendingSales,
                'pending_customers' => $pendingCustomers,
                'pending_sale_returns' => $pendingReturns,
                'pending_sale_exchanges' => $pendingExchanges,
                'total_pending' => $totalPending,
                'cloud_url' => $cloudUrl
            ]);
        }

        $isOnline = false;
        try {
            $resp = Http::timeout(10)
                ->withoutVerifying()
                ->get($cloudUrl . '/api/settings');
            $isOnline = $resp->successful();
        } catch (\Throwable $t) {
            $isOnline = false;
        }

        return response()->json([
            'status' => 'success',
            'is_online' => $isOnline,
            'pending_sales' => $pendingSales,
            'pending_customers' => $pendingCustomers,
            'pending_sale_returns' => $pendingReturns,
            'pending_sale_exchanges' => $pendingExchanges,
            'total_pending' => $totalPending,
            'cloud_url' => $cloudUrl
        ]);
    }

    /**
     * Runs on the local server instance to push data to the cloud.
     */
    public function syncToCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        // 1. Fetch unsynced customers (up to 50)
        $customerModels = Customer::where('is_synced', 0)->limit(50)->get();
        $customers = $customerModels->map(function ($c) {
            if (empty($c->uuid)) {
                $c->uuid = (string) \Illuminate\Support\Str::uuid();
                $c->saveQuietly();
            }
            return $c->toArray();
        })->toArray();

        // 2. Fetch unsynced sales with items (up to 50 per batch)
        $saleModels = Sale::where('is_synced', 0)
            ->with('customer_relation')
            ->orderBy('id', 'asc')
            ->limit(50)
            ->get();

        $sales = $saleModels->map(function ($s) {
            if (empty($s->uuid)) {
                $s->uuid = (string) \Illuminate\Support\Str::uuid();
                $s->saveQuietly();
            }

            $sData = $s->toArray();

            // Map customer local ID to UUID
            $cust = $s->customer_relation ?? Customer::find($s->customer_id);
            $sData['customer_uuid'] = $cust ? $cust->uuid : null;

            // Load items and map product local ID to SKU
            $sData['items'] = SaleItem::where('sale_id', $s->id)->get()->map(function ($item) {
                $iData = $item->toArray();
                $prod = Product::find($item->product_id);
                $iData['product_code'] = $prod ? $prod->item_code : null;
                return $iData;
            })->toArray();

            return $sData;
        })->toArray();

        // 3. Fetch unsynced sale returns (up to 50)
        $returnModels = \App\Models\SaleReturn::where('is_synced', 0)
            ->orderBy('id', 'asc')
            ->limit(50)
            ->get();

        $saleReturns = $returnModels->map(function ($r) {
            return $this->formatSaleReturnForSync($r);
        })->toArray();

        // 4. Fetch unsynced sale exchanges (up to 50)
        $exchangeModels = \App\Models\SaleExchange::where('is_synced', 0)
            ->orderBy('id', 'asc')
            ->limit(50)
            ->get();

        $saleExchanges = $exchangeModels->map(function ($e) {
            return $this->formatSaleExchangeForSync($e);
        })->toArray();

        if (empty($customers) && empty($sales) && empty($saleReturns) && empty($saleExchanges)) {
            return response()->json([
                'status' => 'success',
                'message' => 'All local invoices, returns, exchanges and data are fully synchronized with the cloud!',
                'pending_sales' => 0,
                'pending_customers' => 0,
                'synced_sales' => 0,
                'synced_sale_returns' => 0,
                'synced_sale_exchanges' => 0,
            ]);
        }

        $attempt = 0;
        $maxAttempts = 5;

        while ($attempt < $maxAttempts) {
            $attempt++;
            try {
                // Send payload to cloud via HTTP Client (withoutVerifying to bypass local SSL errors)
                $response = Http::timeout(45)
                    ->withoutVerifying()
                    ->withHeaders([
                        'X-Sync-Token' => $syncToken,
                        'Accept' => 'application/json'
                    ])
                    ->post($cloudSyncUrl . '/api/receive-sync', [
                        'customers' => $customers,
                        'sales' => $sales,
                        'sale_returns' => $saleReturns,
                        'sale_exchanges' => $saleExchanges,
                    ]);

                if ($response->successful()) {
                    $resData = $response->json();
                    if (isset($resData['status']) && $resData['status'] === 'success') {
                        // Update local records to synced
                        if (!empty($customers)) {
                            $custUuids = collect($customers)->pluck('uuid')->filter();
                            Customer::whereIn('uuid', $custUuids)->update(['is_synced' => 1]);
                        }
                        if (!empty($sales)) {
                            $saleUuids = collect($sales)->pluck('uuid')->filter();
                            Sale::whereIn('uuid', $saleUuids)->update(['is_synced' => 1]);
                        }
                        if (!empty($saleReturns)) {
                            $retUuids = collect($saleReturns)->pluck('uuid')->filter();
                            \App\Models\SaleReturn::whereIn('uuid', $retUuids)->update(['is_synced' => 1]);
                        }
                        if (!empty($saleExchanges)) {
                            $exUuids = collect($saleExchanges)->pluck('uuid')->filter();
                            \App\Models\SaleExchange::whereIn('uuid', $exUuids)->update(['is_synced' => 1]);
                        }

                        $remainingSales = Sale::where('is_synced', 0)->count();

                        return response()->json([
                            'status' => 'success',
                            'message' => 'Cloud sync done! ' . count($sales) . ' sales, ' . count($saleReturns) . ' returns, ' . count($saleExchanges) . ' exchanges synced.',
                            'synced_sales' => count($sales),
                            'synced_sale_returns' => count($saleReturns),
                            'synced_sale_exchanges' => count($saleExchanges),
                            'synced_customers' => count($customers),
                            'remaining_sales' => $remainingSales
                        ]);
                    } else {
                        return response()->json([
                            'status' => 'error',
                            'message' => $resData['message'] ?? 'Sync failed on cloud server.'
                        ], 500);
                    }
                } else {
                    $resBody = $response->json();
                    $errorMsg = $resBody['message'] ?? $response->body();

                    // Check for duplicate invoice collision on cloud
                    if (is_string($errorMsg) && preg_match("/Duplicate entry '([^']+)' for key '.*sales_invoice_no_unique'/i", $errorMsg, $matches)) {
                        $duplicateInv = $matches[1];
                        Log::warning("Sync collision detected on cloud for invoice: {$duplicateInv}. Auto-resolving with -LOC suffix...");

                        // Find the local sale with this invoice number and rename it
                        $localSale = Sale::where('invoice_no', $duplicateInv)->first();
                        if ($localSale) {
                            $newInv = $duplicateInv . '-LOC';
                            $localSale->invoice_no = $newInv;
                            $localSale->saveQuietly();

                            // Update payload and retry immediately
                            foreach ($sales as &$sItem) {
                                if (($sItem['invoice_no'] ?? '') === $duplicateInv) {
                                    $sItem['invoice_no'] = $newInv;
                                }
                            }
                            unset($sItem);
                            continue; // Retry loop with resolved invoice number
                        }
                    }

                    return response()->json([
                        'status' => 'error',
                        'message' => 'Cloud server error: ' . ($errorMsg ?: 'Status ' . $response->status())
                    ], $response->status());
                }
            } catch (\Exception $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Connection to cloud failed: ' . $e->getMessage()
                ], 500);
            }
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Failed to synchronize after multiple retry attempts.'
        ], 500);
    }

    /**
     * Unified Two-Way Sync:
     * 1. Pushes local offline sales, returns & exchanges to cloud
     * 2. Pulls new cloud sales, returns, exchanges & products down to local (with stock & ledger impact)
     */
    public function syncTwoWay(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $pushResult = $this->syncToCloud($request);
        $pushData = $pushResult->getData(true);

        $pullSalesResult = $this->pullSalesFromCloud($request);
        $pullSalesData = $pullSalesResult->getData(true);

        $pullReturnsResult = $this->pullSaleReturnsFromCloud($request);
        $pullReturnsData = $pullReturnsResult->getData(true);

        $pullExchangesResult = $this->pullSaleExchangesFromCloud($request);
        $pullExchangesData = $pullExchangesResult->getData(true);

        $pullProdResult = $this->pullProductsFromCloud($request);
        $pullProdData = $pullProdResult->getData(true);

        $pullInwardResult = $this->pullInwardGatepassesFromCloud($request);
        $pullInwardData = $pullInwardResult->getData(true);

        $syncedSales = $pushData['synced_sales'] ?? 0;
        $syncedReturns = $pushData['synced_sale_returns'] ?? 0;
        $syncedExchanges = $pushData['synced_sale_exchanges'] ?? 0;
        $pulledSales = $pullSalesData['pulled_count'] ?? 0;
        $pulledReturns = $pullReturnsData['pulled_count'] ?? 0;
        $pulledExchanges = $pullExchangesData['pulled_count'] ?? 0;
        $updatedProds = $pullProdData['updated_count'] ?? 0;
        $pulledInwards = $pullInwardData['pulled_count'] ?? 0;

        $msgParts = [];
        if ($syncedSales > 0) $msgParts[] = "{$syncedSales} sales pushed";
        if ($syncedReturns > 0) $msgParts[] = "{$syncedReturns} returns pushed";
        if ($syncedExchanges > 0) $msgParts[] = "{$syncedExchanges} exchanges pushed";
        if ($pulledSales > 0) $msgParts[] = "{$pulledSales} sales pulled";
        if ($pulledReturns > 0) $msgParts[] = "{$pulledReturns} returns pulled";
        if ($pulledExchanges > 0) $msgParts[] = "{$pulledExchanges} exchanges pulled";
        if ($updatedProds > 0) $msgParts[] = "{$updatedProds} products updated";
        if ($pulledInwards > 0) $msgParts[] = "{$pulledInwards} inward gatepasses pulled";

        $finalMsg = !empty($msgParts)
            ? "Two-Way Sync: " . implode(', ', $msgParts) . "."
            : "Two-Way Sync Complete! Local and Cloud are fully in sync.";

        return response()->json([
            'status' => 'success',
            'message' => $finalMsg,
            'pushed_sales' => $syncedSales,
            'pushed_sale_returns' => $syncedReturns,
            'pushed_sale_exchanges' => $syncedExchanges,
            'pulled_sales' => $pulledSales,
            'pulled_sale_returns' => $pulledReturns,
            'pulled_sale_exchanges' => $pulledExchanges,
            'updated_products' => $updatedProds,
            'push' => $pushData,
            'pull_sales' => $pullSalesData,
            'pull_sale_returns' => $pullReturnsData,
            'pull_sale_exchanges' => $pullExchangesData,
            'pull_products' => $pullProdData
        ]);
    }

    /**
     * Pulls sales created on cloud down to local database and updates local stock and ledgers.
     */
    public function pullSalesFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        // Get recent local UUIDs (last 500) to exclude from download
        $localUuids = Sale::whereNotNull('uuid')
            ->orderBy('id', 'desc')
            ->limit(500)
            ->pluck('uuid')
            ->toArray();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-sales', [
                    'exclude_uuids' => $localUuids,
                    'limit' => 50
                ]);

            if (!$response->successful()) {
                // If endpoint doesn't exist yet on cloud (e.g. 404), return soft warning
                if ($response->status() === 404) {
                    return response()->json([
                        'status' => 'warning',
                        'message' => 'Cloud server does not have /api/pull-sales deployed yet.',
                        'pulled_count' => 0
                    ]);
                }
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to pull sales from cloud: ' . $response->body()
                ], $response->status());
            }

            $data = $response->json();
            $cloudSales = $data['sales'] ?? [];

            if (empty($cloudSales)) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Local database is already up to date with cloud sales.',
                    'pulled_count' => 0
                ]);
            }

            $pulled = 0;
            $saleController = app(\App\Http\Controllers\SaleController::class);
            $balanceService = app(\App\Services\BalanceService::class);
            $transactionService = app(\App\Services\TransactionService::class);

            DB::beginTransaction();
            foreach ($cloudSales as $sData) {
                $uuid = $sData['uuid'] ?? null;
                if (!$uuid) continue;

                // Check if already exists locally
                $existingSale = Sale::where('uuid', $uuid)->first();
                if ($existingSale) {
                    continue;
                }

                $items = $sData['items'] ?? [];
                unset($sData['id'], $sData['items']);

                // Customer resolution
                $custUuid = $sData['customer_uuid'] ?? null;
                $custData = $sData['customer_data'] ?? null;
                if ($custUuid) {
                    $localCust = Customer::where('uuid', $custUuid)->first();
                    if (!$localCust && $custData) {
                        $localCust = Customer::create(array_merge($custData, [
                            'uuid' => $custUuid,
                            'is_synced' => 1
                        ]));
                    }
                    if ($localCust) {
                        $sData['customer_id'] = $localCust->id;
                    }
                }
                unset($sData['customer_uuid'], $sData['customer_data']);

                // Invoice collision check on local
                if (!empty($sData['invoice_no'])) {
                    $invConflict = Sale::where('invoice_no', $sData['invoice_no'])->first();
                    if ($invConflict) {
                        $sData['invoice_no'] = $sData['invoice_no'] . '-CLD';
                    }
                }

                $sData['is_synced'] = 1;
                $sale = new Sale($sData);
                $sale->uuid = $uuid;
                $sale->save();

                // Process items
                foreach ($items as $iData) {
                    unset($iData['id'], $iData['sale_id']);
                    $pCode = $iData['product_code'] ?? null;
                    if ($pCode) {
                        $localProd = Product::where('item_code', $pCode)->first();
                        if ($localProd) {
                            $iData['product_id'] = $localProd->id;
                        }
                    }
                    unset($iData['product_code'], $iData['product_name']);

                    $saleItem = new SaleItem($iData);
                    $saleItem->sale_id = $sale->id;
                    $saleItem->save();
                }

                // Impact local stock & accounts if posted
                if ($sale->sale_status === 'posted') {
                    try {
                        $saleController->handleStockImpact($sale, 'out');
                    } catch (\Throwable $e) {}

                    try {
                        $saleController->updateLedger($sale);
                    } catch (\Throwable $e) {}

                    try {
                        $cust = $sale->customer_relation ?? Customer::find($sale->customer_id);
                        if ($cust) {
                            $d = $sale->created_at ? $sale->created_at->format('Y-m-d') : date('Y-m-d');
                            $balanceService->createSaleVoucher($cust, $sale->total_net, $sale->invoice_no, $d);
                        }
                    } catch (\Throwable $e) {}

                    try {
                        $transactionService->createReceiptFromSale($sale);
                    } catch (\Throwable $e) {}
                }

                // Advance invoice series if needed
                \App\Models\InvoiceSeries::incrementCounterForInvoice($sale->invoice_no);
                $pulled++;
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => "Successfully pulled {$pulled} new sales from cloud!",
                'pulled_count' => $pulled
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull sales from cloud: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Pulls latest approved purchases from cloud server to update local purchase items & stock.
     */
    public function pullPurchasesFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        $localInvoices = \App\Models\Purchase::orderBy('id', 'desc')->limit(500)->pluck('invoice_no')->toArray();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-purchases', [
                    'exclude_invoices' => $localInvoices,
                    'limit' => 50
                ]);

            if (!$response->successful()) {
                return response()->json([
                    'status' => 'warning',
                    'message' => 'Cloud purchases pull skipped: endpoint not available or status ' . $response->status(),
                    'pulled_count' => 0
                ]);
            }

            $data = $response->json();
            $cloudPurchases = $data['purchases'] ?? [];

            if (empty($cloudPurchases)) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Local database is already up to date with cloud purchases.',
                    'pulled_count' => 0
                ]);
            }

            $pulled = 0;
            DB::beginTransaction();
            foreach ($cloudPurchases as $pData) {
                $invNo = $pData['invoice_no'] ?? null;
                if (!$invNo) continue;

                if (\App\Models\Purchase::where('invoice_no', $invNo)->exists()) {
                    continue;
                }

                $items = $pData['items'] ?? [];
                $vendorName = $pData['vendor_name'] ?? null;
                unset($pData['id'], $pData['items'], $pData['vendor_name'], $pData['vendor']);

                // Vendor resolution
                if (!empty($vendorName)) {
                    $vendor = \App\Models\Vendor::where('name', $vendorName)->first();
                    if (!$vendor) {
                        $vendor = \App\Models\Vendor::create(['name' => $vendorName]);
                    }
                    $pData['vendor_id'] = $vendor->id;
                }

                $purchase = \App\Models\Purchase::create($pData);

                foreach ($items as $iData) {
                    unset($iData['id'], $iData['purchase_id']);
                    $pCode = $iData['product_code'] ?? null;
                    if ($pCode) {
                        $localProd = Product::where('item_code', $pCode)->first();
                        if ($localProd) {
                            $iData['product_id'] = $localProd->id;
                        }
                    }
                    unset($iData['product_code'], $iData['product_name']);
                    $iData['purchase_id'] = $purchase->id;
                    \App\Models\PurchaseItem::create($iData);
                }
                $pulled++;
            }
            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => "Successfully pulled {$pulled} purchases from cloud!",
                'pulled_count' => $pulled
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull purchases: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Upsert categories & subcategories from payload and return counts + ID maps.
     */
    private function syncCategoriesAndSubcategoriesData(array $cloudCategories, array $cloudSubcategories): array
    {
        $catCreated = 0;
        $catUpdated = 0;
        $subCreated = 0;
        $subUpdated = 0;
        $categoryMap = [];
        $subcategoryMap = [];

        foreach ($cloudCategories as $cItem) {
            $catName = trim((string) ($cItem['name'] ?? ''));
            if ($catName === '') {
                continue;
            }

            $localCat = \App\Models\Category::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($catName)])->first();
            $catFields = [
                'name' => $catName,
                'show_on_website' => (int) ($cItem['show_on_website'] ?? 0),
                'web_image' => $cItem['web_image'] ?? null,
            ];

            if ($localCat) {
                $localCat->fill($catFields);
                if ($localCat->isDirty()) {
                    $localCat->save();
                    $catUpdated++;
                }
            } else {
                $localCat = \App\Models\Category::create($catFields);
                $catCreated++;
            }

            if (!empty($cItem['id'])) {
                $categoryMap[(string) $cItem['id']] = $localCat->id;
            }
        }

        foreach ($cloudSubcategories as $sItem) {
            $subName = trim((string) ($sItem['name'] ?? ''));
            if ($subName === '') {
                continue;
            }

            $localCatId = null;
            $cloudCatId = !empty($sItem['category_id']) ? (string) $sItem['category_id'] : null;
            if ($cloudCatId && isset($categoryMap[$cloudCatId])) {
                $localCatId = $categoryMap[$cloudCatId];
            } elseif (!empty($sItem['category_name'])) {
                $parentName = trim((string) $sItem['category_name']);
                $parentCat = \App\Models\Category::firstOrCreate(
                    ['name' => $parentName],
                    ['show_on_website' => 0]
                );
                $localCatId = $parentCat->id;
            }

            if (!$localCatId) {
                continue;
            }

            $localSub = \App\Models\Subcategory::where('category_id', $localCatId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($subName)])
                ->first();

            if ($localSub) {
                if ($localSub->name !== $subName) {
                    $localSub->name = $subName;
                    $localSub->save();
                    $subUpdated++;
                }
            } else {
                $localSub = \App\Models\Subcategory::create([
                    'name' => $subName,
                    'category_id' => $localCatId,
                ]);
                $subCreated++;
            }

            if (!empty($sItem['id'])) {
                $subcategoryMap[(string) $sItem['id']] = $localSub->id;
            }
        }

        return [
            'categories_created' => $catCreated,
            'categories_updated' => $catUpdated,
            'subcategories_created' => $subCreated,
            'subcategories_updated' => $subUpdated,
            'category_map' => $categoryMap,
            'subcategory_map' => $subcategoryMap,
        ];
    }

    /**
     * Upsert simple name-based master records (e.g. Brand, Unit) and return ID map.
     */
    private function syncNamedMasterList(string $modelClass, array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $local = $modelClass::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->first();
            if (!$local) {
                $local = $modelClass::create(['name' => $name]);
            }
            if (!empty($item['id'])) {
                $map[(string) $item['id']] = $local->id;
            }
        }
        return $map;
    }

    /**
     * Pulls latest categories and subcategories from cloud server into local DB.
     */
    public function pullCategoriesFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        try {
            $response = Http::timeout(30)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-categories');

            if (!$response->successful()) {
                if ($response->status() === 404) {
                    return response()->json([
                        'status' => 'warning',
                        'message' => 'Cloud server does not have /api/pull-categories deployed yet.',
                        'categories_created' => 0,
                        'subcategories_created' => 0,
                        'category_map' => [],
                        'subcategory_map' => [],
                    ]);
                }
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to pull categories from cloud. Status: ' . $response->status()
                ], $response->status());
            }

            $data = $response->json();

            DB::beginTransaction();
            $result = $this->syncCategoriesAndSubcategoriesData(
                $data['categories'] ?? [],
                $data['subcategories'] ?? []
            );
            DB::commit();

            return response()->json(array_merge([
                'status' => 'success',
                'message' => "Categories synced! Categories: +{$result['categories_created']}/~{$result['categories_updated']}, Subcategories: +{$result['subcategories_created']}/~{$result['subcategories_updated']}.",
            ], $result));
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull categories: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Pulls master data (Categories, Subcategories, Brands, Units, Vendors, Account Heads, Accounts, Branches, Warehouses)
     * from cloud server down to local DB.
     */
    public function pullMastersFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-masters');

            if (!$response->successful()) {
                if ($response->status() === 404) {
                    // Fallback gracefully to categories endpoint if /api/pull-masters is not deployed yet
                    return $this->pullCategoriesFromCloud($request);
                }
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to pull masters from cloud. Status: ' . $response->status()
                ], $response->status());
            }

            $data = $response->json();

            DB::beginTransaction();

            // 1. Categories & Subcategories
            $catRes = $this->syncCategoriesAndSubcategoriesData(
                $data['categories'] ?? [],
                $data['subcategories'] ?? []
            );

            // 2. Brands & Units
            $brandMap = $this->syncNamedMasterList(\App\Models\Brand::class, $data['brands'] ?? []);
            $unitMap = $this->syncNamedMasterList(\App\Models\Unit::class, $data['units'] ?? []);

            // 3. Vendors
            $vendorsSynced = 0;
            foreach (($data['vendors'] ?? []) as $vItem) {
                $vName = trim((string) ($vItem['name'] ?? ''));
                if ($vName === '') {
                    continue;
                }
                $localVendor = \App\Models\Vendor::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($vName)])->first();
                $vFields = [
                    'name' => $vName,
                    'email' => $vItem['email'] ?? null,
                    'phone' => $vItem['phone'] ?? null,
                    'address' => $vItem['address'] ?? null,
                    'opening_balance' => $vItem['opening_balance'] ?? 0,
                ];
                if ($localVendor) {
                    $localVendor->fill($vFields);
                    if ($localVendor->isDirty()) {
                        $localVendor->save();
                        $vendorsSynced++;
                    }
                } else {
                    \App\Models\Vendor::create($vFields);
                    $vendorsSynced++;
                }
            }

            // 4. Account Heads (ordered by level so parents precede children)
            $headMap = [];
            $headsList = collect($data['account_heads'] ?? [])->sortBy([['level', 'asc'], ['id', 'asc']]);
            foreach ($headsList as $hItem) {
                $hName = trim((string) ($hItem['name'] ?? ''));
                if ($hName === '') {
                    continue;
                }
                $hCode = isset($hItem['code']) && trim((string) $hItem['code']) !== '' ? trim((string) $hItem['code']) : null;
                $localHead = null;
                if ($hCode) {
                    $localHead = \App\Models\AccountHead::where('code', $hCode)->first();
                }
                if (!$localHead) {
                    $localHead = \App\Models\AccountHead::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($hName)])->first();
                }

                $localParentId = null;
                if (!empty($hItem['parent_id']) && isset($headMap[(string) $hItem['parent_id']])) {
                    $localParentId = $headMap[(string) $hItem['parent_id']];
                }

                $hFields = [
                    'code' => $hCode,
                    'parent_id' => $localParentId,
                    'name' => $hName,
                    'type' => $hItem['type'] ?? null,
                    'level' => (int) ($hItem['level'] ?? 1),
                    'opening_balance' => $hItem['opening_balance'] ?? 0,
                ];
                if ($localHead) {
                    $localHead->fill($hFields);
                    $localHead->save();
                } else {
                    $localHead = \App\Models\AccountHead::create($hFields);
                }

                if (!empty($hItem['id'])) {
                    $headMap[(string) $hItem['id']] = $localHead->id;
                }
            }

            // 5. Accounts (Cash, Banks, EasyPaisa, AP, AR, Expense accounts, etc.)
            $accountsCreated = 0;
            $accountsUpdated = 0;
            foreach (($data['accounts'] ?? []) as $aItem) {
                $aTitle = trim((string) ($aItem['title'] ?? ''));
                if ($aTitle === '') {
                    continue;
                }
                $aCode = isset($aItem['account_code']) && trim((string) $aItem['account_code']) !== '' ? trim((string) $aItem['account_code']) : null;

                $localAcc = null;
                if ($aCode) {
                    $localAcc = \App\Models\Account::where('account_code', $aCode)->first();
                }
                if (!$localAcc) {
                    $localAcc = \App\Models\Account::whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($aTitle)])->first();
                }

                $localHeadId = null;
                if (!empty($aItem['head_id']) && isset($headMap[(string) $aItem['head_id']])) {
                    $localHeadId = $headMap[(string) $aItem['head_id']];
                } elseif (!empty($aItem['head_name'])) {
                    $localHeadId = \App\Models\AccountHead::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $aItem['head_name']))])->value('id');
                }

                $aFields = [
                    'head_id' => $localHeadId,
                    'title' => $aTitle,
                    'account_code' => $aCode,
                    'opening_balance' => $aItem['opening_balance'] ?? 0,
                    'current_balance' => $aItem['current_balance'] ?? 0,
                    'type' => $aItem['type'] ?? 'Debit',
                    'status' => (int) ($aItem['status'] ?? 1),
                    'is_active' => (int) ($aItem['is_active'] ?? 1),
                ];

                if ($localAcc) {
                    $localAcc->fill($aFields);
                    if ($localAcc->isDirty()) {
                        $localAcc->save();
                        $accountsUpdated++;
                    }
                } else {
                    \App\Models\Account::create($aFields);
                    $accountsCreated++;
                }
            }

            // 6. Branches (branches.user_id has UNIQUE constraint; resolve/allocate unused user safely)
            $branchMap = [];
            $branchesCreated = 0;
            $branchesUpdated = 0;
            foreach (($data['branches'] ?? []) as $bItem) {
                $bName = trim((string) ($bItem['name'] ?? ''));
                if ($bName === '') {
                    continue;
                }

                $localBranch = \App\Models\Branch::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($bName)])->first();

                // Resolve non-colliding local user_id for branches.user_id UNIQUE key
                $targetUserId = $localBranch ? $localBranch->user_id : null;
                if (!$targetUserId && !empty($bItem['user_email'])) {
                    $matchedUser = \App\Models\User::where('email', trim((string) $bItem['user_email']))->first();
                    if ($matchedUser && !\App\Models\Branch::where('user_id', $matchedUser->id)->exists()) {
                        $targetUserId = $matchedUser->id;
                    }
                }
                if (!$targetUserId) {
                    // Pick an existing user without a branch, or create a dedicated branch manager placeholder user
                    $freeUser = \App\Models\User::whereNotIn('id', \App\Models\Branch::pluck('user_id')->toArray())->first();
                    if ($freeUser) {
                        $targetUserId = $freeUser->id;
                    } else {
                        $slug = \Illuminate\Support\Str::slug($bName, '_') ?: 'branch';
                        $placeholderEmail = !empty($bItem['user_email']) && !\App\Models\User::where('email', $bItem['user_email'])->exists()
                            ? trim((string) $bItem['user_email'])
                            : ($slug . '_' . substr(md5($bName . microtime(true)), 0, 6) . '@local.branch');
                        $newUser = \App\Models\User::create([
                            'name' => $bItem['user_name'] ?? ($bName . ' Manager'),
                            'email' => $placeholderEmail,
                            'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)),
                        ]);
                        $targetUserId = $newUser->id;
                    }
                }

                $bFields = [
                    'name' => $bName,
                    'address' => $bItem['address'] ?? '',
                    'number' => $bItem['number'] ?? '',
                    'user_id' => $targetUserId,
                ];

                if ($localBranch) {
                    $localBranch->fill($bFields);
                    if ($localBranch->isDirty()) {
                        $localBranch->save();
                        $branchesUpdated++;
                    }
                } else {
                    $localBranch = \App\Models\Branch::create($bFields);
                    $branchesCreated++;
                }

                if (!empty($bItem['id'])) {
                    $branchMap[(string) $bItem['id']] = $localBranch->id;
                }
            }

            // 7. Warehouses
            $warehousesSynced = 0;
            $fallbackCreatorId = \App\Models\User::value('id');
            foreach (($data['warehouses'] ?? []) as $wItem) {
                $wName = trim((string) ($wItem['warehouse_name'] ?? ''));
                if ($wName === '') {
                    continue;
                }
                $localWh = \App\Models\Warehouse::whereRaw('LOWER(TRIM(warehouse_name)) = ?', [mb_strtolower($wName)])->first();

                $localBranchId = null;
                if (!empty($wItem['branch_id']) && isset($branchMap[(string) $wItem['branch_id']])) {
                    $localBranchId = $branchMap[(string) $wItem['branch_id']];
                } elseif (!empty($wItem['branch_name'])) {
                    $localBranchId = \App\Models\Branch::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $wItem['branch_name']))])->value('id');
                }

                $wFields = [
                    'branch_id' => $localBranchId ?: ($localWh ? $localWh->branch_id : null),
                    'warehouse_name' => $wName,
                    'location' => $wItem['location'] ?? null,
                    'remarks' => $wItem['remarks'] ?? null,
                    'creater_id' => $localWh ? $localWh->creater_id : $fallbackCreatorId,
                ];
                if ($localWh) {
                    $localWh->fill($wFields);
                    if ($localWh->isDirty()) {
                        $localWh->save();
                        $warehousesSynced++;
                    }
                } else {
                    \App\Models\Warehouse::create($wFields);
                    $warehousesSynced++;
                }
            }

            DB::commit();

            return response()->json(array_merge([
                'status' => 'success',
                'message' => "Masters synced! Categories: +{$catRes['categories_created']}, Subcategories: +{$catRes['subcategories_created']}, Accounts: +{$accountsCreated}/~{$accountsUpdated}, Branches: +{$branchesCreated}/~{$branchesUpdated}.",
                'accounts_created' => $accountsCreated,
                'accounts_updated' => $accountsUpdated,
                'branches_created' => $branchesCreated,
                'branches_updated' => $branchesUpdated,
                'vendors_synced' => $vendorsSynced,
                'warehouses_synced' => $warehousesSynced,
                'brand_map' => $brandMap,
                'unit_map' => $unitMap,
            ], $catRes));
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull masters: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Pulls latest products, prices and stock from cloud to keep local POS updated.
     */
    public function pullProductsFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();

        // 0. Pull latest master data (Categories, Subcategories, Brands, Units, Vendors, Accounts, Branches, Warehouses)
        $catMap = [];
        $subCatMap = [];
        $brandMap = [];
        $unitMap = [];
        $catAdded = 0;
        $subAdded = 0;
        $accAdded = 0;
        $branchAdded = 0;
        try {
            $pullMasterRes = $this->pullMastersFromCloud($request);
            $pullMasterData = $pullMasterRes->getData(true);
            $catMap = $pullMasterData['category_map'] ?? [];
            $subCatMap = $pullMasterData['subcategory_map'] ?? [];
            $brandMap = $pullMasterData['brand_map'] ?? [];
            $unitMap = $pullMasterData['unit_map'] ?? [];
            $catAdded = (int) ($pullMasterData['categories_created'] ?? 0);
            $subAdded = (int) ($pullMasterData['subcategories_created'] ?? 0);
            $accAdded = (int) ($pullMasterData['accounts_created'] ?? 0) + (int) ($pullMasterData['accounts_updated'] ?? 0);
            $branchAdded = (int) ($pullMasterData['branches_created'] ?? 0) + (int) ($pullMasterData['branches_updated'] ?? 0);
        } catch (\Throwable $t) {
            \Illuminate\Support\Facades\Log::warning('pullProducts: masters pull skipped: ' . $t->getMessage());
        }

        try {
            $productsData = [];
            $page = 1;
            $lastPage = 1;
            do {
                $resp = Http::timeout(45)
                    ->withoutVerifying()
                    ->get($cloudSyncUrl . '/api/products', ['per_page' => 1000, 'page' => $page]);

                if (!$resp->successful()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Failed to reach cloud products API. Status: ' . $resp->status()
                    ], 500);
                }

                $body = $resp->json();
                $pageItems = $body['data']['data'] ?? $body['data'] ?? [];
                if (is_array($pageItems)) {
                    $productsData = array_merge($productsData, $pageItems);
                }
                $lastPage = (int) ($body['data']['last_page'] ?? 1);
                $page++;
            } while ($page <= $lastPage);

            if (empty($productsData)) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'No products returned from cloud server.',
                    'updated_count' => 0
                ]);
            }

            $updated = 0;
            $created = 0;

            DB::beginTransaction();
            foreach ($productsData as $pItem) {
                if (empty($pItem['item_code']) && empty($pItem['item_name'])) {
                    continue;
                }

                $localProduct = null;
                if (!empty($pItem['item_code'])) {
                    $localProduct = Product::where('item_code', $pItem['item_code'])->first();
                }

                if (!$localProduct && !empty($pItem['item_name'])) {
                    $localProduct = Product::where('item_name', $pItem['item_name'])->first();
                }

                $localCatId = null;
                if (!empty($pItem['category_id']) && isset($catMap[(string) $pItem['category_id']])) {
                    $localCatId = $catMap[(string) $pItem['category_id']];
                } elseif (!empty($pItem['category_relation']['name'])) {
                    $cName = trim((string) $pItem['category_relation']['name']);
                    $localCat = \App\Models\Category::firstOrCreate(['name' => $cName], ['show_on_website' => 0]);
                    $localCatId = $localCat->id;
                }

                $localSubCatId = null;
                if (!empty($pItem['sub_category_id']) && isset($subCatMap[(string) $pItem['sub_category_id']])) {
                    $localSubCatId = $subCatMap[(string) $pItem['sub_category_id']];
                } elseif (!empty($pItem['sub_category_relation']['name']) && $localCatId) {
                    $sName = trim((string) $pItem['sub_category_relation']['name']);
                    $localSub = \App\Models\Subcategory::firstOrCreate(['name' => $sName, 'category_id' => $localCatId]);
                    $localSubCatId = $localSub->id;
                }

                $localBrandId = null;
                if (!empty($pItem['brand_id']) && isset($brandMap[(string) $pItem['brand_id']])) {
                    $localBrandId = $brandMap[(string) $pItem['brand_id']];
                } elseif (!empty($pItem['brand']['name'])) {
                    $bName = trim((string) $pItem['brand']['name']);
                    $localBrandId = \App\Models\Brand::firstOrCreate(['name' => $bName])->id;
                }

                $localUnitId = null;
                if (!empty($pItem['unit_id']) && isset($unitMap[(string) $pItem['unit_id']])) {
                    $localUnitId = $unitMap[(string) $pItem['unit_id']];
                } elseif (!empty($pItem['unit']['name'])) {
                    $uName = trim((string) $pItem['unit']['name']);
                    $localUnitId = \App\Models\Unit::firstOrCreate(['name' => $uName])->id;
                }

                $fields = [
                    'item_name' => $pItem['item_name'] ?? ($localProduct ? $localProduct->item_name : 'Unknown Product'),
                    'category_id' => $localCatId ? (string) $localCatId : ($localProduct ? $localProduct->category_id : null),
                    'sub_category_id' => $localSubCatId ? (string) $localSubCatId : ($localProduct ? $localProduct->sub_category_id : null),
                    'brand_id' => $localBrandId ?: ($localProduct ? $localProduct->brand_id : null),
                    'unit_id' => $localUnitId ? (string) $localUnitId : ($localProduct ? $localProduct->unit_id : null),
                    'sale_price_per_piece' => $pItem['sale_price_per_piece'] ?? ($pItem['price'] ?? 0),
                    'sale_price_per_box' => $pItem['sale_price_per_box'] ?? 0,
                    'wholesale_price' => $pItem['wholesale_price'] ?? 0,
                    'color' => is_array($pItem['color'] ?? null) ? json_encode($pItem['color']) : ($pItem['color'] ?? null),
                    'is_active' => $pItem['is_active'] ?? 1,
                    'is_web_visible' => $pItem['is_web_visible'] ?? 0,
                    'size_mode' => $pItem['size_mode'] ?? 'by_size',
                    'total_stock_qty' => $pItem['total_stock_qty'] ?? ($pItem['total_stock'] ?? 0),
                    'total_m2' => $pItem['total_m2'] ?? 0,
                    'pieces_per_box' => $pItem['pieces_per_box'] ?? 0,
                    'pieces_per_m2' => $pItem['pieces_per_m2'] ?? 0,
                    'price_per_m2' => $pItem['price_per_m2'] ?? 0,
                    'purchase_price_per_piece' => $pItem['purchase_price_per_piece'] ?? 0,
                    'purchase_price_per_m2' => $pItem['purchase_price_per_m2'] ?? 0,
                ];

                if ($localProduct) {
                    $localProduct->fill($fields);
                    // Only save and increment if actual product data (price, stock, etc.) has changed
                    if ($localProduct->isDirty()) {
                        $localProduct->save();
                        $updated++;
                    }
                } else {
                    $fields['item_code'] = $pItem['item_code'] ?? ('ITEM-' . str_pad(rand(100, 9999), 4, '0', STR_PAD_LEFT));
                    $localProduct = Product::create($fields);
                    $created++;
                }

                // ALSO SYNC WAREHOUSE STOCK & OPENING MOVEMENTS SO LOCAL POS & REPORTS MATCH CLOUD
                $defaultWarehouse = \App\Models\Warehouse::first();
                $ppb = $localProduct->pieces_per_box > 0 ? $localProduct->pieces_per_box : 1;

                if ($localProduct) {
                    if (!empty($pItem['warehouse_stocks']) && is_array($pItem['warehouse_stocks'])) {
                        $syncedWhIds = [];
                        foreach ($pItem['warehouse_stocks'] as $wsItem) {
                            $targetWh = null;
                            if (!empty($wsItem['warehouse']['warehouse_name'])) {
                                $targetWh = \App\Models\Warehouse::where('warehouse_name', $wsItem['warehouse']['warehouse_name'])->first();
                            }
                            if (!$targetWh && !empty($wsItem['warehouse_id'])) {
                                $targetWh = \App\Models\Warehouse::find($wsItem['warehouse_id']);
                            }
                            if (!$targetWh) {
                                $targetWh = $defaultWarehouse;
                            }
                            if (!$targetWh) {
                                continue;
                            }

                            $syncedWhIds[] = $targetWh->id;
                            $pieces = floatval($wsItem['total_pieces'] ?? 0);
                            $whStock = \App\Models\WarehouseStock::firstOrNew([
                                'warehouse_id' => $targetWh->id,
                                'product_id' => $localProduct->id,
                            ]);
                            $whStock->total_pieces = $pieces;
                            $whStock->quantity = round($pieces / $ppb, 2);
                            $whStock->remarks = 'Synced from Cloud';
                            $whStock->save();
                        }
                        if (!empty($syncedWhIds)) {
                            \App\Models\WarehouseStock::where('product_id', $localProduct->id)
                                ->whereNotIn('warehouse_id', $syncedWhIds)
                                ->delete();
                        }
                    } elseif ($defaultWarehouse) {
                        $stockQty = floatval($pItem['total_stock'] ?? ($pItem['total_stock_qty'] ?? 0));
                        if ($stockQty <= 0 && !empty($pItem['color'])) {
                            $vList = is_string($pItem['color']) ? json_decode($pItem['color'], true) : $pItem['color'];
                            if (is_array($vList)) {
                                foreach ($vList as $v) {
                                    $sVal = floatval($v['stock'] ?? 0);
                                    if ($sVal > 0) $stockQty += $sVal;
                                }
                            }
                        }

                        $whStock = \App\Models\WarehouseStock::firstOrNew([
                            'warehouse_id' => $defaultWarehouse->id,
                            'product_id' => $localProduct->id,
                        ]);
                        $whStock->total_pieces = $stockQty;
                        $whStock->quantity = round($stockQty / $ppb, 2);
                        $whStock->remarks = 'Synced from Cloud';
                        $whStock->save();
                    }

                    // Sync OPENING_STOCK movements for variant-wise warehouse reports
                    if (isset($pItem['opening_movements']) && is_array($pItem['opening_movements'])) {
                        \App\Models\StockMovement::where('product_id', $localProduct->id)
                            ->where('ref_type', 'OPENING_STOCK')
                            ->delete();

                        foreach ($pItem['opening_movements'] as $om) {
                            $omWhId = !empty($om['warehouse_id']) ? (int) $om['warehouse_id'] : ($defaultWarehouse->id ?? 1);
                            \App\Models\StockMovement::create([
                                'product_id' => $localProduct->id,
                                'type' => 'in',
                                'qty' => floatval($om['qty'] ?? 0),
                                'ref_type' => 'OPENING_STOCK',
                                'ref_id' => $omWhId,
                                'note' => $om['note'] ?? null,
                            ]);
                        }
                    } elseif ($defaultWarehouse) {
                        $hasOpening = \App\Models\StockMovement::where('product_id', $localProduct->id)
                            ->where('ref_type', 'OPENING_STOCK')
                            ->exists();
                        if (!$hasOpening && !empty($pItem['color'])) {
                            $vList = is_string($pItem['color']) ? json_decode($pItem['color'], true) : $pItem['color'];
                            if (is_array($vList)) {
                                foreach ($vList as $v) {
                                    $initVal = floatval($v['orig_initial_stock'] ?? ($v['initial_stock'] ?? 0));
                                    if ($initVal > 0) {
                                        $sizePart = trim((string) ($v['size'] ?? ''));
                                        $colorPart = trim((string) ($v['color'] ?? ''));
                                        $note = $sizePart !== '' && $colorPart !== ''
                                            ? "{$sizePart} ({$colorPart})"
                                            : ($sizePart !== '' ? $sizePart : $colorPart);
                                        \App\Models\StockMovement::create([
                                            'product_id' => $localProduct->id,
                                            'type' => 'in',
                                            'qty' => $initVal,
                                            'ref_type' => 'OPENING_STOCK',
                                            'ref_id' => $defaultWarehouse->id,
                                            'note' => $note !== '' ? $note : null,
                                        ]);
                                    }
                                }
                            }
                        }
                    }
                }
            }
            DB::commit();

            // Pull sales, purchases, and inward gatepasses AFTER products are synced
            // so newly created cloud products (e.g. from Quick Purchase) exist locally first.
            $pulledSalesCount = 0;
            try {
                $pullSalesRes = $this->pullSalesFromCloud($request);
                $pullSalesData = $pullSalesRes->getData(true);
                $pulledSalesCount = $pullSalesData['pulled_count'] ?? 0;
            } catch (\Throwable $t) {
                \Illuminate\Support\Facades\Log::warning('pullProducts: sales pull skipped: ' . $t->getMessage());
            }

            $pulledPurchasesCount = 0;
            try {
                $pullPurRes = $this->pullPurchasesFromCloud($request);
                $pullPurData = $pullPurRes->getData(true);
                $pulledPurchasesCount = $pullPurData['pulled_count'] ?? 0;
            } catch (\Throwable $t) {
                \Illuminate\Support\Facades\Log::warning('pullProducts: purchases pull skipped: ' . $t->getMessage());
            }

            $pulledInwardCount = 0;
            try {
                $pullInwRes = $this->pullInwardGatepassesFromCloud($request);
                $pullInwData = $pullInwRes->getData(true);
                $pulledInwardCount = $pullInwData['pulled_count'] ?? 0;
            } catch (\Throwable $t) {
                \Illuminate\Support\Facades\Log::warning('pullProducts: inward gatepasses pull skipped: ' . $t->getMessage());
            }

            $pulledTransfersCount = 0;
            try {
                $pullTrRes = $this->pullStockTransfersFromCloud($request);
                $pullTrData = $pullTrRes->getData(true);
                $pulledTransfersCount = $pullTrData['pulled_count'] ?? 0;
            } catch (\Throwable $t) {
                \Illuminate\Support\Facades\Log::warning('pullProducts: stock transfers pull skipped: ' . $t->getMessage());
            }

            $pulledAdjustmentsCount = 0;
            try {
                $pullAdjRes = $this->pullStockAdjustmentsFromCloud($request);
                $pullAdjData = $pullAdjRes->getData(true);
                $pulledAdjustmentsCount = $pullAdjData['pulled_count'] ?? 0;
            } catch (\Throwable $t) {
                \Illuminate\Support\Facades\Log::warning('pullProducts: stock adjustments pull skipped: ' . $t->getMessage());
            }

            $msgParts = [];
            if ($catAdded > 0) $msgParts[] = "{$catAdded} categories synced";
            if ($subAdded > 0) $msgParts[] = "{$subAdded} subcategories synced";
            if ($accAdded > 0) $msgParts[] = "{$accAdded} accounts synced";
            if ($branchAdded > 0) $msgParts[] = "{$branchAdded} branches synced";
            if ($pulledSalesCount > 0) $msgParts[] = "{$pulledSalesCount} cloud sales pulled & stock deducted";
            if ($updated > 0) $msgParts[] = "{$updated} products updated";
            if ($created > 0) $msgParts[] = "{$created} new products created";

            $inwardRes = $this->pullInwardGatepassesFromCloud($request);
            $inwardData = $inwardRes->getData(true);
            $pulledInwardCount = $inwardData['pulled_count'] ?? 0;
            if ($pulledInwardCount > 0) $msgParts[] = "{$pulledInwardCount} inward gatepasses pulled";

            $msg = !empty($msgParts)
                ? "Pull Complete: " . implode(', ', $msgParts) . "."
                : "All local products and sales are already identical to cloud.";

            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'pulled_sales' => $pulledSalesCount,
                'updated_count' => $updated,
                'created_count' => $created
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull products: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Runs on the cloud server instance to receive pushed data.
     */
    public function receiveSync(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $payload = $request->all();
        $customers = $payload['customers'] ?? [];
        $sales = $payload['sales'] ?? [];
        $saleReturns = $payload['sale_returns'] ?? [];
        $saleExchanges = $payload['sale_exchanges'] ?? [];

        DB::beginTransaction();
        try {
            // Process customers
            foreach ($customers as $cData) {
                $uuid = $cData['uuid'] ?? null;
                if (!$uuid) {
                    continue;
                }
                unset($cData['id']);

                $customer = Customer::where('uuid', $uuid)->first();
                if (!$customer) {
                    $customer = new Customer($cData);
                    $customer->uuid = $uuid;
                    $customer->is_synced = 1;
                    $customer->save();
                } else {
                    $customer->update($cData);
                }
            }

            // Process sales
            $saleController = app(\App\Http\Controllers\SaleController::class);
            $balanceService = app(\App\Services\BalanceService::class);
            $transactionService = app(\App\Services\TransactionService::class);

            foreach ($sales as $sData) {
                $uuid = $sData['uuid'] ?? null;
                if (!$uuid) {
                    continue;
                }

                $items = $sData['items'] ?? [];

                unset($sData['id']);
                unset($sData['items']);

                $customerUuid = $sData['customer_uuid'] ?? null;
                if ($customerUuid) {
                    $cloudCustomer = Customer::where('uuid', $customerUuid)->first();
                    if ($cloudCustomer) {
                        $sData['customer_id'] = $cloudCustomer->id;
                    }
                }
                unset($sData['customer_uuid']);

                $sale = Sale::where('uuid', $uuid)->first();
                if (!$sale) {
                    // Check if invoice_no already exists with different uuid to prevent unique constraint crash
                    if (!empty($sData['invoice_no'])) {
                        $existingInv = Sale::where('invoice_no', $sData['invoice_no'])->first();
                        if ($existingInv) {
                            $sData['invoice_no'] = $sData['invoice_no'] . '-LOC';
                        }
                    }

                    $sale = new Sale($sData);
                    $sale->uuid = $uuid;
                    $sale->is_synced = 1;
                    $sale->save();

                    // Advance cloud invoice series counter to prevent collisions with local invoices
                    \App\Models\InvoiceSeries::incrementCounterForInvoice($sale->invoice_no);

                    // Create sale items
                    foreach ($items as $iData) {
                        unset($iData['id']);
                        unset($iData['sale_id']);

                        $productCode = $iData['product_code'] ?? null;
                        if ($productCode) {
                            $cloudProduct = Product::where('item_code', $productCode)->first();
                            if ($cloudProduct) {
                                $iData['product_id'] = $cloudProduct->id;
                            }
                        }
                        unset($iData['product_code']);

                        $saleItem = new SaleItem($iData);
                        $saleItem->sale_id = $sale->id;
                        $saleItem->save();
                    }

                    // Process postings on the cloud
                    if ($sale->sale_status === 'posted') {
                        // 1. Deduct stock from warehouse
                        try {
                            $saleController->handleStockImpact($sale, 'out');
                        } catch (\Throwable $eStock) {
                            Log::warning('Stock impact sync warning: ' . $eStock->getMessage());
                        }

                        // 2. Legacy Ledger posting
                        try {
                            $saleController->updateLedger($sale);
                        } catch (\Throwable $eLedger) {
                            Log::warning('Ledger sync warning: ' . $eLedger->getMessage());
                        }

                        // 3. Professional Ledger posting (Debit AR, Credit Sales)
                        try {
                            $custForVoucher = $sale->customer_relation ?? Customer::find($sale->customer_id);
                            if ($custForVoucher) {
                                $date = $sale->created_at ? $sale->created_at->format('Y-m-d') : date('Y-m-d');
                                $balanceService->createSaleVoucher(
                                    $custForVoucher,
                                    $sale->total_net,
                                    $sale->invoice_no,
                                    $date
                                );
                            }
                        } catch (\Throwable $eVoucher) {
                            Log::warning('Voucher sync warning: ' . $eVoucher->getMessage());
                        }

                        // 4. Auto Receipt (cash payment posting)
                        try {
                            $transactionService->createReceiptFromSale($sale);
                        } catch (\Throwable $eReceipt) {
                            Log::warning('Receipt sync warning: ' . $eReceipt->getMessage());
                        }
                    }
                }
            }

            // Process pushed sale returns (Direct, Invoice, or Exchange returns)
            foreach ($saleReturns as $rData) {
                $this->importSyncedSaleReturn($rData, '-LOC');
            }

            // Process pushed sale exchanges (linked after sales & returns are saved)
            foreach ($saleExchanges as $eData) {
                $this->importSyncedSaleExchange($eData, '-LOC');
            }

            DB::commit();
            return response()->json(['status' => 'success', 'message' => 'Sync payload processed successfully.']);
        } catch (\Exception $ex) {
            DB::rollBack();
            Log::error('Sync error on cloud: ' . $ex->getMessage());
            return response()->json(['status' => 'error', 'message' => $ex->getMessage()], 500);
        }
    }

    /**
     * Runs on the cloud server to export sales created on cloud down to local.
     */
    public function exportSales(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $excludeUuids = $request->input('exclude_uuids', []);
        $limit = min(100, max(1, (int) $request->input('limit', 50)));

        $query = Sale::with(['customer_relation'])
            ->orderBy('id', 'desc');

        if (!empty($excludeUuids) && is_array($excludeUuids)) {
            $query->whereNotIn('uuid', $excludeUuids);
        }

        $salesModels = $query->limit($limit)->get();

        $sales = $salesModels->map(function ($s) {
            $sData = $s->toArray();
            $cust = $s->customer_relation ?? Customer::find($s->customer_id);
            $sData['customer_uuid'] = $cust ? $cust->uuid : null;
            if ($cust) {
                $sData['customer_data'] = [
                    'name' => $cust->customer_name ?? ($cust->name ?? 'Walking Customer'),
                    'phone' => $cust->mobile ?? ($cust->phone ?? null),
                    'address' => $cust->address ?? null,
                    'city' => $cust->city ?? null,
                ];
            }

            $sData['items'] = SaleItem::where('sale_id', $s->id)->get()->map(function ($item) {
                $iData = $item->toArray();
                $prod = Product::find($item->product_id);
                $iData['product_code'] = $prod ? $prod->item_code : null;
                $iData['product_name'] = $prod ? $prod->item_name : null;
                return $iData;
            })->toArray();

            return $sData;
        })->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($sales),
            'sales' => $sales
        ]);
    }

    /**
     * Runs on the cloud server to export purchases created on cloud down to local.
     */
    public function pullInwardGatepassesFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $localGatepasses = \App\Models\InwardGatepass::whereNotNull('gatepass_no')->pluck('gatepass_no')->toArray();

        try {
            $resp = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders(['X-Sync-Token' => $this->getSyncToken()])
                ->post($cloudSyncUrl . '/api/pull-inward-gatepasses', [
                    'exclude_gatepasses' => $localGatepasses,
                    'limit' => 50,
                ]);

            if (!$resp->successful()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to reach cloud inward gatepasses API. Status: ' . $resp->status()
                ], 500);
            }

            $body = $resp->json();
            $gatepasses = $body['inward_gatepasses'] ?? [];
            $pulledCount = 0;

            DB::beginTransaction();
            foreach ($gatepasses as $gpData) {
                $gpNo = $gpData['gatepass_no'] ?? null;
                if (!$gpNo || \App\Models\InwardGatepass::where('gatepass_no', $gpNo)->exists()) {
                    continue;
                }

                $vendorId = $gpData['vendor_id'] ?? null;
                if (!empty($gpData['vendor_name'])) {
                    $v = \App\Models\Vendor::where('name', $gpData['vendor_name'])->first();
                    if ($v) $vendorId = $v->id;
                }

                $branchId = $gpData['branch_id'] ?? (\App\Models\Branch::first()->id ?? 1);
                $warehouseId = $gpData['warehouse_id'] ?? (\App\Models\Warehouse::first()->id ?? 1);

                $gp = \App\Models\InwardGatepass::create([
                    'branch_id' => $branchId,
                    'warehouse_id' => $warehouseId,
                    'vendor_id' => $vendorId,
                    'purchase_id' => null,
                    'gatepass_date' => $gpData['gatepass_date'] ?? now()->toDateString(),
                    'gatepass_no' => $gpNo,
                    'remarks' => $gpData['remarks'] ?? 'Synced from Cloud',
                    'status' => $gpData['status'] ?? 'pending',
                    'created_by' => $gpData['created_by'] ?? 1,
                ]);

                foreach ($gpData['items'] ?? [] as $item) {
                    $prod = null;
                    if (!empty($item['product_code'])) {
                        $prod = Product::where('item_code', $item['product_code'])->first();
                    }
                    if (!$prod && !empty($item['product_name'])) {
                        $prod = Product::where('item_name', $item['product_name'])->first();
                    }
                    if (!$prod && !empty($item['product_id'])) {
                        $prod = Product::find($item['product_id']);
                    }

                    if ($prod) {
                        \App\Models\InwardGatepassItem::create([
                            'inward_gatepass_id' => $gp->id,
                            'product_id' => $prod->id,
                            'color' => $item['color'] ?? null,
                            'qty' => $item['qty'] ?? 0,
                        ]);

                        \App\Models\StockMovement::create([
                            'product_id' => $prod->id,
                            'type' => 'in',
                            'qty' => $item['qty'] ?? 0,
                            'ref_type' => 'INWARD',
                            'ref_id' => $gp->id,
                            'note' => 'Inward gatepass (Synced from Cloud)',
                        ]);
                    }
                }
                $pulledCount++;
            }
            DB::commit();

            return response()->json([
                'status' => 'success',
                'pulled_count' => $pulledCount,
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull inward gatepasses: ' . $t->getMessage()
            ], 500);
        }
    }

    public function exportInwardGatepasses(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $excludeGatepasses = $request->input('exclude_gatepasses', []);
        $limit = min(100, max(1, (int) $request->input('limit', 50)));

        $query = \App\Models\InwardGatepass::with(['vendor', 'items.product'])
            ->orderBy('id', 'desc');

        if (!empty($excludeGatepasses) && is_array($excludeGatepasses)) {
            $query->whereNotIn('gatepass_no', $excludeGatepasses);
        }

        $gatepasses = $query->limit($limit)->get()->map(function ($gp) {
            $data = $gp->toArray();
            $data['vendor_name'] = $gp->vendor ? $gp->vendor->name : null;
            $data['items'] = $gp->items->map(function ($item) {
                $iData = $item->toArray();
                $iData['product_code'] = $item->product ? $item->product->item_code : null;
                $iData['product_name'] = $item->product ? $item->product->item_name : null;
                return $iData;
            })->toArray();
            return $data;
        })->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($gatepasses),
            'inward_gatepasses' => $gatepasses
        ]);
    }

    /**
     * Pull stock transfers and their variant-wise TRANSFER_IN / TRANSFER_OUT movements from cloud.
     */
    public function pullStockTransfersFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-stock-transfers', [
                    'limit' => 200
                ]);

            if (!$response->successful()) {
                return response()->json([
                    'status' => 'warning',
                    'message' => 'Cloud stock transfers pull skipped: status ' . $response->status(),
                    'pulled_count' => 0
                ]);
            }

            $data = $response->json();
            $cloudTransfers = $data['transfers'] ?? [];
            if (empty($cloudTransfers)) {
                return response()->json(['status' => 'success', 'pulled_count' => 0]);
            }

            $pulled = 0;
            DB::beginTransaction();
            foreach ($cloudTransfers as $tData) {
                $prodCode = $tData['product_code'] ?? null;
                $localProd = $prodCode ? Product::where('item_code', $prodCode)->first() : null;
                if (!$localProd) {
                    continue;
                }

                $fromWh = !empty($tData['from_warehouse_name'])
                    ? \App\Models\Warehouse::where('warehouse_name', $tData['from_warehouse_name'])->first()
                    : null;
                $toWh = !empty($tData['to_warehouse_name'])
                    ? \App\Models\Warehouse::where('warehouse_name', $tData['to_warehouse_name'])->first()
                    : null;

                $fromWhId = $fromWh ? $fromWh->id : ($tData['from_warehouse_id'] ?? null);
                $toWhId = !empty($tData['to_shop']) ? null : ($toWh ? $toWh->id : ($tData['to_warehouse_id'] ?? null));
                $qty = (float) ($tData['quantity'] ?? 0);
                $createdAt = $tData['created_at'] ?? now();

                // Avoid duplicate import by matching key fields + variant note
                $firstNote = $tData['movements'][0]['note'] ?? null;
                $existsQuery = \App\Models\StockTransfer::where('product_id', $localProd->id)
                    ->where('from_warehouse_id', $fromWhId)
                    ->where('to_warehouse_id', $toWhId)
                    ->where('quantity', $qty)
                    ->where('created_at', $createdAt);
                if ($firstNote !== null) {
                    $existsQuery->whereExists(function ($q) use ($firstNote) {
                        $q->select(DB::raw(1))
                            ->from('stock_movements')
                            ->whereColumn('stock_movements.ref_id', 'stock_transfers.id')
                            ->whereIn('stock_movements.ref_type', ['TRANSFER_IN', 'TRANSFER_OUT'])
                            ->where('stock_movements.note', $firstNote);
                    });
                }
                if ($existsQuery->exists()) {
                    continue;
                }

                $transfer = \App\Models\StockTransfer::create([
                    'from_warehouse_id' => $fromWhId,
                    'to_warehouse_id' => $toWhId,
                    'to_shop' => (bool) ($tData['to_shop'] ?? false),
                    'product_id' => $localProd->id,
                    'quantity' => $qty,
                    'remarks' => $tData['remarks'] ?? 'Synced from Cloud',
                ]);
                if (!empty($tData['created_at'])) {
                    $transfer->created_at = $tData['created_at'];
                    $transfer->updated_at = $tData['updated_at'] ?? $tData['created_at'];
                    $transfer->save();
                }

                $movements = $tData['movements'] ?? [];
                foreach ($movements as $m) {
                    DB::table('stock_movements')->insert([
                        'product_id' => $localProd->id,
                        'type' => $m['type'],
                        'qty' => $m['qty'],
                        'ref_type' => $m['ref_type'],
                        'ref_id' => $transfer->id,
                        'note' => $m['note'] ?? null,
                        'created_at' => $m['created_at'] ?? $createdAt,
                        'updated_at' => $m['updated_at'] ?? $createdAt,
                    ]);
                }

                $pulled++;
            }
            DB::commit();

            return response()->json([
                'status' => 'success',
                'pulled_count' => $pulled
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull stock transfers: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Runs on the cloud server to export stock transfers and their variant movements.
     */
    public function exportStockTransfers(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $limit = min(500, max(1, (int) $request->input('limit', 200)));
        $transfers = \App\Models\StockTransfer::orderBy('id', 'desc')->limit($limit)->get()->map(function ($t) {
            $data = $t->toArray();
            $prod = Product::find($t->product_id);
            $fromWh = $t->from_warehouse_id ? \App\Models\Warehouse::find($t->from_warehouse_id) : null;
            $toWh = $t->to_warehouse_id ? \App\Models\Warehouse::find($t->to_warehouse_id) : null;

            $data['product_code'] = $prod ? $prod->item_code : null;
            $data['from_warehouse_name'] = $fromWh ? $fromWh->warehouse_name : null;
            $data['to_warehouse_name'] = $toWh ? $toWh->warehouse_name : null;
            $data['movements'] = DB::table('stock_movements')
                ->where('ref_id', $t->id)
                ->whereIn('ref_type', ['TRANSFER_IN', 'TRANSFER_OUT'])
                ->get()
                ->toArray();

            return $data;
        })->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($transfers),
            'transfers' => $transfers
        ]);
    }

    /**
     * Pull stock adjustments (type = 'adjustment') from cloud.
     */
    public function pullStockAdjustmentsFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-stock-adjustments', [
                    'limit' => 300
                ]);

            if (!$response->successful()) {
                return response()->json([
                    'status' => 'warning',
                    'message' => 'Cloud stock adjustments pull skipped: status ' . $response->status(),
                    'pulled_count' => 0
                ]);
            }

            $data = $response->json();
            $cloudAdjs = $data['adjustments'] ?? [];
            if (empty($cloudAdjs)) {
                return response()->json(['status' => 'success', 'pulled_count' => 0]);
            }

            $pulled = 0;
            DB::beginTransaction();
            foreach ($cloudAdjs as $adj) {
                $prodCode = $adj['product_code'] ?? null;
                $localProd = $prodCode ? Product::where('item_code', $prodCode)->first() : null;
                if (!$localProd) {
                    continue;
                }

                $qty = (float) ($adj['qty'] ?? 0);
                $note = $adj['note'] ?? null;
                $createdAt = $adj['created_at'] ?? now();

                $exists = DB::table('stock_movements')
                    ->where('product_id', $localProd->id)
                    ->where('type', 'adjustment')
                    ->where('qty', $qty)
                    ->where('note', $note)
                    ->where('created_at', $createdAt)
                    ->exists();
                if ($exists) {
                    continue;
                }

                DB::table('stock_movements')->insert([
                    'product_id' => $localProd->id,
                    'type' => 'adjustment',
                    'qty' => $qty,
                    'ref_type' => $adj['ref_type'] ?? 'ADJUSTMENT',
                    'ref_id' => $adj['ref_id'] ?? null,
                    'note' => $note,
                    'created_at' => $createdAt,
                    'updated_at' => $adj['updated_at'] ?? $createdAt,
                ]);

                // Also sync into stock_adjustments so POS (which reads stock_adjustments per warehouse) sees it
                if ($note && preg_match('/Warehouse #(\d+)/', $note, $wm)) {
                    $adjWhId = (int) $wm[1];
                    $variantName = null;
                    if (preg_match('/Variant:\s*([^|]+)/', $note, $vm)) {
                        $variantName = trim($vm[1]);
                    }
                    $adjType = $qty >= 0 ? 'add' : 'subtract';
                    $adjQty = abs($qty);
                    $saExists = DB::table('stock_adjustments')
                        ->where('product_id', $localProd->id)
                        ->where('warehouse_id', $adjWhId)
                        ->where('type', $adjType)
                        ->where('qty', $adjQty)
                        ->where('variant_name', $variantName)
                        ->where('created_at', $createdAt)
                        ->exists();
                    if (!$saExists) {
                        DB::table('stock_adjustments')->insert([
                            'warehouse_id' => $adjWhId,
                            'product_id' => $localProd->id,
                            'variant_name' => $variantName,
                            'type' => $adjType,
                            'qty' => $adjQty,
                            'reason' => 'Synced from Cloud',
                            'created_at' => $createdAt,
                            'updated_at' => $adj['updated_at'] ?? $createdAt,
                        ]);
                    }
                }
                $pulled++;
            }
            DB::commit();

            return response()->json(['status' => 'success', 'pulled_count' => $pulled]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull stock adjustments: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Runs on the cloud server to export stock adjustments down to local.
     */
    public function exportStockAdjustments(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $limit = min(500, max(1, (int) $request->input('limit', 300)));
        $adjustments = DB::table('stock_movements')
            ->where('type', 'adjustment')
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($m) {
                $data = (array) $m;
                $prod = Product::find($m->product_id);
                $data['product_code'] = $prod ? $prod->item_code : null;
                return $data;
            })
            ->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($adjustments),
            'adjustments' => $adjustments
        ]);
    }

    public function exportPurchases(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $excludeInvoices = $request->input('exclude_invoices', []);
        $limit = min(100, max(1, (int) $request->input('limit', 50)));

        $query = \App\Models\Purchase::with(['vendor'])
            ->orderBy('id', 'desc');

        if (!empty($excludeInvoices) && is_array($excludeInvoices)) {
            $query->whereNotIn('invoice_no', $excludeInvoices);
        }

        $purchasesModels = $query->limit($limit)->get();

        $purchases = $purchasesModels->map(function ($p) {
            $pData = $p->toArray();
            $vendor = $p->vendor ?? \App\Models\Vendor::find($p->vendor_id);
            $pData['vendor_name'] = $vendor ? $vendor->name : null;

            $pData['items'] = \App\Models\PurchaseItem::where('purchase_id', $p->id)->get()->map(function ($item) {
                $iData = $item->toArray();
                $prod = Product::find($item->product_id);
                $iData['product_code'] = $prod ? $prod->item_code : null;
                $iData['product_name'] = $prod ? $prod->item_name : null;
                return $iData;
            })->toArray();

            return $pData;
        })->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($purchases),
            'purchases' => $purchases
        ]);
    }

    /**
     * Runs on the cloud server to export all categories and subcategories down to local.
     */
    public function exportCategories(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $categories = \App\Models\Category::orderBy('id', 'asc')->get(['id', 'name', 'show_on_website', 'web_image'])->toArray();
        $subcategories = \App\Models\Subcategory::with('category:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($sub) {
                return [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'category_id' => $sub->category_id,
                    'category_name' => $sub->category ? $sub->category->name : null,
                ];
            })->toArray();

        return response()->json([
            'status' => 'success',
            'categories' => $categories,
            'subcategories' => $subcategories,
        ]);
    }

    /**
     * Runs on the cloud server to export all master setup tables down to local.
     */
    public function exportMasters(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $categories = \App\Models\Category::orderBy('id', 'asc')->get(['id', 'name', 'show_on_website', 'web_image'])->toArray();
        $subcategories = \App\Models\Subcategory::with('category:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($sub) {
                return [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'category_id' => $sub->category_id,
                    'category_name' => $sub->category ? $sub->category->name : null,
                ];
            })->toArray();

        $brands = \App\Models\Brand::orderBy('id', 'asc')->get(['id', 'name'])->toArray();
        $units = \App\Models\Unit::orderBy('id', 'asc')->get(['id', 'name'])->toArray();
        $vendors = \App\Models\Vendor::orderBy('id', 'asc')->get(['id', 'name', 'email', 'phone', 'address', 'opening_balance'])->toArray();
        $accountHeads = \App\Models\AccountHead::orderBy('level', 'asc')->orderBy('id', 'asc')
            ->get(['id', 'code', 'parent_id', 'name', 'type', 'level', 'opening_balance'])->toArray();

        $accounts = \App\Models\Account::with('head:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($acc) {
                return [
                    'id' => $acc->id,
                    'head_id' => $acc->head_id,
                    'head_name' => $acc->head ? $acc->head->name : null,
                    'title' => $acc->title,
                    'account_code' => $acc->account_code,
                    'opening_balance' => $acc->opening_balance,
                    'current_balance' => $acc->current_balance,
                    'type' => $acc->type,
                    'status' => $acc->status,
                    'is_active' => $acc->is_active,
                ];
            })->toArray();

        $branches = \App\Models\Branch::with('user:id,name,email')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($br) {
                return [
                    'id' => $br->id,
                    'name' => $br->name,
                    'address' => $br->address,
                    'number' => $br->number,
                    'user_id' => $br->user_id,
                    'user_name' => $br->user ? $br->user->name : null,
                    'user_email' => $br->user ? $br->user->email : null,
                ];
            })->toArray();

        $warehouses = \App\Models\Warehouse::orderBy('id', 'asc')
            ->get()
            ->map(function ($wh) {
                $br = $wh->branch_id ? \App\Models\Branch::find($wh->branch_id) : null;
                return [
                    'id' => $wh->id,
                    'branch_id' => $wh->branch_id,
                    'branch_name' => $br ? $br->name : null,
                    'warehouse_name' => $wh->warehouse_name,
                    'location' => $wh->location,
                    'remarks' => $wh->remarks,
                ];
            })->toArray();

        return response()->json([
            'status' => 'success',
            'categories' => $categories,
            'subcategories' => $subcategories,
            'brands' => $brands,
            'units' => $units,
            'vendors' => $vendors,
            'account_heads' => $accountHeads,
            'accounts' => $accounts,
            'branches' => $branches,
            'warehouses' => $warehouses,
        ]);
    }

    /**
     * Format a SaleReturn with items and portable UUID/code references for sync transport.
     */
    private function formatSaleReturnForSync(\App\Models\SaleReturn $r): array
    {
        if (empty($r->uuid)) {
            $r->uuid = (string) \Illuminate\Support\Str::uuid();
            $r->saveQuietly();
        }

        $rData = $r->toArray();
        $sale = $r->sale_id ? Sale::find($r->sale_id) : null;
        $rData['sale_uuid'] = $sale ? $sale->uuid : null;
        $rData['sale_invoice'] = $sale ? $sale->invoice_no : null;

        $cust = $r->customer_id ? Customer::find($r->customer_id) : null;
        $rData['customer_uuid'] = $cust ? $cust->uuid : null;
        if ($cust) {
            $rData['customer_data'] = [
                'name' => $cust->customer_name ?? ($cust->name ?? 'Walking Customer'),
                'phone' => $cust->mobile ?? ($cust->phone ?? null),
                'address' => $cust->address ?? null,
                'city' => $cust->city ?? null,
            ];
        }

        $wh = $r->warehouse_id ? \App\Models\Warehouse::find($r->warehouse_id) : null;
        $rData['warehouse_name'] = $wh ? $wh->warehouse_name : null;

        $rData['items'] = \App\Models\SaleReturnItem::where('sale_return_id', $r->id)->get()->map(function ($item) {
            $iData = $item->toArray();
            $prod = $item->product_id ? Product::find($item->product_id) : null;
            $iData['product_code'] = $prod ? $prod->item_code : null;
            $iData['product_name_ref'] = $prod ? $prod->item_name : ($item->product_name ?? null);
            return $iData;
        })->toArray();

        return $rData;
    }

    /**
     * Format a SaleExchange with portable UUID/invoice/account references for sync transport.
     */
    private function formatSaleExchangeForSync(\App\Models\SaleExchange $e): array
    {
        if (empty($e->uuid)) {
            $e->uuid = (string) \Illuminate\Support\Str::uuid();
            $e->saveQuietly();
        }

        $eData = $e->toArray();
        $origSale = $e->original_sale_id ? Sale::find($e->original_sale_id) : null;
        $ret = $e->sale_return_id ? \App\Models\SaleReturn::find($e->sale_return_id) : null;
        $repSale = $e->replacement_sale_id ? Sale::find($e->replacement_sale_id) : null;
        $cust = $e->customer_id ? Customer::find($e->customer_id) : null;
        $wh = $e->warehouse_id ? \App\Models\Warehouse::find($e->warehouse_id) : null;
        $acc = $e->payment_account_id ? \App\Models\Account::find($e->payment_account_id) : null;

        $eData['original_sale_uuid'] = $origSale ? $origSale->uuid : null;
        $eData['original_sale_invoice'] = $origSale ? $origSale->invoice_no : null;
        $eData['sale_return_uuid'] = $ret ? $ret->uuid : null;
        $eData['sale_return_invoice'] = $ret ? $ret->return_invoice : null;
        $eData['replacement_sale_uuid'] = $repSale ? $repSale->uuid : null;
        $eData['replacement_sale_invoice'] = $repSale ? $repSale->invoice_no : null;
        $eData['customer_uuid'] = $cust ? $cust->uuid : null;
        $eData['warehouse_name'] = $wh ? $wh->warehouse_name : null;
        $eData['payment_account_code'] = $acc ? $acc->account_code : null;
        $eData['payment_account_title'] = $acc ? $acc->title : null;

        return $eData;
    }

    /**
     * Shared importer for synced SaleReturn + items + good-stock warehouse/variant/movement restoration.
     */
    private function importSyncedSaleReturn(array $rData, string $collisionSuffix = '-LOC'): ?\App\Models\SaleReturn
    {
        $uuid = $rData['uuid'] ?? null;
        if (!$uuid) {
            return null;
        }

        $existing = \App\Models\SaleReturn::where('uuid', $uuid)->first();
        if ($existing) {
            return null;
        }

        $items = $rData['items'] ?? [];
        $saleUuid = $rData['sale_uuid'] ?? null;
        $saleInv = $rData['sale_invoice'] ?? null;
        $custUuid = $rData['customer_uuid'] ?? null;
        $custData = $rData['customer_data'] ?? null;
        $whName = $rData['warehouse_name'] ?? null;

        unset(
            $rData['id'],
            $rData['items'],
            $rData['sale_uuid'],
            $rData['sale_invoice'],
            $rData['customer_uuid'],
            $rData['customer_data'],
            $rData['warehouse_name']
        );

        // Resolve Sale ID cleanly
        $resolvedSale = null;
        if ($saleUuid) {
            $resolvedSale = Sale::where('uuid', $saleUuid)->first();
        }
        if (!$resolvedSale && $saleInv) {
            $resolvedSale = Sale::where('invoice_no', $saleInv)->first();
        }
        $rData['sale_id'] = $resolvedSale ? $resolvedSale->id : null;

        // Resolve Customer ID cleanly
        if ($custUuid) {
            $localCust = Customer::where('uuid', $custUuid)->first();
            if (!$localCust && $custData) {
                $localCust = Customer::create(array_merge($custData, [
                    'uuid' => $custUuid,
                    'is_synced' => 1,
                ]));
            }
            if ($localCust) {
                $rData['customer_id'] = $localCust->id;
            }
        }

        // Resolve Warehouse ID cleanly
        $warehouse = null;
        if ($whName) {
            $warehouse = \App\Models\Warehouse::whereRaw('LOWER(TRIM(warehouse_name)) = ?', [mb_strtolower(trim((string) $whName))])->first();
        }
        if (!$warehouse && !empty($rData['warehouse_id'])) {
            $warehouse = \App\Models\Warehouse::find($rData['warehouse_id']);
        }
        if (!$warehouse) {
            $warehouse = \App\Models\Warehouse::first();
        }
        $rData['warehouse_id'] = $warehouse ? $warehouse->id : 1;

        // Format return_date safely
        if (!empty($rData['return_date'])) {
            $rData['return_date'] = \Carbon\Carbon::parse($rData['return_date'])->format('Y-m-d');
        }

        // Prevent duplicate return_invoice unique key collision
        if (!empty($rData['return_invoice'])) {
            $baseInv = $rData['return_invoice'];
            $candidate = $baseInv;
            $idx = 0;
            while (\App\Models\SaleReturn::where('return_invoice', $candidate)->exists()) {
                $idx++;
                $candidate = $baseInv . $collisionSuffix . ($idx > 1 ? $idx : '');
            }
            $rData['return_invoice'] = $candidate;
        }

        $rData['uuid'] = $uuid;
        $rData['is_synced'] = 1;
        $saleReturn = \App\Models\SaleReturn::create($rData);

        $now = now();
        $movements = [];

        foreach ($items as $iData) {
            unset($iData['id'], $iData['sale_return_id']);
            $pCode = $iData['product_code'] ?? null;
            $pNameRef = $iData['product_name_ref'] ?? null;
            unset($iData['product_code'], $iData['product_name_ref']);

            $product = null;
            if (!empty($pCode)) {
                $product = Product::where('item_code', $pCode)->first();
            }
            if (!$product && !empty($pNameRef)) {
                $product = Product::where('item_name', $pNameRef)->first();
            }
            if (!$product && !empty($iData['product_id'])) {
                $product = Product::find($iData['product_id']);
            }

            $iData['product_id'] = $product ? $product->id : null;
            $iData['warehouse_id'] = $saleReturn->warehouse_id;

            $retItem = \App\Models\SaleReturnItem::create(array_merge($iData, [
                'sale_return_id' => $saleReturn->id,
            ]));

            // Apply Good Stock restoration cleanly whenever linked to a catalog product
            $qty = (float) ($retItem->qty ?? 0);
            $condition = $retItem->stock_condition ?? 'good';
            if ($product && $qty > 0) {
                $ppb = $product->pieces_per_box > 0 ? (float) $product->pieces_per_box : 1;

                if ($condition === 'good') {
                    $whStock = \App\Models\WarehouseStock::where('warehouse_id', $saleReturn->warehouse_id)
                        ->where('product_id', $product->id)
                        ->lockForUpdate()
                        ->first();

                    if ($whStock) {
                        $curPieces = (float) $whStock->total_pieces;
                        if ($curPieces == 0 && $whStock->quantity > 0) {
                            $curPieces = (float) $whStock->quantity * $ppb;
                        }
                        $newPieces = $curPieces + $qty;
                        $whStock->total_pieces = $newPieces;
                        $whStock->quantity = $newPieces / $ppb;
                        $whStock->save();
                    } else {
                        \App\Models\WarehouseStock::create([
                            'warehouse_id' => $saleReturn->warehouse_id,
                            'product_id' => $product->id,
                            'total_pieces' => $qty,
                            'quantity' => $qty / $ppb,
                        ]);
                    }

                    // Update exact variant JSON stock if product has variants
                    $this->restoreVariantStockOnProduct($product, $retItem->color, $qty);

                    // Sync total_stock_qty on product
                    $totalWh = (float) \App\Models\WarehouseStock::where('product_id', $product->id)->sum('total_pieces');
                    $product->total_stock_qty = $totalWh;
                    if ($product->size_mode === 'by_pieces') {
                        $product->piece_quantity = (int) $totalWh;
                    } elseif ($product->size_mode === 'by_cartons' || $product->size_mode === 'by_size') {
                        $product->boxes_quantity = (int) floor($totalWh / $ppb);
                        $product->loose_pieces = (int) ($totalWh % $ppb);
                    }
                    $product->save();

                    $movements[] = [
                        'product_id' => $product->id,
                        'type' => 'in',
                        'qty' => $qty,
                        'ref_type' => 'SALE_RETURN',
                        'ref_id' => $saleReturn->id,
                        'note' => "Synced Return #{$saleReturn->return_invoice} (Good Stock)",
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } else {
                    $movements[] = [
                        'product_id' => $product->id,
                        'type' => 'adjustment',
                        'qty' => 0,
                        'ref_type' => 'SALE_RETURN',
                        'ref_id' => $saleReturn->id,
                        'note' => "Synced Return #{$saleReturn->return_invoice} (Damaged Stock: {$qty} pcs - Not Restocked)",
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if (!empty($movements)) {
            DB::table('stock_movements')->insert($movements);
        }

        return $saleReturn;
    }

    /**
     * Match returned item color/barcode JSON against product variant array and add returned qty.
     */
    private function restoreVariantStockOnProduct(Product $product, ?string $itemColor, float $qty): void
    {
        if (empty($product->color) || empty($itemColor)) {
            return;
        }

        $variants = is_string($product->color) ? json_decode($product->color, true) : $product->color;
        if (!is_array($variants) || empty($variants)) {
            return;
        }

        $info = [];
        $decoded = base64_decode($itemColor, true);
        if ($decoded !== false) {
            $tmp = json_decode($decoded, true);
            if (is_array($tmp)) {
                $info = $tmp;
            }
        }
        if (empty($info)) {
            $tmp = json_decode($itemColor, true);
            if (is_array($tmp)) {
                $info = $tmp;
            }
        }

        $targetBarcode = strtolower(trim((string) ($info['barcode'] ?? '')));
        $targetSize = strtolower(trim((string) ($info['size'] ?? ($info['size_val'] ?? '-'))));
        $targetColor = strtolower(trim((string) ($info['color'] ?? ($info['color_val'] ?? $itemColor))));

        $updated = false;
        foreach ($variants as &$v) {
            $vBar = strtolower(trim((string) ($v['barcode'] ?? '')));
            $vSize = strtolower(trim((string) ($v['size'] ?? '-')));
            $vCol = strtolower(trim((string) ($v['color'] ?? '-')));

            $matched = ($targetBarcode !== '' && $vBar !== '' && $targetBarcode === $vBar)
                || ($vSize === ($targetSize ?: '-') && $vCol === ($targetColor ?: '-'));

            if ($matched) {
                $v['stock'] = (float) ($v['stock'] ?? 0) + $qty;
                $v['available_stock'] = $v['stock'];
                $updated = true;
                break;
            }
        }
        unset($v);

        if ($updated) {
            $product->color = json_encode($variants);
        }
    }

    /**
     * Shared importer for synced SaleExchange header linking synced sale, return, and replacement sale.
     */
    private function importSyncedSaleExchange(array $eData, string $collisionSuffix = '-LOC'): ?\App\Models\SaleExchange
    {
        $uuid = $eData['uuid'] ?? null;
        if (!$uuid) {
            return null;
        }

        $existing = \App\Models\SaleExchange::where('uuid', $uuid)->first();
        if ($existing) {
            return null;
        }

        $origSaleUuid = $eData['original_sale_uuid'] ?? null;
        $origSaleInv = $eData['original_sale_invoice'] ?? null;
        $retUuid = $eData['sale_return_uuid'] ?? null;
        $retInv = $eData['sale_return_invoice'] ?? null;
        $repUuid = $eData['replacement_sale_uuid'] ?? null;
        $repInv = $eData['replacement_sale_invoice'] ?? null;
        $custUuid = $eData['customer_uuid'] ?? null;
        $whName = $eData['warehouse_name'] ?? null;
        $accCode = $eData['payment_account_code'] ?? null;
        $accTitle = $eData['payment_account_title'] ?? null;

        unset(
            $eData['id'],
            $eData['original_sale_uuid'],
            $eData['original_sale_invoice'],
            $eData['sale_return_uuid'],
            $eData['sale_return_invoice'],
            $eData['replacement_sale_uuid'],
            $eData['replacement_sale_invoice'],
            $eData['customer_uuid'],
            $eData['warehouse_name'],
            $eData['payment_account_code'],
            $eData['payment_account_title']
        );

        // Resolve linked records by UUID first, then invoice/return_invoice fallback
        $origSale = $origSaleUuid ? Sale::where('uuid', $origSaleUuid)->first() : null;
        if (!$origSale && $origSaleInv) {
            $origSale = Sale::where('invoice_no', $origSaleInv)->first();
        }
        if ($origSale) {
            $eData['original_sale_id'] = $origSale->id;
        } else {
            $eData['original_sale_id'] = null;
        }

        $ret = $retUuid ? \App\Models\SaleReturn::where('uuid', $retUuid)->first() : null;
        if (!$ret && $retInv) {
            $ret = \App\Models\SaleReturn::where('return_invoice', $retInv)->first();
        }
        if ($ret) {
            $eData['sale_return_id'] = $ret->id;
        }

        $repSale = $repUuid ? Sale::where('uuid', $repUuid)->first() : null;
        if (!$repSale && $repInv) {
            $repSale = Sale::where('invoice_no', $repInv)->first();
        }
        if ($repSale) {
            $eData['replacement_sale_id'] = $repSale->id;
        }

        if ($custUuid) {
            $cust = Customer::where('uuid', $custUuid)->first();
            if ($cust) {
                $eData['customer_id'] = $cust->id;
            }
        }

        if ($whName) {
            $wh = \App\Models\Warehouse::whereRaw('LOWER(TRIM(warehouse_name)) = ?', [mb_strtolower(trim((string) $whName))])->first();
            if ($wh) {
                $eData['warehouse_id'] = $wh->id;
            }
        }
        if (empty($eData['warehouse_id']) || !\App\Models\Warehouse::find($eData['warehouse_id'])) {
            $eData['warehouse_id'] = \App\Models\Warehouse::value('id') ?: 1;
        }

        if ($accCode || $accTitle) {
            $acc = $accCode ? \App\Models\Account::where('account_code', $accCode)->first() : null;
            if (!$acc && $accTitle) {
                $acc = \App\Models\Account::whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower(trim((string) $accTitle))])->first();
            }
            if ($acc) {
                $eData['payment_account_id'] = $acc->id;
            }
        }

        if (!empty($eData['exchange_date'])) {
            $eData['exchange_date'] = \Carbon\Carbon::parse($eData['exchange_date'])->format('Y-m-d');
        }

        if (!empty($eData['exchange_no'])) {
            $baseNo = $eData['exchange_no'];
            $candidate = $baseNo;
            $idx = 0;
            while (\App\Models\SaleExchange::where('exchange_no', $candidate)->exists()) {
                $idx++;
                $candidate = $baseNo . $collisionSuffix . ($idx > 1 ? $idx : '');
            }
            $eData['exchange_no'] = $candidate;
        }

        $eData['uuid'] = $uuid;
        $eData['is_synced'] = 1;
        return \App\Models\SaleExchange::create($eData);
    }

    /**
     * Pulls Sale Returns created on cloud down to local DB and restores stock.
     */
    public function pullSaleReturnsFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        $localUuids = \App\Models\SaleReturn::whereNotNull('uuid')
            ->orderBy('id', 'desc')
            ->limit(500)
            ->pluck('uuid')
            ->toArray();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-sale-returns', [
                    'exclude_uuids' => $localUuids,
                    'limit' => 50
                ]);

            if (!$response->successful()) {
                if ($response->status() === 404) {
                    return response()->json([
                        'status' => 'warning',
                        'message' => 'Cloud server does not have /api/pull-sale-returns deployed yet.',
                        'pulled_count' => 0
                    ]);
                }
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to pull sale returns from cloud. Status: ' . $response->status()
                ], $response->status());
            }

            $cloudReturns = $response->json('sale_returns') ?? [];
            if (empty($cloudReturns)) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Local database is already up to date with cloud sale returns.',
                    'pulled_count' => 0
                ]);
            }

            $pulled = 0;
            DB::beginTransaction();
            foreach ($cloudReturns as $rData) {
                if ($this->importSyncedSaleReturn($rData, '-CLD')) {
                    $pulled++;
                }
            }
            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => "Successfully pulled {$pulled} sale returns from cloud!",
                'pulled_count' => $pulled
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull sale returns: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Pulls Sale Exchanges created on cloud down to local DB (after returns & sales).
     */
    public function pullSaleExchangesFromCloud(Request $request = null)
    {
        if (!$this->isSyncEnabled()) {
            return $this->syncPausedResponse();
        }

        $cloudSyncUrl = $this->getCloudSyncUrl();
        $syncToken = $this->getSyncToken();

        $localUuids = \App\Models\SaleExchange::whereNotNull('uuid')
            ->orderBy('id', 'desc')
            ->limit(500)
            ->pluck('uuid')
            ->toArray();

        try {
            $response = Http::timeout(45)
                ->withoutVerifying()
                ->withHeaders([
                    'X-Sync-Token' => $syncToken,
                    'Accept' => 'application/json'
                ])
                ->post($cloudSyncUrl . '/api/pull-sale-exchanges', [
                    'exclude_uuids' => $localUuids,
                    'limit' => 50
                ]);

            if (!$response->successful()) {
                if ($response->status() === 404) {
                    return response()->json([
                        'status' => 'warning',
                        'message' => 'Cloud server does not have /api/pull-sale-exchanges deployed yet.',
                        'pulled_count' => 0
                    ]);
                }
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to pull sale exchanges from cloud. Status: ' . $response->status()
                ], $response->status());
            }

            $cloudExchanges = $response->json('sale_exchanges') ?? [];
            if (empty($cloudExchanges)) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Local database is already up to date with cloud sale exchanges.',
                    'pulled_count' => 0
                ]);
            }

            $pulled = 0;
            DB::beginTransaction();
            foreach ($cloudExchanges as $eData) {
                if ($this->importSyncedSaleExchange($eData, '-CLD')) {
                    $pulled++;
                }
            }
            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => "Successfully pulled {$pulled} sale exchanges from cloud!",
                'pulled_count' => $pulled
            ]);
        } catch (\Throwable $t) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to pull sale exchanges: ' . $t->getMessage()
            ], 500);
        }
    }

    /**
     * Runs on cloud server to export SaleReturns down to local.
     */
    public function exportSaleReturns(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $excludeUuids = $request->input('exclude_uuids', []);
        $limit = min(100, max(1, (int) $request->input('limit', 50)));

        $query = \App\Models\SaleReturn::orderBy('id', 'desc');
        if (!empty($excludeUuids) && is_array($excludeUuids)) {
            $query->whereNotIn('uuid', $excludeUuids);
        }

        $returns = $query->limit($limit)->get()->map(function ($r) {
            return $this->formatSaleReturnForSync($r);
        })->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($returns),
            'sale_returns' => $returns,
        ]);
    }

    /**
     * Runs on cloud server to export SaleExchanges down to local.
     */
    public function exportSaleExchanges(Request $request)
    {
        $token = $request->header('X-Sync-Token') ?? $request->input('sync_token');
        if ($token !== $this->getSyncToken()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized sync request.'], 401);
        }

        $excludeUuids = $request->input('exclude_uuids', []);
        $limit = min(100, max(1, (int) $request->input('limit', 50)));

        $query = \App\Models\SaleExchange::orderBy('id', 'desc');
        if (!empty($excludeUuids) && is_array($excludeUuids)) {
            $query->whereNotIn('uuid', $excludeUuids);
        }

        $exchanges = $query->limit($limit)->get()->map(function ($e) {
            return $this->formatSaleExchangeForSync($e);
        })->toArray();

        return response()->json([
            'status' => 'success',
            'count' => count($exchanges),
            'sale_exchanges' => $exchanges,
        ]);
    }
}
