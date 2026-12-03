<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleExchange;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Setting;
use App\Models\SystemSetting;
use App\Models\VoucherMaster;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\BalanceService;
use App\Services\VoucherService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SaleExchangeController extends Controller
{
    /**
     * Display all Suit / Product Exchanges history
     */
    public function index()
    {
        $exchanges = SaleExchange::with([
            'customer',
            'originalSale',
            'saleReturn.items.product',
            'replacementSale.items.product',
            'warehouse',
            'creator',
        ])->latest('id')->get();

        return view('admin_panel.sale.sale_exchange.index', compact('exchanges'));
    }

    /**
     * Show Suit Exchange creation form
     */
    public function create(Request $request)
    {
        $lastExId = SaleExchange::max('id') ?? 0;
        $nextExchangeNo = 'EX-' . str_pad($lastExId + 1, 4, '0', STR_PAD_LEFT);

        $customers = Customer::orderBy('customer_name')->get();
        [$warehouses, $defaultWarehouseId] = $this->resolveUserWarehouses();

        // Ensure default Cash & Bank accounts exist
        $balanceService = app(BalanceService::class);
        $balanceService->getCashAccountId();
        $bankAccount = Account::where('title', 'like', '%Bank%')
            ->orWhere('account_code', 'BANK')
            ->first();
        if (!$bankAccount) {
            Account::create([
                'title' => 'Main Bank Account',
                'account_code' => 'BANK',
                'type' => 'Debit',
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        $accounts = Account::where(function ($q) {
            $q->whereHas('head', function ($h) {
                $h->whereIn('name', ['Cash', 'Bank']);
            })
                ->orWhere('title', 'like', '%Cash%')
                ->orWhere('title', 'like', '%Bank%')
                ->orWhereIn('account_code', ['CASH', 'BANK']);
        })->where(function ($q) {
            $q->where('status', 1)->orWhere('is_active', 1);
        })->orderBy('title')->get();

        $recentSales = Sale::with('customer_relation')
            ->where('sale_status', '!=', 'cancelled')
            ->where('sale_status', '!=', 'returned')
            ->latest('id')
            ->take(100)
            ->get();

        $selectedSaleId = $request->get('sale_id');

        return view('admin_panel.sale.sale_exchange.create', compact(
            'nextExchangeNo',
            'customers',
            'warehouses',
            'defaultWarehouseId',
            'accounts',
            'recentSales',
            'selectedSaleId'
        ));
    }

    /**
     * AJAX endpoint: Search products & variants for replacement suit selection
     */
    public function searchProducts(Request $request)
    {
        $term = trim((string)($request->get('q') ?? $request->get('term') ?? ''));
        $warehouseId = $request->get('warehouse_id');

        $query = Product::with(['brand', 'unit', 'warehouseStocks']);

        if (Schema::hasColumn('products', 'is_active')) {
            $query->where(function ($q) {
                $q->where('is_active', 1)->orWhereNull('is_active');
            });
        }

        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('item_name', 'like', "%{$term}%")
                    ->orWhere('item_code', 'like', "%{$term}%")
                    ->orWhere('barcode_path', 'like', "%{$term}%")
                    ->orWhere('color', 'like', "%{$term}%");
            });
        }

        $products = $query->orderBy('item_name')->limit(40)->get();
        $results = [];

        foreach ($products as $p) {
            $basePrice = (float)($p->sale_price_per_piece ?? $p->net_price ?? $p->price ?? 0);
            $ppb = (int)($p->pieces_per_box > 0 ? $p->pieces_per_box : 1);
            $unitName = $p->unit->name ?? 'Pcs';
            $brand = $p->brand->name ?? '';
            $pCode = $p->item_code ?? '';

            $variants = [];
            if (!empty($p->color)) {
                $decoded = is_string($p->color) ? json_decode($p->color, true) : $p->color;
                if (is_array($decoded) && count($decoded) > 0 && isset($decoded[0]['name'])) {
                    $variants = $decoded;
                }
            }

            if (count($variants) > 0) {
                $variantStocks = $this->calculateProductVariantStocks($p, $variants, $warehouseId);

                foreach ($variants as $vIdx => $v) {
                    $vName = $v['name'] ?? $p->item_name;
                    $vSize = $v['size'] ?? '-';
                    $vColor = $v['color'] ?? '-';
                    $vBarcode = $v['barcode'] ?? ($p->barcode_path ?? '');
                    $vSku = $v['sku'] ?? $pCode;
                    $vRawPrice = (float)($v['sale_price'] ?? ($v['purch_price'] ?? $basePrice));
                    $vUnit = $v['unit'] ?? $unitName;
                    $isCartonMode = ($p->size_mode === 'by_cartons' || strtolower($vUnit) === 'carton');
                    $vConv = (float)($v['conv_factor'] ?? 1);
                    $effPpb = ($isCartonMode && $vConv > 1) ? $vConv : (($isCartonMode && $ppb > 1) ? $ppb : 1);
                    $vPrice = ($isCartonMode && $effPpb > 1) ? round($vRawPrice / $effPpb, 2) : $vRawPrice;

                    $vStock = (float)($variantStocks[$vIdx] ?? 0);

                    if ($term !== '') {
                        $matchesTerm = (
                            stripos($p->item_name, $term) !== false ||
                            stripos($pCode, $term) !== false ||
                            stripos($vName, $term) !== false ||
                            stripos($vSize, $term) !== false ||
                            stripos($vColor, $term) !== false ||
                            stripos($vSku, $term) !== false ||
                            stripos($vBarcode, $term) !== false
                        );
                        if (!$matchesTerm) {
                            continue;
                        }
                    }

                    $encodedVariant = base64_encode(json_encode($v));
                    $displayText = ($vSku ? "[{$vSku}] " : '')
                        . "{$p->item_name} - {$vName} (Size: {$vSize}, Color: {$vColor})"
                        . ($vBarcode ? " [Barcode: {$vBarcode}]" : '')
                        . " | Stock: {$vStock} Pcs | Rs. " . number_format($vPrice, 2);

                    $results[] = [
                        'id' => $p->id . '|var|' . $encodedVariant,
                        'product_id' => $p->id,
                        'item_name' => $p->item_name,
                        'variant_name' => $vName,
                        'size' => $vSize,
                        'color_val' => $vColor,
                        'sku' => $vSku,
                        'barcode' => $vBarcode,
                        'brand' => $brand,
                        'price' => $vPrice,
                        'pieces_per_box' => $ppb,
                        'unit' => $vUnit,
                        'available_stock' => $vStock,
                        'variant_data' => $encodedVariant,
                        'has_variant' => true,
                        'text' => $displayText,
                    ];
                }
            } else {
                $whStock = $p->warehouseStocks;
                if ($warehouseId) {
                    $whStock = $whStock->where('warehouse_id', $warehouseId);
                }
                $availableStock = (float)$whStock->sum('total_pieces');

                $results[] = [
                    'id' => (string)$p->id,
                    'product_id' => $p->id,
                    'item_name' => $p->item_name,
                    'variant_name' => '',
                    'size' => '-',
                    'color_val' => '-',
                    'sku' => $pCode,
                    'barcode' => $p->barcode_path ?? '',
                    'brand' => $brand,
                    'price' => $basePrice,
                    'pieces_per_box' => $ppb,
                    'unit' => $unitName,
                    'available_stock' => $availableStock,
                    'variant_data' => '',
                    'has_variant' => false,
                    'text' => ($pCode ? "[{$pCode}] " : '') . $p->item_name . ($brand ? " ({$brand})" : '') . " | Stock: {$availableStock} Pcs | Rs. " . number_format($basePrice, 2),
                ];
            }
        }

        return response()->json([
            'status' => true,
            'products' => $results,
        ]);
    }

    /**
     * AJAX endpoint: Get previous sales invoices by customer ID (supports 'walkin' and 'all')
     */
    public function getCustomerInvoices($customerId)
    {
        $query = Sale::with('customer_relation')
            ->where('sale_status', '!=', 'cancelled')
            ->where('sale_status', '!=', 'returned');

        if ($customerId && $customerId !== 'all') {
            if (in_array($customerId, ['walkin', 'walk-in', 'walking'], true)) {
                $query->where(function ($q) {
                    $q->whereNull('customer_id')
                        ->orWhereNotNull('walkin_name')
                        ->orWhereHas('customer_relation', function ($cq) {
                            $cq->where('customer_type', 'Walking Customer')
                                ->orWhere('customer_id', 'CUST-WALK');
                        });
                });
            } else {
                $query->where('customer_id', $customerId);
            }
        }

        $sales = $query->latest('id')->take(100)->get()->map(function ($s) {
            return [
                'id' => $s->id,
                'invoice_no' => $s->invoice_no,
                'date' => $s->created_at ? $s->created_at->format('d/m/Y') : '',
                'total_net' => number_format($s->total_net, 2),
                'customer_name' => $s->customer_relation->customer_name ?? $s->walkin_name ?? 'Walk-in Customer',
                'customer_id' => $s->customer_id,
                'reference' => $s->reference,
            ];
        });

        return response()->json([
            'status' => true,
            'sales' => $sales,
        ]);
    }

    /**
     * AJAX endpoint: Fetch Original Invoice items for Return Suit selection
     */
    public function getInvoiceItems($saleId)
    {
        $sale = Sale::with(['items.product.brand', 'customer_relation'])->find($saleId);
        if (!$sale) {
            return response()->json(['status' => false, 'message' => 'Invoice not found.'], 404);
        }

        // Calculate already returned/exchanged quantities per item on this invoice
        $pastReturns = SaleReturn::where('sale_id', $sale->id)->with('items')->get();
        $returnedQtyMap = [];
        $totalPreviouslyReturnedAmt = 0;

        foreach ($pastReturns as $sr) {
            $totalPreviouslyReturnedAmt += (float)$sr->net_amount;
            foreach ($sr->items as $srItem) {
                $key = ($srItem->product_id ?? 'm') . '_' . ($srItem->color ?? '');
                $returnedQtyMap[$key] = ($returnedQtyMap[$key] ?? 0) + (float)$srItem->qty;
            }
        }

        $items = [];
        foreach ($sale->items as $item) {
            $product = $item->product;
            $key = ($item->product_id ?? 'm') . '_' . ($item->color ?? '');
            $alreadyReturned = (float)($returnedQtyMap[$key] ?? 0);

            $soldPieces = (float)($item->total_pieces > 0 ? $item->total_pieces : $item->qty);
            $remaining = max(0, $soldPieces - $alreadyReturned);

            // Compute exact per-piece gross rate & discount so multi-piece units match invoice total 100%
            $lineDisc = (float)($item->discount_amount ?? 0);
            $lineNet = (float)($item->total ?? 0);
            $effectiveGross = $lineNet + $lineDisc;

            if (!empty($item->price_per_piece) && $item->price_per_piece > 0) {
                $ratePerPiece = (float)$item->price_per_piece;
            } elseif ($soldPieces > 0 && $effectiveGross > 0) {
                $ratePerPiece = round($effectiveGross / $soldPieces, 2);
            } else {
                $ratePerPiece = (float)($item->price ?? 0);
            }
            $discPerPiece = ($soldPieces > 0 && $lineDisc > 0) ? round($lineDisc / $soldPieces, 2) : 0;

            $variant = $this->decodeVariantPayload($item->color);
            $sizeStr = $variant['size'] ?? ($variant['size_val'] ?? '');
            $colorStr = $variant['color'] ?? ($variant['color_val'] ?? '');
            $variantName = $variant['name'] ?? '';
            $variantBarcode = $variant['barcode'] ?? ($product->barcode_path ?? '');
            $variantLabel = trim(($variantName ? "$variantName " : '') . ($sizeStr || $colorStr ? "($sizeStr - $colorStr)" : ''));

            $items[] = [
                'sale_item_id' => $item->id,
                'product_id' => $item->product_id,
                'is_manual' => (bool)$item->is_manual,
                'product_name' => $item->product_name ?? ($product ? ($product->item_name ?? $product->product_name ?? 'Unknown') : 'Unknown'),
                'product_code' => $product ? ($product->item_code ?? '') : '',
                'brand' => ($product && $product->brand) ? ($product->brand->name ?? '') : '',
                'color' => $item->color,
                'variant_label' => $variantLabel,
                'barcode' => $variantBarcode,
                'sold_total_pieces' => $soldPieces,
                'already_returned' => $alreadyReturned,
                'remaining_returnable' => $remaining,
                'price' => $ratePerPiece,
                'discount_per_piece' => $discPerPiece,
                'line_total_original' => $lineNet,
                'is_returnable' => ($remaining > 0),
            ];
        }

        $customer = $sale->customer_relation;
        $isWalkin = empty($sale->customer_id) || ($customer && ($customer->customer_type === 'Walking Customer' || $customer->customer_id === 'CUST-WALK'));

        return response()->json([
            'status' => true,
            'sale' => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'customer_id' => $isWalkin ? 'walkin' : $sale->customer_id,
                'is_walkin' => $isWalkin,
                'customer_name' => $customer->customer_name ?? $sale->walkin_name ?? 'Walk-in Customer',
                'customer_balance' => (float)($customer->previous_balance ?? 0),
                'warehouse_id' => $sale->items->first()->warehouse_id ?? 1,
                'date' => $sale->created_at ? $sale->created_at->format('d/m/Y') : '',
                'total_net' => (float)$sale->total_net,
                'previously_returned' => $totalPreviouslyReturnedAmt,
            ],
            'items' => $items,
        ]);
    }

    /**
     * Process and store a Suit Exchange transaction atomically
     */
    public function store(Request $request)
    {
        $formToken = $request->input('form_token');
        if ($formToken) {
            if (!Cache::add('ex_submit_' . $formToken, true, 120)) {
                return redirect()->route('sale.exchange.index')->with('warning', 'Duplicate exchange submission prevented.');
            }
        }

        $exchangeType = $request->input('exchange_type');
        if (!in_array($exchangeType, ['direct', 'invoice'], true)) {
            $exchangeType = $request->filled('original_sale_id') ? 'invoice' : 'direct';
        }

        $validated = $request->validate([
            'exchange_type' => 'nullable|in:direct,invoice',
            'original_sale_id' => $exchangeType === 'invoice' ? 'required|exists:sales,id' : 'nullable|exists:sales,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'exchange_date' => 'required|date',
            'ret_product_id' => 'required|array',
            'ret_product_id.*' => $exchangeType === 'direct' ? 'required|exists:products,id' : 'nullable',
            'ret_qty' => 'required|array',
            'ret_price' => 'required|array',
            'ret_price.*' => 'required|numeric|min:0',
            'ret_disc' => 'nullable|array',
            'ret_color' => 'nullable|array',
            'ret_condition' => 'nullable|array',
            'ret_reason' => 'nullable|array',
            'rep_product_id' => 'required|array',
            'rep_product_id.*' => 'required|exists:products,id',
            'rep_qty' => 'required|array',
            'rep_qty.*' => 'required|numeric|min:0.01',
            'rep_price' => 'required|array',
            'rep_price.*' => 'required|numeric|min:0',
            'rep_disc' => 'nullable|array',
            'rep_color' => 'nullable|array',
            'extra_discount' => 'nullable|numeric|min:0',
            'settlement_type' => 'nullable|string|max:50',
            'payment_account_id' => 'nullable|exists:accounts,id',
            'paid_amount' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string|max:1000',
        ]);

        // Ensure at least one suit is being returned
        $hasReturnItems = false;
        foreach ($request->ret_qty as $qty) {
            if ((float)$qty > 0) {
                $hasReturnItems = true;
                break;
            }
        }
        if (!$hasReturnItems) {
            return back()->withInput()->with('error', 'Please enter return quantity (> 0) for at least one returned product.');
        }

        // Ensure at least one replacement suit is selected
        $hasReplacementItems = false;
        foreach ($request->rep_qty as $qty) {
            if ((float)$qty > 0) {
                $hasReplacementItems = true;
                break;
            }
        }
        if (!$hasReplacementItems) {
            return back()->withInput()->with('error', 'Please select at least one replacement product with quantity > 0.');
        }

        DB::beginTransaction();

        try {
            $origSale = ($exchangeType === 'invoice' && !empty($validated['original_sale_id']))
                ? Sale::with(['items', 'customer_relation'])->lockForUpdate()->findOrFail($validated['original_sale_id'])
                : null;
            $warehouseId = (int)$validated['warehouse_id'];
            $exchangeDate = $validated['exchange_date'];
            $now = Carbon::now();

            // Resolve Customer (Walk-in vs Registered)
            $rawCustId = $request->input('customer_id');
            if ($rawCustId === 'all' || empty($rawCustId)) {
                $rawCustId = $origSale ? ($origSale->customer_id ?: 'walkin') : 'walkin';
            }
            $isWalkin = ($rawCustId === 'walkin' || $rawCustId === 'walk-in' || empty($rawCustId));
            $customer = (!$isWalkin) ? Customer::lockForUpdate()->find($rawCustId) : null;
            if (!$isWalkin && !$customer) {
                throw ValidationException::withMessages(['customer_id' => 'Please select Walk-in Customer or a valid Registered Customer.']);
            }
            if ($customer && ($customer->customer_type === 'Walking Customer' || $customer->customer_id === 'CUST-WALK')) {
                $isWalkin = true;
                $customer = null;
            }
            $customerId = $customer ? $customer->id : null;

            // Validate remaining returnable quantity ONLY when exchanging against an original invoice
            if ($origSale) {
                $pastReturns = SaleReturn::where('sale_id', $origSale->id)->with('items')->get();
                $returnedQtyMap = [];
                foreach ($pastReturns as $sr) {
                    foreach ($sr->items as $srItem) {
                        $key = ($srItem->product_id ?? 'm') . '_' . ($srItem->color ?? '');
                        $returnedQtyMap[$key] = ($returnedQtyMap[$key] ?? 0) + (float)$srItem->qty;
                    }
                }

                foreach ($request->ret_product_id as $idx => $rPid) {
                    $rQty = (float)($request->ret_qty[$idx] ?? 0);
                    if ($rQty <= 0) continue;

                    $rSaleItemId = $request->ret_sale_item_id[$idx] ?? null;
                    $rColor = $request->ret_color[$idx] ?? null;
                    $key = ($rPid ?: 'm') . '_' . ($rColor ?? '');
                    $alreadyReturned = (float)($returnedQtyMap[$key] ?? 0);

                    if ($rSaleItemId && ($matchedOrigItem = $origSale->items->where('id', $rSaleItemId)->first())) {
                        $soldPieces = (float)($matchedOrigItem->total_pieces > 0 ? $matchedOrigItem->total_pieces : $matchedOrigItem->qty);
                    } else {
                        $soldPieces = (float)SaleItem::where('sale_id', $origSale->id)
                            ->when($rPid, fn($q) => $q->where('product_id', $rPid))
                            ->when($rColor, fn($q) => $q->where('color', $rColor))
                            ->sum('total_pieces');

                        if ($soldPieces <= 0) {
                            $soldPieces = (float)SaleItem::where('sale_id', $origSale->id)
                                ->when($rPid, fn($q) => $q->where('product_id', $rPid))
                                ->sum('qty');
                        }
                    }

                    $maxAllowed = max(0, $soldPieces - $alreadyReturned);
                    if ($rQty > $maxAllowed + 0.0001) {
                        $prod = $rPid ? Product::find($rPid) : null;
                        $prodName = $prod ? ($prod->item_name ?? 'Suit') : 'Item';
                        throw new \Exception("Return quantity ({$rQty}) exceeds remaining returnable quantity ({$maxAllowed}) for '{$prodName}'.");
                    }
                    $returnedQtyMap[$key] = $alreadyReturned + $rQty;
                }
            }

            // Generate Exchange Number, Return Invoice Number, Replacement Sale Invoice Number
            $lastExId = SaleExchange::max('id') ?? 0;
            do {
                $lastExId++;
                $exchangeNo = 'EX-' . str_pad($lastExId, 4, '0', STR_PAD_LEFT);
            } while (SaleExchange::where('exchange_no', $exchangeNo)->exists());

            $lastRetId = SaleReturn::max('id') ?? 0;
            do {
                $lastRetId++;
                $nextReturnInvoice = 'SR-' . str_pad($lastRetId, 4, '0', STR_PAD_LEFT);
            } while (SaleReturn::where('return_invoice', $nextReturnInvoice)->exists());

            $newSaleInvoiceNo = Sale::generateInvoiceNo();
            while (Sale::where('invoice_no', $newSaleInvoiceNo)->exists()) {
                $newSaleInvoiceNo = Sale::generateInvoiceNo();
            }

            $origInvLabel = $origSale ? "Orig Inv #{$origSale->invoice_no}" : "Direct Exchange";

            // ------------------------------------------------------------------
            // STEP 1: Process Returned Product(s) -> SaleReturn + Good/Damaged Stock
            // ------------------------------------------------------------------
            $saleReturn = SaleReturn::create([
                'sale_id' => $origSale ? $origSale->id : null,
                'return_type' => 'exchange',
                'return_invoice' => $nextReturnInvoice,
                'customer_id' => $customerId,
                'warehouse_id' => $warehouseId,
                'return_date' => $exchangeDate,
                'refund_type' => 'exchange',
                'return_reason' => ($origSale ? 'Suit Exchange #' : 'Direct Exchange #') . $exchangeNo,
                'remarks' => "Exchange #{$exchangeNo} ({$origInvLabel} -> New Inv #{$newSaleInvoiceNo})",
                'status' => 'posted',
            ]);

            $returnGross = 0;
            $returnItemDiscTotal = 0;
            $returnNetTotal = 0;
            $stockMovements = [];

            foreach ($request->ret_product_id as $idx => $rPid) {
                $rQty = (float)($request->ret_qty[$idx] ?? 0);
                if ($rQty <= 0) continue;

                $rPrice = (float)($request->ret_price[$idx] ?? 0);
                $rDisc = (float)($request->ret_disc[$idx] ?? 0);
                $rCondition = ($request->ret_condition[$idx] ?? 'good') === 'damaged' ? 'damaged' : 'good';
                $rReason = $request->ret_reason[$idx] ?? 'Suit Exchange';
                $rColor = $request->ret_color[$idx] ?? null;

                $rProduct = $rPid ? Product::lockForUpdate()->find($rPid) : null;
                $ppb = (int)($rProduct && $rProduct->pieces_per_box > 0 ? $rProduct->pieces_per_box : 1);

                $lineGross = round($rQty * $rPrice, 2);
                $lineNet = max(0, round($lineGross - $rDisc, 2));

                SaleReturnItem::create([
                    'sale_return_id' => $saleReturn->id,
                    'product_id' => $rPid ?: null,
                    'is_manual' => $rPid ? 0 : 1,
                    'product_name' => $rProduct ? ($rProduct->item_name ?? $rProduct->product_name) : ($request->ret_product_name[$idx] ?? 'Suit'),
                    'color' => $rColor,
                    'warehouse_id' => $warehouseId,
                    'qty' => $rQty,
                    'boxes' => $rQty / $ppb,
                    'loose_pieces' => $rQty % $ppb,
                    'price' => $rPrice,
                    'item_discount' => $rDisc,
                    'unit' => 'pc',
                    'line_total' => $lineNet,
                    'return_reason' => $rReason,
                    'stock_condition' => $rCondition,
                ]);

                $variantInfo = $this->decodeVariantPayload($rColor);
                $varNote = $this->formatVariantNote($variantInfo);
                $whNote = "Warehouse #{$warehouseId}";

                if ($rProduct) {
                    if ($rCondition === 'good') {
                        $this->adjustWarehouseAndVariantStock($rProduct, $warehouseId, $rQty, 'in', $rColor, $variantInfo);

                        $stockMovements[] = [
                            'product_id' => $rProduct->id,
                            'type' => 'in',
                            'qty' => $rQty,
                            'ref_type' => 'SALE_RETURN',
                            'ref_id' => $saleReturn->id,
                            'note' => "Suit Exchange Return #{$exchangeNo} (Good Stock) | {$whNote}{$varNote}",
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    } else {
                        // Damaged return does not increase salable inventory
                        $stockMovements[] = [
                            'product_id' => $rProduct->id,
                            'type' => 'adjustment',
                            'qty' => 0,
                            'ref_type' => 'SALE_RETURN_DAMAGED',
                            'ref_id' => $saleReturn->id,
                            'note' => "Suit Exchange Return #{$exchangeNo} (Damaged Stock: {$rQty} pcs - Not Restocked) | {$whNote}{$varNote}",
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                $returnGross += $lineGross;
                $returnItemDiscTotal += $rDisc;
                $returnNetTotal += $lineNet;
            }

            $saleReturn->update([
                'bill_amount' => $returnGross,
                'item_discount' => $returnItemDiscTotal,
                'extra_discount' => 0,
                'net_amount' => $returnNetTotal,
                'paid' => 0,
                'balance' => 0,
            ]);

            // Update Original Sale Status if 100% of original pieces are now returned
            if ($origSale) {
                $origSoldTotal = (float)$origSale->items->sum('total_pieces');
                $origReturnedTotal = (float)SaleReturnItem::join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                    ->where('sale_returns.sale_id', $origSale->id)
                    ->sum('sale_return_items.qty');
                if ($origSoldTotal > 0 && $origReturnedTotal >= $origSoldTotal - 0.0001) {
                    $origSale->update(['sale_status' => 'returned']);
                }
            }

            // ------------------------------------------------------------------
            // STEP 2: Process Replacement Product(s) -> New Sale + Stock Out
            // ------------------------------------------------------------------
            $replacementSale = Sale::create([
                'customer_id' => $customerId,
                'user_id' => auth()->id() ?? 1,
                'walkin_name' => $isWalkin ? (($origSale && $origSale->walkin_name) ? $origSale->walkin_name : 'Walk-in Customer') : null,
                'reference' => $origSale ? ('Exchange for ' . $origSale->invoice_no) : ('Direct Exchange #' . $exchangeNo),
                'sale_status' => 'posted',
                'is_booking' => 0,
                'invoice_no' => $newSaleInvoiceNo,
                'total_bill_amount' => 0,
                'total_extradiscount' => 0,
                'total_net' => 0,
                'total_items' => 0,
                'cash' => 0,
                'card' => 0,
                'change' => 0,
                'paid_amount' => 0,
                'due_amount' => 0,
                'payment_status' => 'paid',
            ]);

            $repGrossTotal = 0;
            $repItemDiscTotal = 0;
            $repQtyTotal = 0;

            foreach ($request->rep_product_id as $idx => $repPid) {
                $repQty = (float)($request->rep_qty[$idx] ?? 0);
                if ($repQty <= 0) continue;

                $repPrice = (float)($request->rep_price[$idx] ?? 0);
                $repDisc = (float)($request->rep_disc[$idx] ?? 0);
                $repColor = $request->rep_color[$idx] ?? null;

                $repProduct = Product::lockForUpdate()->findOrFail($repPid);
                $ppb = (int)($repProduct->pieces_per_box > 0 ? $repProduct->pieces_per_box : 1);
                $variantInfo = $this->decodeVariantPayload($repColor);

                // Validate stock availability in target warehouse & variant
                $whStock = WarehouseStock::where('warehouse_id', $warehouseId)
                    ->where('product_id', $repProduct->id)
                    ->lockForUpdate()
                    ->first();
                $whAvailable = $whStock ? (float)$whStock->total_pieces : 0;
                if ($whAvailable + 0.0001 < $repQty) {
                    throw new \Exception("Insufficient warehouse stock for '{$repProduct->item_name}'. Available: {$whAvailable} Pcs, Required: {$repQty} Pcs.");
                }

                // If product uses variants and this variant was selected, verify live variant stock too
                if (!empty($repProduct->color)) {
                    $parsedVariants = is_string($repProduct->color) ? json_decode($repProduct->color, true) : $repProduct->color;
                    if (is_array($parsedVariants) && count($parsedVariants) > 0 && isset($parsedVariants[0]['name']) && !empty($variantInfo)) {
                        $variantStocks = $this->calculateProductVariantStocks($repProduct, $parsedVariants, $warehouseId);
                        foreach ($parsedVariants as $vIdx => $pv) {
                            if ($this->matchVariantToItemColor($pv, $repColor, $variantInfo)) {
                                $vAvail = (float)($variantStocks[$vIdx] ?? 0);
                                if ($vAvail + 0.0001 < $repQty) {
                                    $vLabel = trim(($pv['name'] ?? '') . ' (' . ($pv['size'] ?? '-') . ' - ' . ($pv['color'] ?? '-') . ')');
                                    throw new \Exception("Insufficient stock for variant '{$vLabel}'. Available: {$vAvail} Pcs, Required: {$repQty} Pcs.");
                                }
                                break;
                            }
                        }
                    }
                }

                $lineGross = round($repQty * $repPrice, 2);
                $lineNet = max(0, round($lineGross - $repDisc, 2));
                $discPct = $lineGross > 0 ? round(($repDisc / $lineGross) * 100, 2) : 0;

                SaleItem::create([
                    'sale_id' => $replacementSale->id,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $repProduct->id,
                    'product_name' => $repProduct->item_name ?? $repProduct->product_name,
                    'brand_id' => $repProduct->brand_id,
                    'category_id' => $repProduct->category_id,
                    'sub_category_id' => $repProduct->sub_category_id,
                    'unit_id' => $repProduct->unit_id,
                    'size_mode' => $repProduct->size_mode,
                    'color' => $repColor,
                    'qty' => $repQty / $ppb,
                    'total_pieces' => $repQty,
                    'loose_pieces' => $repQty % $ppb,
                    'price' => $repPrice,
                    'price_per_piece' => $repPrice,
                    'discount_percent' => $discPct,
                    'discount_amount' => $repDisc,
                    'total' => $lineNet,
                ]);

                // Deduct stock from WarehouseStock & matching variant
                $this->adjustWarehouseAndVariantStock($repProduct, $warehouseId, $repQty, 'out', $repColor, $variantInfo);

                $varNote = $this->formatVariantNote($variantInfo);
                $stockMovements[] = [
                    'product_id' => $repProduct->id,
                    'type' => 'out',
                    'qty' => -$repQty,
                    'ref_type' => 'sale',
                    'ref_id' => $replacementSale->id,
                    'note' => "Suit Exchange Out #{$exchangeNo} (New Inv #{$newSaleInvoiceNo}) | Warehouse #{$warehouseId}{$varNote}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $repGrossTotal += $lineNet;
                $repItemDiscTotal += $repDisc;
                $repQtyTotal += $repQty;
            }

            if (!empty($stockMovements)) {
                DB::table('stock_movements')->insert($stockMovements);
            }

            $extraDiscount = (float)($request->input('extra_discount', 0));
            $replacementNetTotal = max(0, round($repGrossTotal - $extraDiscount, 2));

            // ------------------------------------------------------------------
            // STEP 3: Price Difference Settlement & ERP Accounting
            // ------------------------------------------------------------------
            $difference = round($replacementNetTotal - $returnNetTotal, 2);
            $settlementType = $request->input('settlement_type', '');

            $balanceService = app(BalanceService::class);
            $voucherService = app(VoucherService::class);
            $arAccountId = $balanceService->getAccountsReceivableId();
            $salesRevenueId = $balanceService->getSalesRevenueId();
            $cashAccountId = $balanceService->getCashAccountId();

            $selectedAccId = $request->input('payment_account_id')
                ? (int)$request->input('payment_account_id')
                : null;

            $paidAmount = 0;
            $cashTendered = 0;
            $changeAmount = 0;
            $refundAmount = 0;
            $creditAmount = 0;
            $saleDueAmount = 0;
            $salePaymentStatus = 'paid';

            if ($difference > 0.009) {
                // Case A: Replacement product costs more -> Customer pays extra ($difference)
                $extraPayable = $difference;
                $rawPaid = $request->input('paid_amount');

                if ($isWalkin) {
                    if ($settlementType === 'extra_credit') {
                        throw ValidationException::withMessages([
                            'settlement_type' => 'Walk-in customers cannot leave an exchange balance unpaid or on credit. Full Cash or Bank payment is required.',
                        ]);
                    }
                    $settlementType = ($settlementType === 'extra_bank') ? 'extra_bank' : 'extra_cash';
                    if (empty($selectedAccId)) {
                        throw ValidationException::withMessages([
                            'payment_account_id' => 'Please select a Cash or Bank account to collect the extra payment of Rs. ' . number_format($extraPayable, 2) . '.',
                        ]);
                    }
                    if ($rawPaid === null || $rawPaid === '' || (float)$rawPaid + 0.009 < $extraPayable) {
                        $entered = (float)($rawPaid ?? 0);
                        throw ValidationException::withMessages([
                            'paid_amount' => 'Walk-in customer must pay the full extra amount (Rs. ' . number_format($extraPayable, 2) . '). Received: Rs. ' . number_format($entered, 2) . '.',
                        ]);
                    }
                    $cashTendered = round((float)$rawPaid, 2);
                    $paidAmount = $extraPayable;
                    $changeAmount = max(0, round($cashTendered - $extraPayable, 2));
                } else {
                    if (!in_array($settlementType, ['extra_cash', 'extra_bank', 'extra_credit'], true)) {
                        $settlementType = 'extra_cash';
                    }
                    if ($settlementType === 'extra_credit') {
                        $inputPaid = (float)($rawPaid ?? 0);
                        $paidAmount = min($extraPayable, max(0, round($inputPaid, 2)));
                        $cashTendered = $paidAmount;
                        if ($paidAmount > 0 && empty($selectedAccId)) {
                            throw ValidationException::withMessages([
                                'payment_account_id' => 'Please select a Cash or Bank account for the partial payment received.',
                            ]);
                        }
                    } else {
                        if (empty($selectedAccId)) {
                            throw ValidationException::withMessages([
                                'payment_account_id' => 'Please select a Cash or Bank account to receive extra payment.',
                            ]);
                        }
                        if ($rawPaid !== null && $rawPaid !== '' && (float)$rawPaid + 0.009 < $extraPayable) {
                            throw ValidationException::withMessages([
                                'paid_amount' => 'Full Cash/Bank payment (Rs. ' . number_format($extraPayable, 2) . ') is required, or select Customer Ledger / Partial Payment.',
                            ]);
                        }
                        $cashTendered = ($rawPaid !== null && $rawPaid !== '') ? round((float)$rawPaid, 2) : $extraPayable;
                        $paidAmount = $extraPayable;
                        $changeAmount = max(0, round($cashTendered - $extraPayable, 2));
                    }
                }
                $saleDueAmount = max(0, round($extraPayable - $paidAmount, 2));
                $creditAmount = $saleDueAmount;
                $salePaymentStatus = $saleDueAmount > 0 ? ($paidAmount > 0 ? 'partial' : 'unpaid') : 'paid';

                $payAccId = $selectedAccId ?: ($settlementType === 'extra_bank' ? $this->resolveBankAccountId($cashAccountId) : $cashAccountId);
                if ($paidAmount > 0) {
                    $selectedAccId = $payAccId;
                } else {
                    $selectedAccId = null;
                }

                if ($isWalkin) {
                    // Direct Receipt Voucher: Dr Cash/Bank, Cr Sales Revenue
                    $voucherService->createVoucher([
                        'voucher_type' => VoucherMaster::TYPE_RECEIPT,
                        'date' => $exchangeDate,
                        'status' => VoucherMaster::STATUS_POSTED,
                        'party_type' => null,
                        'party_id' => null,
                        'payment_from' => 'Walk-in',
                        'remarks' => "Extra Payment Received for Walk-in Exchange #{$exchangeNo} ({$origInvLabel})",
                    ], [
                        [
                            'account_id' => $payAccId,
                            'debit' => $paidAmount,
                            'credit' => 0,
                            'narration' => "Exchange Extra Payment #{$exchangeNo}",
                        ],
                        [
                            'account_id' => $salesRevenueId,
                            'debit' => 0,
                            'credit' => $paidAmount,
                            'narration' => "Net Exchange Revenue #{$exchangeNo}",
                        ],
                    ], auth()->id());
                } else {
                    // 1. Journal Voucher for Net Price Increase: Dr AR, Cr Sales Revenue
                    $voucherService->createVoucher([
                        'voucher_type' => VoucherMaster::TYPE_JOURNAL,
                        'date' => $exchangeDate,
                        'status' => VoucherMaster::STATUS_POSTED,
                        'party_type' => Customer::class,
                        'party_id' => $customer->id,
                        'remarks' => "Price Difference Receivable for Exchange #{$exchangeNo} ({$origInvLabel})",
                    ], [
                        [
                            'account_id' => $arAccountId,
                            'debit' => $extraPayable,
                            'credit' => 0,
                            'narration' => "Exchange Difference #{$exchangeNo}",
                        ],
                        [
                            'account_id' => $salesRevenueId,
                            'debit' => 0,
                            'credit' => $extraPayable,
                            'narration' => "Exchange Extra Sale Value #{$exchangeNo}",
                        ],
                    ], auth()->id());

                    $prevBal = $this->getCustomerLatestBalance($customer);
                    $balAfterInv = $prevBal + $extraPayable;

                    CustomerLedger::create([
                        'customer_id' => $customer->id,
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'description' => "Exchange #{$exchangeNo}: Extra Payable ({$origInvLabel} -> New Inv #{$newSaleInvoiceNo})",
                        'previous_balance' => $prevBal,
                        'closing_balance' => $balAfterInv,
                        'opening_balance' => 0,
                    ]);

                    $finalBal = $balAfterInv;

                    // 2. Receipt Voucher if customer paid extra right now
                    if ($paidAmount > 0) {
                        $voucherService->createVoucher([
                            'voucher_type' => VoucherMaster::TYPE_RECEIPT,
                            'date' => $exchangeDate,
                            'status' => VoucherMaster::STATUS_POSTED,
                            'party_type' => Customer::class,
                            'party_id' => $customer->id,
                            'remarks' => "Extra Payment Received for Exchange #{$exchangeNo}",
                        ], [
                            [
                                'account_id' => $payAccId,
                                'debit' => $paidAmount,
                                'credit' => 0,
                                'narration' => "Cash/Bank received for Exchange #{$exchangeNo}",
                            ],
                            [
                                'account_id' => $arAccountId,
                                'debit' => 0,
                                'credit' => $paidAmount,
                                'narration' => "Payment received against Exchange #{$exchangeNo}",
                            ],
                        ], auth()->id());

                        $finalBal = $balAfterInv - $paidAmount;
                        CustomerLedger::create([
                            'customer_id' => $customer->id,
                            'admin_or_user_id' => auth()->id() ?? 1,
                            'description' => "Payment Received for Exchange #{$exchangeNo}",
                            'previous_balance' => $balAfterInv,
                            'closing_balance' => $finalBal,
                            'opening_balance' => 0,
                        ]);
                    }

                    $customer->previous_balance = $finalBal;
                    $customer->save();
                }
            } elseif ($difference < -0.009) {
                // Case B: Returned product costs more -> Store must refund ($dueBack) at the moment (or credit registered customer)
                $dueBack = abs($difference);
                if ($isWalkin) {
                    if ($settlementType === 'customer_credit') {
                        throw ValidationException::withMessages([
                            'settlement_type' => 'Walk-in customers cannot hold store credit. Please refund via Cash or Bank at the moment.',
                        ]);
                    }
                    $settlementType = ($settlementType === 'bank_refund') ? 'bank_refund' : 'cash_refund';
                    if (empty($selectedAccId)) {
                        throw ValidationException::withMessages([
                            'payment_account_id' => 'Please select a Cash or Bank account to pay the instant refund of Rs. ' . number_format($dueBack, 2) . '.',
                        ]);
                    }
                } else {
                    if (!in_array($settlementType, ['cash_refund', 'bank_refund', 'customer_credit'], true)) {
                        $settlementType = 'customer_credit';
                    }
                    if ($settlementType !== 'customer_credit' && empty($selectedAccId)) {
                        throw ValidationException::withMessages([
                            'payment_account_id' => 'Please select a Cash or Bank account to pay the refund.',
                        ]);
                    }
                }

                if ($settlementType === 'cash_refund' || $settlementType === 'bank_refund') {
                    $refundAmount = $dueBack;
                    $creditAmount = 0;
                    $payAccId = $selectedAccId ?: ($settlementType === 'bank_refund' ? $this->resolveBankAccountId($cashAccountId) : $cashAccountId);
                    $selectedAccId = $payAccId;
                } else {
                    $refundAmount = 0;
                    $creditAmount = $dueBack;
                    $selectedAccId = null;
                }

                if ($isWalkin) {
                    // Payment Voucher (Money Out): Dr Sales Revenue, Cr Cash/Bank
                    $voucherService->createVoucher([
                        'voucher_type' => VoucherMaster::TYPE_PAYMENT,
                        'date' => $exchangeDate,
                        'status' => VoucherMaster::STATUS_POSTED,
                        'party_type' => null,
                        'party_id' => null,
                        'payment_from' => 'Walk-in',
                        'remarks' => "Refund Paid for Walk-in Exchange #{$exchangeNo} ({$origInvLabel})",
                    ], [
                        [
                            'account_id' => $salesRevenueId,
                            'debit' => $dueBack,
                            'credit' => 0,
                            'narration' => "Exchange Price Reduction Refund #{$exchangeNo}",
                        ],
                        [
                            'account_id' => $selectedAccId,
                            'debit' => 0,
                            'credit' => $dueBack,
                            'narration' => "Refund paid for Walk-in Exchange #{$exchangeNo}",
                        ],
                    ], auth()->id());

                    $saleReturn->update(['paid' => $refundAmount, 'balance' => 0, 'refund_type' => ($settlementType === 'bank_refund' ? 'bank' : 'cash')]);
                } else {
                    // 1. Journal Credit Note: Dr Sales Revenue, Cr Accounts Receivable
                    $voucherService->createVoucher([
                        'voucher_type' => VoucherMaster::TYPE_JOURNAL,
                        'date' => $exchangeDate,
                        'status' => VoucherMaster::STATUS_POSTED,
                        'party_type' => Customer::class,
                        'party_id' => $customer->id,
                        'remarks' => "Credit Note for Exchange #{$exchangeNo} (Lower Price Replacement)",
                    ], [
                        [
                            'account_id' => $salesRevenueId,
                            'debit' => $dueBack,
                            'credit' => 0,
                            'narration' => "Exchange Price Difference Credit #{$exchangeNo}",
                        ],
                        [
                            'account_id' => $arAccountId,
                            'debit' => 0,
                            'credit' => $dueBack,
                            'narration' => "Customer Credit for Exchange #{$exchangeNo}",
                        ],
                    ], auth()->id());

                    $prevBal = $this->getCustomerLatestBalance($customer);
                    $balAfterCredit = $prevBal - $dueBack;

                    CustomerLedger::create([
                        'customer_id' => $customer->id,
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'description' => "Credit Note for Exchange #{$exchangeNo} ({$origInvLabel} -> New Inv #{$newSaleInvoiceNo})",
                        'previous_balance' => $prevBal,
                        'closing_balance' => $balAfterCredit,
                        'opening_balance' => 0,
                    ]);

                    $finalBal = $balAfterCredit;

                    if ($refundAmount > 0) {
                        // 2. Payment Voucher (Refund Paid Out): Dr AR, Cr Cash/Bank
                        $voucherService->createVoucher([
                            'voucher_type' => VoucherMaster::TYPE_PAYMENT,
                            'date' => $exchangeDate,
                            'status' => VoucherMaster::STATUS_POSTED,
                            'party_type' => Customer::class,
                            'party_id' => $customer->id,
                            'remarks' => "Refund Paid for Exchange #{$exchangeNo}",
                        ], [
                            [
                                'account_id' => $arAccountId,
                                'debit' => $refundAmount,
                                'credit' => 0,
                                'narration' => "Exchange Refund to Customer #{$exchangeNo}",
                            ],
                            [
                                'account_id' => $selectedAccId,
                                'debit' => 0,
                                'credit' => $refundAmount,
                                'narration' => "Cash/Bank refund for Exchange #{$exchangeNo}",
                            ],
                        ], auth()->id());

                        $finalBal = $balAfterCredit + $refundAmount;
                        CustomerLedger::create([
                            'customer_id' => $customer->id,
                            'admin_or_user_id' => auth()->id() ?? 1,
                            'description' => "Refund Paid for Exchange #{$exchangeNo}",
                            'previous_balance' => $balAfterCredit,
                            'closing_balance' => $finalBal,
                            'opening_balance' => 0,
                        ]);

                        CustomerPayment::create([
                            'customer_id' => $customer->id,
                            'admin_or_user_id' => auth()->id() ?? 1,
                            'payment_date' => $exchangeDate,
                            'payment_method' => $settlementType === 'bank_refund' ? 'Bank' : 'Cash',
                            'amount' => $refundAmount,
                            'note' => "Refund Paid for POS Exchange #{$newSaleInvoiceNo}",
                        ]);

                        $saleReturn->update(['paid' => $refundAmount, 'balance' => 0, 'refund_type' => ($settlementType === 'bank_refund' ? 'bank' : 'cash')]);
                    } else {
                        $saleReturn->update(['paid' => 0, 'balance' => $creditAmount, 'refund_type' => 'ledger']);
                    }

                    $customer->previous_balance = $finalBal;
                    $customer->save();
                }
            } else {
                // Case C: Equal Value Exchange ($difference == 0)
                $settlementType = 'even_exchange';
                $selectedAccId = null;
            }

            // Finalize Replacement Sale Header totals
            $replacementSale->update([
                'total_bill_amount' => $repGrossTotal,
                'total_extradiscount' => $extraDiscount,
                'total_net' => $replacementNetTotal,
                'total_items' => $repQtyTotal,
                'cash' => $cashTendered > 0 ? $cashTendered : $paidAmount,
                'change' => $changeAmount,
                'paid_amount' => $paidAmount,
                'due_amount' => $saleDueAmount,
                'payment_status' => $salePaymentStatus,
            ]);

            // Create Master Exchange Record
            $exchange = SaleExchange::create([
                'exchange_no' => $exchangeNo,
                'exchange_date' => $exchangeDate,
                'exchange_type' => $exchangeType,
                'original_sale_id' => $origSale ? $origSale->id : null,
                'sale_return_id' => $saleReturn->id,
                'replacement_sale_id' => $replacementSale->id,
                'customer_id' => $customerId,
                'warehouse_id' => $warehouseId,
                'return_total' => $returnNetTotal,
                'replacement_total' => $replacementNetTotal,
                'difference_amount' => $difference,
                'settlement_type' => $settlementType,
                'payment_account_id' => $selectedAccId,
                'paid_amount' => $paidAmount,
                'refund_amount' => $refundAmount,
                'credit_amount' => $creditAmount,
                'remarks' => $request->input('remarks'),
                'created_by' => auth()->id(),
            ]);

            DB::commit();

            if ($request->input('action') === 'save_and_print') {
                return redirect()->route('sale.exchange.print', $exchange->id);
            }

            return redirect()->route('sale.exchange.index')->with('success', "Exchange #{$exchangeNo} completed successfully.");
        } catch (ValidationException $ve) {
            DB::rollBack();
            if ($formToken) {
                Cache::forget('ex_submit_' . $formToken);
            }
            throw $ve;
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($formToken) {
                Cache::forget('ex_submit_' . $formToken);
            }
            return back()->withInput()->with('error', 'Error processing Exchange: ' . $e->getMessage());
        }
    }

    /**
     * Show Suit Exchange Details
     */
    public function show($id)
    {
        $exchange = SaleExchange::with([
            'customer',
            'originalSale',
            'saleReturn.items.product',
            'replacementSale.items.product',
            'warehouse',
            'paymentAccount',
            'creator',
        ])->findOrFail($id);

        return view('admin_panel.sale.sale_exchange.show', compact('exchange'));
    }

    /**
     * Printable Suit Exchange Voucher
     */
    public function printVoucher($id)
    {
        $exchange = SaleExchange::with([
            'customer',
            'originalSale',
            'saleReturn.items.product.brand',
            'replacementSale.items.product.brand',
            'warehouse',
            'paymentAccount',
        ])->findOrFail($id);

        return view('admin_panel.sale.sale_exchange.print', compact('exchange'));
    }

    /**
     * Resolve user-permitted warehouses and default warehouse ID
     */
    private function resolveUserWarehouses(): array
    {
        $user = auth()->user();
        $canViewAllWarehouses = $user && (
            $user->email === 'admin@admin.com' ||
            $user->hasRole('Super Admin') ||
            $user->hasRole('Admin') ||
            $user->can('warehouse.view') ||
            $user->can('warehouse.stock.view')
        );

        $warehousesQuery = Warehouse::query();
        if ($user && !empty($user->branch_id)) {
            $warehousesQuery->where('branch_id', $user->branch_id);
        }
        if (!$canViewAllWarehouses && $user && !empty($user->warehouse_id)) {
            $warehousesQuery->where('id', $user->warehouse_id);
        }
        $warehouses = $warehousesQuery->orderBy('id')->get();

        $defaultWarehouseId = null;
        if ($user && !empty($user->warehouse_id) && $warehouses->contains('id', $user->warehouse_id)) {
            $defaultWarehouseId = (int)$user->warehouse_id;
        }
        if (!$defaultWarehouseId) {
            $cfgWh = Setting::where('key', 'default_warehouse_id')->value('value')
                ?? SystemSetting::where('key', 'default_warehouse_id')->value('value');
            if ($cfgWh && $warehouses->contains('id', (int)$cfgWh)) {
                $defaultWarehouseId = (int)$cfgWh;
            }
        }
        if (!$defaultWarehouseId && $warehouses->isNotEmpty()) {
            $defaultWarehouseId = $warehouses->first()->id;
        }

        return [$warehouses, $defaultWarehouseId ?: 1];
    }

    /**
     * Adjust WarehouseStock, exact Variant JSON stock, and Product total stock atomically
     */
    private function adjustWarehouseAndVariantStock(Product $product, int $warehouseId, float $qtyPieces, string $direction, ?string $rawColor, array $variantInfo): void
    {
        $ppb = (int)($product->pieces_per_box > 0 ? $product->pieces_per_box : 1);
        $delta = ($direction === 'in') ? $qtyPieces : -$qtyPieces;

        // 1. WarehouseStock
        $stock = WarehouseStock::where('warehouse_id', $warehouseId)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            $currentTotalPieces = (float)$stock->total_pieces;
            if ($currentTotalPieces == 0 && $stock->quantity > 0) {
                $currentTotalPieces = (float)$stock->quantity * $ppb;
            }
            $newTotalPieces = max(0, $currentTotalPieces + $delta);
            $stock->total_pieces = $newTotalPieces;
            $stock->quantity = $newTotalPieces / $ppb;
            $stock->save();
        } else {
            $newTotalPieces = max(0, $delta);
            WarehouseStock::create([
                'warehouse_id' => $warehouseId,
                'product_id' => $product->id,
                'total_pieces' => $newTotalPieces,
                'quantity' => $newTotalPieces / $ppb,
            ]);
        }

        // 2. Variant JSON stock in products.color
        if (!empty($product->color)) {
            $parsedVariants = is_string($product->color) ? json_decode($product->color, true) : $product->color;
            if (is_array($parsedVariants) && count($parsedVariants) > 0) {
                $variantUpdated = false;
                $unitName = $product->unit->name ?? 'Pcs';

                foreach ($parsedVariants as &$pv) {
                    if ($this->matchVariantToItemColor($pv, $rawColor, $variantInfo)) {
                        if (!isset($pv['orig_initial_stock'])) {
                            $pv['orig_initial_stock'] = $pv['stock'] ?? 0;
                        }
                        $vUnitName = $pv['unit'] ?? $unitName;
                        $isCartonMode = ($product->size_mode === 'by_cartons' || strtolower($vUnitName) === 'carton');
                        $vConv = (float)($pv['conv_factor'] ?? 0);
                        $effPpb = ($isCartonMode && $vConv > 1) ? $vConv : (($isCartonMode && $ppb > 1) ? $ppb : 1);

                        // Convert existing variant stock to pieces before adding delta
                        $rawStock = (string)($pv['stock'] ?? '0');
                        if ($isCartonMode && $effPpb > 1) {
                            if (strpos($rawStock, '.') !== false) {
                                $parts = explode('.', $rawStock);
                                $oldPieces = ((int)($parts[0] ?? 0) * $effPpb) + (int)($parts[1] ?? 0);
                            } else {
                                $oldPieces = (float)$rawStock * $effPpb;
                            }
                        } else {
                            $oldPieces = (float)$rawStock;
                        }

                        $newVariantPieces = max(0, $oldPieces + $delta);
                        if ($isCartonMode && $effPpb > 1) {
                            $cartons = (int)floor($newVariantPieces / $effPpb);
                            $loose = (int)($newVariantPieces % (int)$effPpb);
                            $stockDisplay = ($loose > 0) ? ($cartons . '.' . $loose) : (string)$cartons;
                        } else {
                            $stockDisplay = (string)$newVariantPieces;
                        }

                        $pv['stock'] = $stockDisplay;
                        $pv['available_stock'] = $stockDisplay;
                        $variantUpdated = true;
                        break;
                    }
                }
                unset($pv);

                if ($variantUpdated) {
                    $product->color = json_encode($parsedVariants);
                }
            }
        }

        // 3. Product Summary Columns
        $currentWhPieces = (float)WarehouseStock::where('product_id', $product->id)->sum('total_pieces');
        $product->total_stock_qty = $currentWhPieces;
        if ($product->size_mode === 'by_pieces') {
            $product->piece_quantity = (int)$currentWhPieces;
        } elseif ($product->size_mode === 'by_cartons' || $product->size_mode === 'by_size') {
            $product->boxes_quantity = (int)floor($currentWhPieces / $ppb);
            $product->loose_pieces = (int)($currentWhPieces % $ppb);
        }
        $product->save();
    }

    private function resolveBankAccountId(int $fallbackId): int
    {
        $bankAcc = Account::where('title', 'like', '%Bank%')->orWhere('account_code', 'BANK')->first();
        return $bankAcc ? $bankAcc->id : $fallbackId;
    }

    private function getCustomerLatestBalance(Customer $customer): float
    {
        $lastEntry = CustomerLedger::where('customer_id', $customer->id)->lockForUpdate()->latest('id')->first();
        return $lastEntry ? (float)$lastEntry->closing_balance : (float)($customer->previous_balance ?? 0);
    }

    private function decodeVariantPayload($rawColor): array
    {
        if (empty($rawColor)) {
            return [];
        }
        $b64 = base64_decode((string)$rawColor, true);
        if ($b64 !== false) {
            $json = json_decode($b64, true);
            if (is_array($json)) {
                return $json;
            }
        }
        $json = json_decode((string)$rawColor, true);
        return is_array($json) ? $json : [];
    }

    private function formatVariantNote(array $variantInfo): string
    {
        if (empty($variantInfo)) {
            return '';
        }
        $vN = $variantInfo['name'] ?? '';
        $vS = $variantInfo['size'] ?? ($variantInfo['size_val'] ?? '');
        $vC = $variantInfo['color'] ?? ($variantInfo['color_val'] ?? '');
        $desc = trim(($vN ? "$vN " : '') . ($vS || $vC ? "($vS | $vC)" : ''));
        return $desc ? " | Variant: {$desc}" : '';
    }

    private function calculateProductVariantStocks(Product $product, array $variants, $warehouseId = null): array
    {
        $salesQuery = DB::table('sale_items')->where('product_id', $product->id);
        if ($warehouseId) {
            $salesQuery->where('warehouse_id', $warehouseId);
        }
        $salesList = $salesQuery->select('total_pieces', 'color')->get();

        $returnsQuery = DB::table('sale_return_items as sri')
            ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
            ->where('sri.product_id', $product->id)
            ->where(function ($q) {
                $q->where('sri.stock_condition', 'good')->orWhereNull('sri.stock_condition');
            });
        if ($warehouseId) {
            $returnsQuery->where('sri.warehouse_id', $warehouseId);
        }
        $returnsList = $returnsQuery->select('sri.qty', 'sri.color', 'sr.sale_id')->get();

        $saleIds = $returnsList->pluck('sale_id')->filter()->unique()->toArray();
        $saleItemsMap = [];
        if (!empty($saleIds)) {
            $siList = DB::table('sale_items')
                ->whereIn('sale_id', $saleIds)
                ->where('product_id', $product->id)
                ->select('sale_id', 'color')
                ->get();
            foreach ($siList as $si) {
                $saleItemsMap[$si->sale_id][] = $si->color;
            }
        }

        $purchasesQuery = DB::table('purchase_items as pi')
            ->join('purchases as pur', 'pur.id', '=', 'pi.purchase_id')
            ->where('pi.product_id', $product->id)
            ->whereIn('pur.status_purchase', ['approved', 'Returned', 'Partial']);
        if ($warehouseId) {
            $purchasesQuery->where('pur.warehouse_id', $warehouseId);
        }
        $purchasesList = $purchasesQuery->select('pi.qty as total_pieces', 'pi.color')->get();

        $purchaseReturnsList = DB::table('purchase_return_items as pri')
            ->where('pri.product_id', $product->id)
            ->select('pri.qty', 'pri.color')
            ->get();

        $adjQuery = DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->where('type', 'adjustment')
            ->whereNotIn('ref_type', ['INIT']);
        if ($warehouseId) {
            $adjQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
        }
        $adjList = $adjQuery->select('qty', 'note')->get();

        $unitName = $product->unit->name ?? 'Pcs';
        $basePpb = (float)($product->pieces_per_box ?? 1);
        $stocks = [];

        foreach ($variants as $idx => $v) {
            $vUnitName = $v['unit'] ?? $unitName;
            $isCartonMode = ($product->size_mode === 'by_cartons' || strtolower($vUnitName) === 'carton');
            $ppb = $basePpb > 0 ? $basePpb : 1;
            if ($isCartonMode) {
                $vConv = (float)($v['conv_factor'] ?? 0);
                if ($vConv > 0) $ppb = $vConv;
            }

            $vRawStock = (string)($v['orig_initial_stock'] ?? $v['initial_stock'] ?? $v['stock'] ?? '0');
            if ($isCartonMode && $ppb > 1) {
                if (strpos($vRawStock, '.') !== false) {
                    $parts = explode('.', $vRawStock);
                    $initial = ((int)($parts[0] ?? 0) * $ppb) + (int)($parts[1] ?? 0);
                } else {
                    $initial = (float)$vRawStock * $ppb;
                }
            } else {
                $initial = (float)$vRawStock;
            }

            $purchased = 0;
            foreach ($purchasesList as $pItem) {
                if ($this->matchItemToVariant($pItem, $v)) $purchased += (float)$pItem->total_pieces;
            }

            $pReturned = 0;
            foreach ($purchaseReturnsList as $prItem) {
                if ($this->matchItemToVariant($prItem, $v)) $pReturned += (float)$prItem->qty;
            }

            $sold = 0;
            foreach ($salesList as $sItem) {
                if ($this->matchItemToVariant($sItem, $v)) $sold += (float)$sItem->total_pieces;
            }

            $returnedQty = 0;
            foreach ($returnsList as $rItem) {
                $rColor = $rItem->color;
                if (empty($rColor) && !empty($rItem->sale_id)) {
                    $saleColors = $saleItemsMap[$rItem->sale_id] ?? [];
                    $rColor = !empty($saleColors) ? $saleColors[0] : '';
                }
                $rItemCopy = (object)['qty' => $rItem->qty, 'color' => $rColor];
                if ($this->matchItemToVariant($rItemCopy, $v)) $returnedQty += (float)$rItem->qty;
            }

            $adjustments = 0;
            foreach ($adjList as $adjItem) {
                if ($this->matchAdjustmentToVariant($adjItem, $v)) $adjustments += (float)$adjItem->qty;
            }

            $stocks[$idx] = max(0, $initial + $purchased - $sold + $returnedQty - $pReturned + $adjustments);
        }

        return $stocks;
    }

    private function matchItemToVariant($item, $variant): bool
    {
        $itemColor = $item->color ?? '';
        if (empty($itemColor)) return false;

        $itemVariant = $this->decodeVariantPayload($itemColor);
        if (empty($itemVariant)) {
            return strtolower(trim($itemColor)) === strtolower(trim($variant['color'] ?? ''));
        }

        return $this->matchVariantToItemColor($variant, $itemColor, $itemVariant);
    }

    private function matchAdjustmentToVariant($adjItem, $variant): bool
    {
        $note = strtolower($adjItem->note ?? '');
        if (empty($note)) return false;

        $vName = strtolower(trim($variant['name'] ?? ''));
        $vSize = strtolower(trim($variant['size'] ?? '-'));
        $vColor = strtolower(trim($variant['color'] ?? '-'));

        if (preg_match('/variant:\s*([^|\(]+)/i', $note, $matches)) {
            $noteVariantName = strtolower(trim($matches[1]));
            if (!empty($vName) && $noteVariantName !== $vName) return false;
            if (!empty($vName) && $noteVariantName === $vName) return true;
        }

        $hasSpecificAttributes = ($vSize !== '-' && !empty($vSize)) || ($vColor !== '-' && !empty($vColor));
        if ($hasSpecificAttributes) {
            $sizeMatch = true;
            if ($vSize !== '-' && !empty($vSize)) {
                $sizeMatch = preg_match('/\b' . preg_quote($vSize, '/') . '\b/i', $note) === 1;
            }
            $colorMatch = true;
            if ($vColor !== '-' && !empty($vColor)) {
                $colorMatch = preg_match('/\b' . preg_quote($vColor, '/') . '\b/i', $note) === 1;
            }
            return $sizeMatch && $colorMatch;
        }

        return !empty($vName) && preg_match('/\b' . preg_quote($vName, '/') . '\b/i', $note) === 1;
    }

    private function matchVariantToItemColor(array $variant, $itemColor, array $variantInfo): bool
    {
        if (empty($itemColor) && empty($variantInfo)) {
            return false;
        }

        $vBarcode = strtolower(trim($variant['barcode'] ?? ''));
        $infoBarcode = strtolower(trim($variantInfo['barcode'] ?? ''));
        if (!empty($vBarcode) && !empty($infoBarcode) && $vBarcode === $infoBarcode) {
            return true;
        }

        $vColor = strtolower(trim($variant['color'] ?? '-'));
        $vSize = strtolower(trim($variant['size'] ?? '-'));
        $infoColor = strtolower(trim($variantInfo['color'] ?? ($variantInfo['color_val'] ?? '-')));
        $infoSize = strtolower(trim($variantInfo['size'] ?? ($variantInfo['size_val'] ?? '-')));

        if ($vColor === '') $vColor = '-';
        if ($vSize === '') $vSize = '-';
        if ($infoColor === '') $infoColor = '-';
        if ($infoSize === '') $infoSize = '-';

        $colorSizeMatch = ($vColor === $infoColor && $vSize === $infoSize);
        if ($colorSizeMatch) {
            $vName = strtolower(trim($variant['name'] ?? ''));
            $infoName = strtolower(trim($variantInfo['name'] ?? ($variantInfo['variant_name'] ?? '')));
            if (!empty($vName) && !empty($infoName) && $vName !== '-' && $infoName !== '-') {
                return $vName === $infoName;
            }
            return true;
        }

        return false;
    }
}
