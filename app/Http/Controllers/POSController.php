<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountHead;
use App\Models\Customer;
use App\Models\Product;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class POSController extends Controller
{
    public function index(Request $request = null)
    {
        $warehouses = \App\Models\Warehouse::orderBy('warehouse_name')->get();
        if (request()->filled('warehouse_id')) {
            $warehouseId = (int) request('warehouse_id');
            session(['pos_warehouse_id' => $warehouseId]);
        } else {
            $defaultMainId = $warehouses->first(fn($w) => stripos($w->warehouse_name, 'Main') !== false)->id ?? ($warehouses->first()->id ?? 1);
            $warehouseId = session('pos_warehouse_id') ?? $defaultMainId;
        }

        // 1. Fetch all active products with warehouse-filtered stock
        $products = Product::where('is_active', true)->with(['warehouseStocks' => function ($wq) use ($warehouseId) {
            if ($warehouseId) {
                $wq->where('warehouse_id', $warehouseId);
            }
        }])->get();

        $posProducts = [];
        foreach ($products as $p) {
            $ppb = $p->pieces_per_box > 0 ? $p->pieces_per_box : 1;

            $variants = [];
            if ($p->color) {
                try {
                    $parsed = is_string($p->color) ? json_decode($p->color, true) : $p->color;
                    if (is_array($parsed) && count($parsed) > 0 && isset($parsed[0]['name'])) {
                        $variants = $parsed;
                    }
                } catch (\Exception $e) {}
            }

            if (count($variants) > 0) {
                // Fetch all sales, returns, purchases, and purchase returns for this product to distribute
                $salesList = DB::table('sale_items')
                    ->where('product_id', $p->id)
                    ->when($warehouseId, fn($q) => $q->where('warehouse_id', $warehouseId))
                    ->select('total_pieces', 'color')
                    ->get();

                // Fetch confirmed web sales
                $webSalesList = DB::table('ecommerce_order_items as eoi')
                    ->join('ecommerce_orders as eo', 'eo.id', '=', 'eoi.ecommerce_order_id')
                    ->where('eoi.product_id', $p->id)
                    ->where('eo.is_stock_deducted', 1)
                    ->select('eoi.quantity as total_pieces', 'eoi.color', 'eoi.size')
                    ->get();

                $salesListArray = $salesList->toArray();
                foreach ($webSalesList as $wItem) {
                    $salesListArray[] = (object) [
                        'total_pieces' => $wItem->total_pieces,
                        'color' => json_encode([
                            'color' => $wItem->color ?: '-',
                            'size' => $wItem->size ?: '-'
                        ])
                    ];
                }
                $salesList = collect($salesListArray);

                $returnsList = DB::table('sale_return_items as sri')
                    ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                    ->where('sri.product_id', $p->id)
                    ->when($warehouseId, fn($q) => $q->where('sri.warehouse_id', $warehouseId))
                    ->select('sri.qty', 'sri.color', 'sr.sale_id')
                    ->get();

                $saleIds = $returnsList->pluck('sale_id')->unique()->toArray();
                $saleItemsMap = [];
                if (!empty($saleIds)) {
                    $siList = DB::table('sale_items')
                        ->whereIn('sale_id', $saleIds)
                        ->where('product_id', $p->id)
                        ->select('sale_id', 'color')
                        ->get();
                    foreach ($siList as $si) {
                        $saleItemsMap[$si->sale_id][] = $si->color;
                    }
                }

                $purchasesList = DB::table('purchase_items as pi')
                    ->join('purchases as pur', 'pur.id', '=', 'pi.purchase_id')
                    ->where('pi.product_id', $p->id)
                    ->when($warehouseId, fn($q) => $q->where('pur.warehouse_id', $warehouseId))
                    ->whereIn('pur.status_purchase', ['approved', 'Returned', 'Partial'])
                    ->select('pi.qty as total_pieces', 'pi.color')
                    ->get();

                $pendingGatepassList = DB::table('inward_gatepass_items as igi')
                    ->join('inward_gatepasses as ig', 'ig.id', '=', 'igi.inward_gatepass_id')
                    ->where('igi.product_id', $p->id)
                    ->when($warehouseId, fn($q) => $q->where('ig.warehouse_id', $warehouseId))
                    ->where('ig.status', 'pending')
                    ->whereNotNull('igi.color')
                    ->select('igi.qty as total_pieces', 'igi.color')
                    ->get();

                $purchaseReturnsList = DB::table('purchase_return_items as pri')
                    ->where('pri.product_id', $p->id)
                    ->select('pri.qty', 'pri.color')
                    ->get();

                $variantItems = [];
                $totalStockPieces = 0;

                if ($warehouseId) {
                    $adjList = DB::table('stock_adjustments')
                        ->where('product_id', $p->id)
                        ->where('warehouse_id', $warehouseId)
                        ->select('type', 'qty', 'variant_name', 'variant_key')
                        ->get()
                        ->map(function ($r) {
                            $note = (string) ($r->variant_name ?? '');
                            if (!str_contains($note, '(') && !empty($r->variant_key) && str_contains($r->variant_key, '|')) {
                                $parts = explode('|', $r->variant_key, 3);
                                $note = trim($parts[0]) . ' (Size: ' . trim($parts[1] ?? '') . ', Color: ' . trim($parts[2] ?? '') . ')';
                            }
                            return (object) [
                                'qty' => ($r->type === 'add' ? 1 : -1) * (float) $r->qty,
                                'note' => $note,
                            ];
                        });
                } else {
                    $adjList = DB::table('stock_movements')
                        ->where('product_id', $p->id)
                        ->where('type', 'adjustment')
                        ->whereNotIn('ref_type', ['INIT', 'OPENING_STOCK'])
                        ->select('qty', 'note')
                        ->get();
                }

                $openingList = collect();
                $transferNet = 0;
                if ($warehouseId) {
                    $openingList = DB::table('stock_movements')
                        ->where('product_id', $p->id)
                        ->where('ref_type', 'OPENING_STOCK')
                        ->where('ref_id', $warehouseId)
                        ->select('qty', 'note')
                        ->get();
                    $transferMovs = DB::table('stock_movements as sm')
                        ->join('stock_transfers as st', 'st.id', '=', 'sm.ref_id')
                        ->where('sm.product_id', $p->id)
                        ->whereIn('sm.ref_type', ['TRANSFER_IN', 'TRANSFER_OUT'])
                        ->where(function ($q) use ($warehouseId) {
                            $q->where(function ($q2) use ($warehouseId) {
                                $q2->where('sm.ref_type', 'TRANSFER_IN')->where('st.to_warehouse_id', $warehouseId);
                            })->orWhere(function ($q2) use ($warehouseId) {
                                $q2->where('sm.ref_type', 'TRANSFER_OUT')->where('st.from_warehouse_id', $warehouseId);
                            });
                        })
                        ->select('sm.qty', 'sm.note')
                        ->get();
                    $matchedTransferTotal = 0;
                    foreach ($transferMovs as $tm) {
                        if ($tm->note && !str_starts_with($tm->note, 'Transfer ')) {
                            $matchedTransferTotal += (float) $tm->qty;
                        }
                    }
                    $tIn = (float) DB::table('stock_transfers')
                        ->where('product_id', $p->id)
                        ->where('to_warehouse_id', $warehouseId)
                        ->sum('quantity');
                    $tOut = (float) DB::table('stock_transfers')
                        ->where('product_id', $p->id)
                        ->where('from_warehouse_id', $warehouseId)
                        ->sum('quantity');
                    $transferNet = ($tIn - $tOut) - $matchedTransferTotal;
                }

                $whPiecesTotal = (float) $p->warehouseStocks->sum('total_pieces');
                $totalOpeningQty = $openingList->sum('qty');
                $matchedOpeningMap = [];
                $matchedOpeningTotal = 0;
                if ($warehouseId && $openingList->isNotEmpty()) {
                    foreach ($variants as $idx => $vItem) {
                        $mQty = 0;
                        foreach ($openingList as $oItem) {
                            if ($this->matchAdjustmentToVariant($oItem, $vItem)) {
                                $mQty += (float) $oItem->qty;
                            }
                        }
                        $matchedOpeningMap[$idx] = $mQty;
                        $matchedOpeningTotal += $mQty;
                    }
                    $unmatchedOpening = max(0, $totalOpeningQty - $matchedOpeningTotal);
                    if ($unmatchedOpening > 0) {
                        foreach ($variants as $idx => $vItem) {
                            if ($matchedOpeningMap[$idx] == 0 && $unmatchedOpening > 0) {
                                $vInit = (float) ($vItem['orig_initial_stock'] ?? $vItem['initial_stock'] ?? $vItem['stock'] ?? 1);
                                $give = min($unmatchedOpening, $vInit > 0 ? $vInit : $unmatchedOpening);
                                $matchedOpeningMap[$idx] += $give;
                                $unmatchedOpening -= $give;
                            }
                        }
                    }
                }

                foreach ($variants as $idx => $v) {
                    $size = (isset($v['size']) && $v['size'] !== '-') ? " {$v['size']}" : '';
                    $color = (isset($v['color']) && $v['color'] !== '-') ? " ({$v['color']})" : '';
                    $vName = ($v['name'] ?? $p->item_name) . $size . $color;
                    
                    $initial = (float) ($v['orig_initial_stock'] ?? $v['initial_stock'] ?? $v['stock'] ?? 0);

                    // Calculate Purchased variant qty (+ pending inward gatepasses)
                    $purchased = 0;
                    foreach ($purchasesList as $pItem) {
                        if ($this->matchSaleItemToVariant($pItem, $v)) {
                            $purchased += (float) $pItem->total_pieces;
                        }
                    }
                    foreach ($pendingGatepassList as $gpItem) {
                        if ($this->matchSaleItemToVariant($gpItem, $v)) {
                            $purchased += (float) $gpItem->total_pieces;
                        }
                    }

                    // Calculate Purchase Returned variant qty
                    $pReturned = 0;
                    foreach ($purchaseReturnsList as $prItem) {
                        if ($this->matchSaleItemToVariant($prItem, $v)) {
                            $pReturned += (float) $prItem->qty;
                        }
                    }
                    
                    // Calculate Sold variant qty
                    $sold = 0;
                    foreach ($salesList as $sItem) {
                        if ($this->matchSaleItemToVariant($sItem, $v)) {
                            $sold += (float) $sItem->total_pieces;
                        }
                    }

                    // Calculate Returned variant qty
                    $returnedQty = 0;
                    foreach ($returnsList as $rItem) {
                        $rColor = $rItem->color;
                        if (empty($rColor)) {
                            $saleColors = $saleItemsMap[$rItem->sale_id] ?? [];
                            $rColor = !empty($saleColors) ? $saleColors[0] : '';
                        }
                        $rItemCopy = (object)[
                            'qty' => $rItem->qty,
                            'color' => $rColor
                        ];
                        if ($this->matchSaleItemToVariant($rItemCopy, $v)) {
                            $returnedQty += (float) $rItem->qty;
                        }
                    }

                    // Calculate Adjustments
                    $adjustments = 0;
                    foreach ($adjList as $adjItem) {
                        if ($this->matchAdjustmentToVariant($adjItem, $v)) {
                            $adjustments += (float) $adjItem->qty;
                        }
                    }
                    if (isset($transferMovs) && $transferMovs->isNotEmpty()) {
                        foreach ($transferMovs as $tItem) {
                            if ($tItem->note && !str_starts_with($tItem->note, 'Transfer ') && $this->matchAdjustmentToVariant($tItem, $v)) {
                                $adjustments += (float) $tItem->qty;
                            }
                        }
                    }
                    if ($transferNet != 0) {
                        $adjustments += $transferNet;
                        $transferNet = 0;
                    }

                    if (isset($v['conv_factor']) && $p->size_mode === 'by_kg') {
                        $factor = (float) $v['conv_factor'];
                        $factor = $factor > 0 ? $factor : 1;
                        if ($factor == 1) {
                            $vBalance = max(0, $totalStockPieces);
                        } else {
                            $vBalance = (int) floor(max(0, $totalStockPieces) / $factor);
                        }
                    } elseif (count($variants) === 1) {
                        $whPieces = (float) $p->warehouseStocks->sum('total_pieces');
                        $vBalance = max(0, $whPieces);
                        $totalStockPieces = $vBalance;
                    } else {
                        if ($warehouseId) {
                            $whOpening = $matchedOpeningMap[$idx] ?? ((int) $warehouseId === 1 ? $initial : 0);
                            $netMovement = $purchased - $sold + $returnedQty - $pReturned + $adjustments;
                            $vBalance = max(0, min($whPiecesTotal, $whOpening + $netMovement));
                        } else {
                            $vBalance = max(0, $initial + $purchased - $sold + $returnedQty - $pReturned + $adjustments);
                        }
                        $totalStockPieces += $vBalance;
                    }

                    $vStockDisplay = $vBalance;
                    if (isset($v['conv_factor']) && $p->size_mode === 'by_kg') {
                        $factor = (float) $v['conv_factor'];
                        if ($factor == 1) {
                            if ($vBalance < 0.001) {
                                $vStockDisplay = "0 Kg (0 Gm)";
                            } elseif ($vBalance < 1 && $vBalance > 0) {
                                $gmVal = (int) round($vBalance * 1000);
                                $vStockDisplay = "{$vBalance} Kg ({$gmVal} Gm)";
                            } else {
                                $vStockDisplay = "{$vBalance} Kg";
                            }
                        } else {
                            $pcsCount = (int) floor($vBalance);
                            $vStockDisplay = "{$pcsCount}";
                        }
                    } elseif (($p->size_mode === 'by_cartons' || $p->size_mode === 'by_size') && $ppb > 1) {
                        $vBoxes = floor($vBalance / $ppb);
                        $vLoose = $vBalance % $ppb;
                        $vStockDisplay = $vLoose > 0 ? "$vBoxes.$vLoose" : $vBoxes;
                    }

                    $v['current_stock'] = $vStockDisplay;
                    $variantJson = json_encode($v);

                    $variantItems[] = [
                        'id' => $p->id . '|variant|' . base64_encode($variantJson),
                        'name' => $vName,
                        'size_val' => $v['size'] ?? '-',
                        'color_val' => $v['color'] ?? '-',
                        'price' => $v['sale_price'] ?? $p->sale_price_per_piece ?? 0,
                        'wholesale_price' => $v['wholesale_price'] ?? $p->wholesale_price ?? 0,
                        'weight_per_piece' => $v['weight_per_piece'] ?? $p->weight_per_piece ?? 0,
                        'stock_pieces' => $vBalance,
                        'stock' => $vStockDisplay,
                        'variant_data' => base64_encode($variantJson)
                    ];
                }

                if ($warehouseId && $totalStockPieces > $whPiecesTotal) {
                    $totalStockPieces = $whPiecesTotal;
                }

                $totalStockDisplay = $totalStockPieces;
                if (($p->size_mode === 'by_cartons' || $p->size_mode === 'by_size') && $ppb > 1) {
                    $boxes = floor($totalStockPieces / $ppb);
                    $loose = $totalStockPieces % $ppb;
                    $totalStockDisplay = $loose > 0 ? "$boxes.$loose" : $boxes;
                }

                $posProducts[] = [
                    'id' => $p->id,
                    'name' => $p->item_name,
                    'sku' => $p->item_code ?? '',
                    'stock' => $totalStockDisplay,
                    'stock_pieces' => $totalStockPieces,
                    'size_mode' => $p->size_mode,
                    'pieces_per_box' => $ppb,
                    'price' => $p->sale_price_per_piece ?? 0,
                    'wholesale_price' => $p->wholesale_price ?? 0,
                    'weight_per_piece' => $p->weight_per_piece ?? 0,
                    'image' => $p->image ? asset('uploads/products/'.$p->image) : null,
                    'variants' => $variantItems,
                ];

            } else {
                $stockPieces = (float) ($p->warehouseStocks->sum('total_pieces') ?? 0);
                $stockDisplay = $stockPieces;
                if (($p->size_mode === 'by_cartons' || $p->size_mode === 'by_size') && $ppb > 1) {
                    $boxes = floor($stockPieces / $ppb);
                    $loose = $stockPieces % $ppb;
                    $stockDisplay = $loose > 0 ? "$boxes.$loose" : $boxes;
                }

                $posProducts[] = [
                    'id' => $p->id,
                    'name' => $p->item_name,
                    'sku' => $p->item_code ?? '',
                    'stock' => $stockDisplay,
                    'stock_pieces' => $stockPieces,
                    'size_mode' => $p->size_mode,
                    'pieces_per_box' => $ppb,
                    'price' => $p->sale_price_per_piece ?? 0,
                    'wholesale_price' => $p->wholesale_price ?? 0,
                    'weight_per_piece' => $p->weight_per_piece ?? 0,
                    'image' => $p->image ? asset('uploads/products/'.$p->image) : null,
                    'variants' => [],
                ];
            }
        }

        // 2. Fetch all customers
        $customers = Customer::orderBy('customer_name')->get();

        // 3. Fetch all Cash/Bank Accounts
        $cashAndBankHeads = AccountHead::whereIn('name', ['Cash', 'Bank'])->pluck('id');
        $accounts = Account::whereIn('head_id', $cashAndBankHeads)->where('status', 1)->orderBy('title')->get();

        // 4. Fetch all Vendors with balances (Instant Batch Query)
        $balanceService = app(\App\Services\BalanceService::class);
        $apId = $balanceService->getAccountsPayableId();
        $vendorBalances = \App\Models\JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('account_id', $apId)
            ->selectRaw('party_id, COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->groupBy('party_id')
            ->pluck('balance', 'party_id');

        $vendors = \App\Models\Vendor::orderBy('name')->get()->map(function($vendor) use ($vendorBalances) {
            $vendor->balance = (float) ($vendorBalances[$vendor->id] ?? 0);
            return $vendor;
        });

        // 5. Check if editing existing sale
        $editId = request()->query('edit_id');
        $editSaleData = null;
        if ($editId) {
            $sale = \App\Models\Sale::with('items.product')->find($editId);
            if ($sale) {
                $items = [];
                foreach ($sale->items as $item) {
                    $p = $item->product;
                    $sizeMode = $item->size_mode ?? ($p ? $p->size_mode : 'by_pieces');
                    $ppb = (float) ($item->pieces_per_box > 0 ? $item->pieces_per_box : ($p ? ($p->pieces_per_box > 0 ? $p->pieces_per_box : 1) : 1));

                    $variantData = '';
                    $itemName = $p ? $p->item_name : 'Item';
                    if (!empty($item->color)) {
                        $decoded = base64_decode($item->color, true);
                        $vData = ($decoded !== false) ? json_decode($decoded, true) : json_decode($item->color, true);
                        if (!empty($vData) && is_array($vData)) {
                            $variantData = base64_encode(json_encode($vData));
                            $vColorName = $vData['color'] ?? '';
                            $vSizeName = $vData['size'] ?? '';
                            $vParts = [];
                            if ($vSizeName && $vSizeName !== '-') $vParts[] = $vSizeName;
                            if ($vColorName && $vColorName !== '-') $vParts[] = $vColorName;
                            if (!empty($vParts)) $itemName .= ' ' . implode(' | ', $vParts);
                        } else {
                            $itemName .= ' (' . $item->color . ')';
                        }
                    }

                    $itemId = $item->product_id;
                    if ($variantData) {
                        $itemId .= '|variant|' . $variantData;
                    }

                    $items[] = [
                        'id' => $itemId,
                        'product_id' => $item->product_id,
                        'name' => $itemName,
                        'price' => (float) $item->price_per_piece,
                        'qty' => (int) ($item->total_pieces > 0 ? $item->total_pieces : $item->qty),
                        'size_mode' => $sizeMode,
                        'pieces_per_box' => $ppb,
                        'variant_data' => $variantData,
                        'item_discount' => (float) $item->discount_amount,
                        'line_total' => (float) $item->total_price
                    ];
                }

                $paymentAccountId = null;
                $cashBankAccIds = $accounts->pluck('id')->toArray();
                if (!empty($cashBankAccIds)) {
                    $paymentEntry = \App\Models\JournalEntry::whereIn('account_id', $cashBankAccIds)
                        ->where(function($q) use ($sale) {
                            $q->where('description', 'like', '%Sale #' . $sale->invoice_no . '%')
                              ->orWhere('description', 'like', '%Sale %' . $sale->id . '%');
                        })
                        ->first();
                    if ($paymentEntry) {
                        $paymentAccountId = $paymentEntry->account_id;
                    }
                }
                if (!$paymentAccountId) {
                    $paymentAccountId = $accounts->first()->id ?? null;
                }

                $paidAmount = 0;
                if (!empty($sale->paid_amount) && (float)$sale->paid_amount > 0) {
                    $paidAmount = (float)$sale->paid_amount;
                } elseif (!empty($sale->cash) && (float)$sale->cash > 0) {
                    $paidAmount = (float) ($sale->cash - max(0, (float)$sale->change));
                } else {
                    $journalPaid = \App\Models\JournalEntry::whereIn('account_id', $cashBankAccIds)
                        ->where(function($q) use ($sale) {
                            $q->where('description', 'like', '%' . $sale->invoice_no . '%')
                              ->orWhere('description', 'like', '%Sale %' . $sale->id . '%');
                        })
                        ->sum('debit');
                    if ($journalPaid > 0) {
                        $paidAmount = (float) $journalPaid;
                    } else if ($sale->total_net > 0 && ($sale->sale_status === 'posted' || $sale->sale_status === null)) {
                        $paidAmount = (float) $sale->total_net;
                    }
                }

                $editSaleData = [
                    'id' => $sale->id,
                    'invoice_no' => $sale->invoice_no,
                    'customer_id' => $sale->customer_id,
                    'note' => $sale->note ?? '',
                    'discount' => (float) $sale->total_extradiscount,
                    'extra_cost' => (float) $sale->extra_cost,
                    'paid_amount' => $paidAmount,
                    'payment_account_id' => $paymentAccountId,
                    'items' => $items
                ];
            }
        }

        return view('admin_panel.pos.index', compact('posProducts', 'customers', 'accounts', 'vendors', 'editSaleData', 'warehouses', 'warehouseId'));
    }

    private function matchSaleItemToVariant($saleItem, $variant)
    {
        $itemColor = $saleItem->color;
        if (empty($itemColor)) {
            return false;
        }

        $itemVariant = [];
        $b64Decoded = base64_decode($itemColor, true);
        if ($b64Decoded !== false) {
            $json = json_decode($b64Decoded, true);
            if (is_array($json)) {
                $itemVariant = $json;
            }
        }
        if (empty($itemVariant)) {
            $json = json_decode($itemColor, true);
            if (is_array($json)) {
                $itemVariant = $json;
            }
        }

        if (empty($itemVariant)) {
            return strtolower(trim($itemColor)) === strtolower(trim($variant['color'] ?? ''));
        }

        $vColor = strtolower(trim($variant['color'] ?? '-'));
        $vSize = strtolower(trim($variant['size'] ?? '-'));

        $itemVColor = strtolower(trim($itemVariant['color'] ?? ($itemVariant['color_val'] ?? '-')));
        $itemVSize = strtolower(trim($itemVariant['size'] ?? ($itemVariant['size_val'] ?? '-')));

        if ($vColor === '') $vColor = '-';
        if ($vSize === '') $vSize = '-';
        if ($itemVColor === '') $itemVColor = '-';
        if ($itemVSize === '') $itemVSize = '-';

        return $vColor === $itemVColor && $vSize === $itemVSize;
    }

    private function matchAdjustmentToVariant($adjItem, $variant)
    {
        $note = strtolower($adjItem->note ?? '');
        if (empty($note)) {
            return false;
        }

        $vName  = strtolower(trim($variant['name'] ?? ''));
        $vSize  = strtolower(trim($variant['size'] ?? '-'));
        $vColor = strtolower(trim($variant['color'] ?? '-'));

        // 1. If note contains explicit Variant name: "Variant: <name>"
        if (preg_match('/variant:\s*([^|\(]+)/i', $note, $matches)) {
            $noteVariantName = strtolower(trim($matches[1]));
            if (!empty($vName) && $noteVariantName !== $vName) {
                return false;
            }
            if (!empty($vName) && $noteVariantName === $vName) {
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
        }

        // 2. If size or color is specified on variant, match against note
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

        // 3. If variant has no size and no color, check if the variant name appears in the note
        if (!empty($vName)) {
            return preg_match('/\b' . preg_quote($vName, '/') . '\b/i', $note) === 1;
        }

        return false;
    }

    public function searchInvoice(Request $request)
    {
        $term = trim($request->input('invoice_no'));
        if (!$term) {
            return response()->json(['error' => 'Please enter an invoice number.'], 422);
        }

        // 1. Exact invoice_no match (case-insensitive)
        $sale = \App\Models\Sale::with(['items.product'])
            ->whereRaw('LOWER(invoice_no) = ?', [strtolower($term)])
            ->whereIn('sale_status', ['posted', 'returned'])
            ->first();

        // 2. If not found, search variations of invoice_no (e.g. 0357, 357, INV-357, etc.)
        if (!$sale) {
            $numericOnly = preg_replace('/[^0-9]/', '', $term);
            $cleanTerm = strtoupper(str_replace([' ', '_'], ['-', '-'], $term));

            $sale = \App\Models\Sale::with(['items.product'])
                ->where(function($q) use ($term, $numericOnly, $cleanTerm) {
                    $q->where('invoice_no', 'LIKE', '%' . $term . '%')
                      ->orWhere('invoice_no', 'LIKE', '%' . $cleanTerm . '%');

                    if (!empty($numericOnly)) {
                        $padded4 = 'INV-' . str_pad((int)$numericOnly, 4, '0', STR_PAD_LEFT);
                        $padded5 = 'INV-' . str_pad((int)$numericOnly, 5, '0', STR_PAD_LEFT);
                        $rawWithPrefix = 'INV-' . $numericOnly;

                        $q->orWhere('invoice_no', $padded4)
                          ->orWhere('invoice_no', $padded5)
                          ->orWhere('invoice_no', $rawWithPrefix)
                          ->orWhere('invoice_no', 'LIKE', '%-' . $numericOnly)
                          ->orWhere('invoice_no', 'LIKE', '%-' . str_pad((int)$numericOnly, 4, '0', STR_PAD_LEFT));
                    }
                })
                ->whereIn('sale_status', ['posted', 'returned'])
                ->orderBy('id', 'desc')
                ->first();
        }

        // 3. Fallback: Search by primary database ID only if term is numeric and NO invoice_no matched
        if (!$sale && is_numeric($term)) {
            $sale = \App\Models\Sale::with(['items.product'])
                ->where('id', (int)$term)
                ->whereIn('sale_status', ['posted', 'returned'])
                ->first();
        }

        if (!$sale) {
            return response()->json(['error' => 'Invoice not found or is not posted.'], 404);
        }

        // Calculate already returned quantities
        $pastReturns = \App\Models\SaleReturn::where('sale_id', $sale->id)->with('items')->get();
        $returnedQtyMap = []; // Key: product_id + '_' + size + '_' + color
        foreach ($pastReturns as $sr) {
            foreach ($sr->items as $srItem) {
                $variant = [];
                if (!empty($srItem->color)) {
                    $b64Decoded = base64_decode($srItem->color, true);
                    $variant = $b64Decoded ? json_decode($b64Decoded, true) : json_decode($srItem->color, true);
                }
                $size = strtolower(trim($variant['size'] ?? ($variant['size_val'] ?? '-')));
                $color = strtolower(trim($variant['color'] ?? ($variant['color_val'] ?? '-')));
                $size = strtolower(trim($variant['size'] ?? ($variant['size_val'] ?? '-')));
                $color = strtolower(trim($variant['color'] ?? ($variant['color_val'] ?? '-')));
                
                // For past returns of manual items, product_id is null, so group by product_name
                if ($srItem->is_manual) {
                    $key = 'MANUAL_' . strtolower(trim($srItem->product_name));
                } else {
                    $key = $srItem->product_id . '_' . $size . '_' . $color;
                }

                if (!isset($returnedQtyMap[$key])) {
                    $returnedQtyMap[$key] = 0;
                }
                $returnedQtyMap[$key] += $srItem->qty; // total pieces returned
            }
        }

        $items = [];
        foreach ($sale->items as $item) {
            $variant = [];
            if (!empty($item->color)) {
                $b64Decoded = base64_decode($item->color, true);
                $variant = $b64Decoded ? json_decode($b64Decoded, true) : json_decode($item->color, true);
            }
            $size = strtolower(trim($variant['size'] ?? ($variant['size_val'] ?? '-')));
            $color = strtolower(trim($variant['color'] ?? ($variant['color_val'] ?? '-')));
            
            if ($item->is_manual) {
                $key = 'MANUAL_' . strtolower(trim($item->product_name));
            } else {
                $key = $item->product_id . '_' . $size . '_' . $color;
            }

            $alreadyReturned = $returnedQtyMap[$key] ?? 0;
            $maxReturnable = max(0, (float)$item->total_pieces - $alreadyReturned);

            if ($maxReturnable <= 0) {
                continue;
            }

            // Calculate net unit price (net of items discounts and overall invoice discount share)
            $lineTotal = (float)$item->total;
            $discountShare = 0;
            if ($sale->total_bill_amount > 0 && $sale->total_extradiscount > 0) {
                $proportion = $lineTotal / (float)$sale->total_bill_amount;
                $discountShare = $sale->total_extradiscount * $proportion;
            }
            
            $netTotal = max(0, $lineTotal - $discountShare);
            $netUnitPrice = $item->total_pieces > 0 ? ($netTotal / $item->total_pieces) : 0;

            $items[] = [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'is_manual' => $item->is_manual ? 1 : 0,
                'product_name' => $item->product_name,
                'sku' => $item->product->item_code ?? '',
                'size' => $variant['size'] ?? ($variant['size_val'] ?? '-'),
                'color' => $variant['color'] ?? ($variant['color_val'] ?? '-'),
                'variant_data' => $item->color,
                'qty_sold' => $item->total_pieces,
                'already_returned' => $alreadyReturned,
                'max_returnable' => $maxReturnable,
                'price_sold' => $item->price_per_piece ?? $item->price ?? 0,
                'net_unit_price' => round($netUnitPrice, 2),
                'discount_share_per_piece' => round($discountShare / ($item->total_pieces > 0 ? $item->total_pieces : 1), 2),
            ];
        }

        return response()->json([
            'sale_id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'customer_name' => $sale->walkin_name ?: ($sale->customer_relation->customer_name ?? 'Walking Customer'),
            'customer_id' => $sale->customer_id,
            'items' => $items
        ]);
    }
}
