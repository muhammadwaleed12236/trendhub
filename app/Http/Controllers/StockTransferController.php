<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;

class StockTransferController extends Controller
{
    public function index()
    {
        $transfers = StockTransfer::with('fromWarehouse', 'toWarehouse', 'product')->get();
        $transferVariants = \Illuminate\Support\Facades\DB::table('stock_movements')
            ->where('ref_type', 'TRANSFER_OUT')
            ->whereIn('ref_id', $transfers->pluck('id'))
            ->pluck('note', 'ref_id');

        return view('admin_panel.warehouses.stock_transfers.index', compact('transfers', 'transferVariants'));
    }

    public function create()
    {
        $warehouses = Warehouse::all();
        $products = Product::all();

        return view('admin_panel.warehouses.stock_transfers.create', compact('warehouses', 'products'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'from_warehouse_id' => 'required|integer',
            'product_id' => 'required|array',
            'product_id.*' => 'required|integer|exists:products,id',
            'quantity' => 'required|array',
            'quantity.*' => 'required|integer|min:1',
        ]);

        $fromWarehouse = $request->from_warehouse_id;
        $toWarehouse = $request->to_warehouse_id;
        $toShop = $request->to_shop ? true : false;
        $remarks = $request->remarks;

        // Aggregate quantities by product + variant
        $groupped = [];
        $variantLabels = $request->input('variant_label', []);
        foreach ($request->product_id as $index => $pid) {
            $qty = (int) ($request->quantity[$index] ?? 0);
            $vLabel = trim((string) ($variantLabels[$index] ?? ''));
            $key = $pid . '|' . $vLabel;
            if ($qty > 0) {
                if (! isset($groupped[$key])) {
                    $groupped[$key] = [
                        'product_id' => (int) $pid,
                        'variant_label' => $vLabel,
                        'qty' => 0,
                    ];
                }
                $groupped[$key]['qty'] += $qty;
            }
        }

        if ($fromWarehouse == $toWarehouse && ! $toShop) {
            return back()->with('error', 'Source and Destination warehouses cannot be the same.');
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($fromWarehouse, $toWarehouse, $toShop, $remarks, $groupped) {

                foreach ($groupped as $item) {
                    $productId = $item['product_id'];
                    $vLabel = $item['variant_label'];
                    $totalQty = $item['qty'];
                    // Check source stock for TOTAL quantity
                    $sourceStock = WarehouseStock::where('warehouse_id', $fromWarehouse)
                        ->where('product_id', $productId)
                        ->lockForUpdate()
                        ->first();

                    $productName = Product::find($productId)->item_name ?? 'Product #'.$productId;

                    $available = $sourceStock ? max((float) ($sourceStock->total_pieces ?? 0), (float) ($sourceStock->quantity ?? 0)) : 0;

                    if (! $sourceStock || $available < $totalQty) {
                        throw new \Exception("Insufficient stock for {$productName}. Requested Total: {$totalQty}, Available: {$available}");
                    }

                    // Reduce stock from source
                    $sourceStock->quantity = max(0, (float) ($sourceStock->quantity ?? 0) - $totalQty);
                    $sourceStock->total_pieces = max(0, (float) ($sourceStock->total_pieces ?? 0) - $totalQty);
                    $sourceStock->save();

                    // Setup destination
                    if (! $toShop && $toWarehouse) {
                        $destStock = WarehouseStock::firstOrCreate(
                            [
                                'warehouse_id' => $toWarehouse,
                                'product_id' => $productId,
                            ],
                            [
                                'quantity' => 0,
                                'total_pieces' => 0,
                                'price' => $sourceStock->price ?? 0,
                            ]
                        );
                        $destStock->quantity += $totalQty;
                        $destStock->total_pieces = (float) ($destStock->total_pieces ?? 0) + $totalQty;
                        $destStock->save();
                    }

                    // Record Transfer (One record per aggregated product, or one per line? Plan implies logical transfer.
                    // Aggregating into one transfer record per product type is cleaner for stock history)
                    $transfer = StockTransfer::create([
                        'from_warehouse_id' => $fromWarehouse,
                        'to_warehouse_id' => $toShop ? null : $toWarehouse,
                        'to_shop' => $toShop,
                        'product_id' => $productId,
                        'quantity' => $totalQty,
                        'remarks' => $remarks,
                    ]);
                    if (request()->filled('transfer_date')) {
                        $transfer->created_at = \Carbon\Carbon::parse(request('transfer_date'))->setTimeFrom(now());
                        $transfer->save();
                    }

                    // Log Movement (OUT)
                    \Illuminate\Support\Facades\DB::table('stock_movements')->insert([
                        'product_id' => $productId,
                        'type' => 'out',
                        'qty' => -1 * abs($totalQty),
                        'ref_type' => 'TRANSFER_OUT',
                        'ref_id' => $transfer->id,
                        'note' => $vLabel !== '' ? $vLabel : ('Transfer to '.($toShop ? 'Shop' : "Warehouse $toWarehouse")),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    // Log Movement (IN)
                    if (! $toShop && $toWarehouse) {
                        \Illuminate\Support\Facades\DB::table('stock_movements')->insert([
                            'product_id' => $productId,
                            'type' => 'in',
                            'qty' => abs($totalQty),
                            'ref_type' => 'TRANSFER_IN',
                            'ref_id' => $transfer->id,
                            'note' => $vLabel !== '' ? $vLabel : "Transfer from Warehouse $fromWarehouse",
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });

        } catch (\Exception $e) {
            return back()->with('error', 'Transfer Failed: '.$e->getMessage());
        }

        return redirect()->route('stock_transfers.index')->with('success', 'Stock transferred successfully.');
    }

    public function destroy(StockTransfer $stockTransfer)
    {
        // Optional: reverse the transfer if needed
        return back()->with('error', 'Deleting transfers not allowed.');
    }

    public function getStockQuantity(Request $request)
    {
        $stock = WarehouseStock::where('warehouse_id', $request->warehouse_id)
            ->where('product_id', $request->product_id)
            ->first();

        return response()->json([
            'quantity' => $stock ? $stock->quantity : 0,
        ]);
    }

    public function getProductsByWarehouse(Request $request)
    {
        $warehouseId = $request->warehouse_id;
        if (! $warehouseId) {
            return response()->json([]);
        }

        $stocks = WarehouseStock::with('product')
            ->where('warehouse_id', $warehouseId)
            ->where(function ($q) {
                $q->where('total_pieces', '>', 0)
                  ->orWhere('quantity', '>', 0);
            })
            ->get();

        // Preload variant-wise stock movements & transactions for this warehouse
        $whVariantStocks = \App\Models\StockMovement::where('ref_type', 'OPENING_STOCK')
            ->where('ref_id', $warehouseId)
            ->selectRaw('product_id, note, SUM(qty) as total_qty')
            ->groupBy('product_id', 'note')
            ->get()
            ->keyBy(fn ($m) => $m->product_id . '_' . $m->note);

        $whVariantExtra = [];
        $normalize = function (?string $raw): string {
            $raw = trim((string) $raw);
            if ($raw === '' || $raw === '[]' || $raw === 'null') {
                return '';
            }
            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                $b64 = base64_decode($raw, true);
                if ($b64 !== false) {
                    $decoded = json_decode($b64, true);
                }
            }
            if (is_array($decoded)) {
                $first = isset($decoded[0]) && is_array($decoded[0]) ? $decoded[0] : $decoded;
                $s = trim((string) ($first['size'] ?? ''));
                $c = trim((string) ($first['color'] ?? $first['name'] ?? $first['variant_name'] ?? ''));
                return trim($s . ($c !== '' ? " ({$c})" : ''));
            }
            if (str_contains($raw, '|')) {
                [$s, $c] = array_map('trim', explode('|', $raw, 2));
                return trim($s . ($c !== '' ? " ({$c})" : ''));
            }
            return $raw;
        };

        try {
            $inwardRows = \Illuminate\Support\Facades\DB::table('inward_gatepass_items as igi')
                ->join('inward_gatepasses as ig', 'ig.id', '=', 'igi.inward_gatepass_id')
                ->where('ig.warehouse_id', $warehouseId)
                ->where('ig.status', 'pending')
                ->select('igi.product_id', 'igi.qty', 'igi.color')
                ->get();
            foreach ($inwardRows as $r) {
                $lbl = $normalize($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                }
            }
        } catch (\Exception $e) {}

        try {
            $purchRows = \Illuminate\Support\Facades\DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->where('p.warehouse_id', $warehouseId)
                ->select('pi.product_id', 'pi.qty', 'pi.color')
                ->get();
            foreach ($purchRows as $r) {
                $lbl = $normalize($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                }
            }
        } catch (\Exception $e) {}

        try {
            $saleRows = \Illuminate\Support\Facades\DB::table('sale_items')
                ->where('warehouse_id', $warehouseId)
                ->select('product_id', 'total_pieces', 'color')
                ->get();
            foreach ($saleRows as $r) {
                $lbl = $normalize($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) - (int) $r->total_pieces;
                }
            }
        } catch (\Exception $e) {}

        try {
            $saleReturnRows = \Illuminate\Support\Facades\DB::table('sale_return_items')
                ->where('warehouse_id', $warehouseId)
                ->where(function ($q) {
                    $q->where('stock_condition', 'good')->orWhereNull('stock_condition');
                })
                ->select('product_id', 'qty', 'color')
                ->get();
            foreach ($saleReturnRows as $r) {
                $lbl = $normalize($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                }
            }
        } catch (\Exception $e) {}

        try {
            $transferRows = \Illuminate\Support\Facades\DB::table('stock_movements as sm')
                ->join('stock_transfers as st', 'st.id', '=', 'sm.ref_id')
                ->whereIn('sm.ref_type', ['TRANSFER_IN', 'TRANSFER_OUT'])
                ->where(function ($q) use ($warehouseId) {
                    $q->where('st.from_warehouse_id', $warehouseId)
                      ->orWhere('st.to_warehouse_id', $warehouseId);
                })
                ->select('sm.ref_type', 'sm.product_id', 'sm.qty', 'sm.note', 'st.from_warehouse_id', 'st.to_warehouse_id')
                ->get();
            foreach ($transferRows as $r) {
                $lbl = trim((string) ($r->note ?? ''));
                if ($lbl !== '' && ! str_starts_with($lbl, 'Transfer ')) {
                    $whId = $r->ref_type === 'TRANSFER_IN' ? $r->to_warehouse_id : $r->from_warehouse_id;
                    if ((int) $whId === (int) $warehouseId) {
                        $k = $r->product_id . '_' . $lbl;
                        $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                    }
                }
            }
        } catch (\Exception $e) {}

        $result = [];
        foreach ($stocks as $stock) {
            $prod = $stock->product;
            if (! $prod) {
                continue;
            }
            $variants = $prod->color ? json_decode($prod->color, true) : null;
            if (is_array($variants) && count($variants) > 0) {
                $variantRows = [];
                $sumVQty = 0;
                foreach ($variants as $v) {
                    $vSize = is_array($v) ? trim((string) ($v['size'] ?? '')) : '';
                    $vColor = is_array($v) ? trim((string) ($v['color'] ?? $v['name'] ?? $v['variant_name'] ?? '')) : (string) $v;
                    $vLabel = trim($vSize . ($vColor !== '' ? " ({$vColor})" : ''));
                    $vKey = $prod->id . '_' . $vLabel;
                    $vColorKey = $prod->id . '_' . $vColor;
                    $vMatchedOpen = isset($whVariantStocks[$vKey]) ? (int) $whVariantStocks[$vKey]->total_qty : 0;
                    $vQty = max(0, $vMatchedOpen + (int) ($whVariantExtra[$vKey] ?? ($vColor !== '' ? ($whVariantExtra[$vColorKey] ?? 0) : 0)));
                    $sumVQty += $vQty;
                    $variantRows[] = [
                        'label' => $vLabel,
                        'qty' => $vQty,
                    ];
                }
                $actualTotal = (int) ($stock->total_pieces ?? 0);
                if ($actualTotal > $sumVQty && count($variantRows) > 0) {
                    $variantRows[0]['qty'] += ($actualTotal - $sumVQty);
                } elseif ($actualTotal < $sumVQty) {
                    $deficit = $sumVQty - $actualTotal;
                    foreach ($variantRows as &$vr) {
                        if ($deficit <= 0) break;
                        if ($vr['qty'] > 0) {
                            $take = min($vr['qty'], $deficit);
                            $vr['qty'] -= $take;
                            $deficit -= $take;
                        }
                    }
                    unset($vr);
                }
                foreach ($variantRows as $vr) {
                    if ($vr['qty'] > 0) {
                        $result[] = [
                            'id' => $prod->id,
                            'item_name' => $prod->item_name . ($vr['label'] !== '' ? ' - ' . $vr['label'] : ''),
                            'variant_label' => $vr['label'],
                            'quantity' => $vr['qty'],
                        ];
                    }
                }
            } else {
                $qty = max((int) ($stock->total_pieces ?? 0), (int) ($stock->quantity ?? 0));
                if ($qty > 0) {
                    $result[] = [
                        'id' => $prod->id,
                        'item_name' => $prod->item_name,
                        'quantity' => $qty,
                    ];
                }
            }
        }

        usort($result, fn ($a, $b) => $b['quantity'] <=> $a['quantity'] ?: strcmp($a['item_name'], $b['item_name']));

        return response()->json($result);
    }
}

// delvivery challan
// convet out per  stock ledger maintain
