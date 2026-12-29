<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockEntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseStockController extends Controller
{
    protected $stockService;

    public function __construct(StockEntryService $stockService)
    {
        $this->stockService = $stockService;
    }

    // /////////
    public function getByWarehouse($warehouseId)
    {
        $products = WarehouseStock::with('product')
            ->where('warehouse_id', $warehouseId)
            ->get()
            ->map(function ($row) {
                return [
                    'id' => $row->product->id,
                    'name' => $row->product->item_name,
                    'qty' => $row->quantity,
                ];
            });

        return response()->json($products);
    }

    // ////////////////

    public function searchWarehouses(Request $request)
    {
        $term = $request->get('q', '');

        $warehouses = Warehouse::query()
            ->select('id', 'warehouse_name')
            ->when($term, function ($query) use ($term) {
                $query->where('warehouse_name', 'like', "%{$term}%");
            })
            ->limit(20)
            ->get();

        return response()->json($warehouses->map(function ($w) {
            return [
                'id' => $w->id,
                'text' => $w->warehouse_name,
            ];
        }));
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        $warehouseFilter = $request->get('warehouse_id');

        $allWarehouses = Warehouse::orderBy('warehouse_name')->get();

        $warehousesQuery = Warehouse::with(['warehouseStocks' => function ($q) use ($search) {
            $q->with('product')->orderByDesc('total_pieces');
            if ($search !== '') {
                $q->whereHas('product', function ($pq) use ($search) {
                    $pq->where('item_name', 'like', "%{$search}%")
                       ->orWhere('item_code', 'like', "%{$search}%");
                });
            }
        }])->orderBy('warehouse_name');

        if ($warehouseFilter && $warehouseFilter !== 'all') {
            $warehousesQuery->where('id', $warehouseFilter);
        }

        if ($search !== '') {
            $warehousesQuery->where(function ($q) use ($search) {
                $q->where('warehouse_name', 'like', "%{$search}%")
                  ->orWhereHas('warehouseStocks.product', function ($pq) use ($search) {
                      $pq->where('item_name', 'like', "%{$search}%")
                         ->orWhere('item_code', 'like', "%{$search}%");
                  });
            });
        }

        $warehouses = $warehousesQuery->get();

        $totalProducts = WarehouseStock::distinct('product_id')->count('product_id');
        $totalStockQty = (int) WarehouseStock::sum('total_pieces');
        $activeWarehouses = Warehouse::whereHas('warehouseStocks', function ($q) {
            $q->where('total_pieces', '>', 0);
        })->count();

        $whVariantStocks = StockMovement::where('ref_type', 'OPENING_STOCK')
            ->selectRaw('ref_id as warehouse_id, product_id, note, SUM(qty) as total_qty')
            ->groupBy('ref_id', 'product_id', 'note')
            ->get()
            ->keyBy(fn ($m) => $m->warehouse_id . '_' . $m->product_id . '_' . strtolower(trim((string) $m->note)));

        // Also include variant-wise Inward Gatepass & Purchase quantities
        $whVariantExtra = [];
        try {
            $inwardRows = \Illuminate\Support\Facades\DB::table('inward_gatepass_items as igi')
                ->join('inward_gatepasses as ig', 'ig.id', '=', 'igi.inward_gatepass_id')
                ->where('ig.status', 'pending')
                ->select('ig.warehouse_id', 'igi.product_id', 'igi.qty', 'igi.color')
                ->get();
            foreach ($inwardRows as $r) {
                $lbl = $this->normalizeVariantLabel($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->warehouse_id . '_' . $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                }
            }
        } catch (\Exception $e) {}

        try {
            $purchRows = \Illuminate\Support\Facades\DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->select('p.warehouse_id', 'pi.product_id', 'pi.qty', 'pi.color')
                ->get();
            foreach ($purchRows as $r) {
                $lbl = $this->normalizeVariantLabel($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->warehouse_id . '_' . $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                }
            }
        } catch (\Exception $e) {}

        try {
            $saleRows = \Illuminate\Support\Facades\DB::table('sale_items')
                ->select('warehouse_id', 'product_id', 'total_pieces', 'color')
                ->get();
            foreach ($saleRows as $r) {
                $lbl = $this->normalizeVariantLabel($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->warehouse_id . '_' . $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) - (int) $r->total_pieces;
                }
            }
        } catch (\Exception $e) {}

        try {
            $saleReturnRows = \Illuminate\Support\Facades\DB::table('sale_return_items')
                ->where(function ($q) {
                    $q->where('stock_condition', 'good')
                      ->orWhereNull('stock_condition');
                })
                ->select('warehouse_id', 'product_id', 'qty', 'color')
                ->get();
            foreach ($saleReturnRows as $r) {
                $lbl = $this->normalizeVariantLabel($r->color ?? null);
                if ($lbl !== '') {
                    $k = $r->warehouse_id . '_' . $r->product_id . '_' . $lbl;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                }
            }
        } catch (\Exception $e) {}

        try {
            $transferRows = \Illuminate\Support\Facades\DB::table('stock_movements as sm')
                ->join('stock_transfers as st', 'st.id', '=', 'sm.ref_id')
                ->whereIn('sm.ref_type', ['TRANSFER_IN', 'TRANSFER_OUT'])
                ->select('sm.ref_type', 'sm.product_id', 'sm.qty', 'sm.note', 'st.from_warehouse_id', 'st.to_warehouse_id')
                ->get();
            foreach ($transferRows as $r) {
                $lbl = strtolower(trim((string) ($r->note ?? '')));
                if ($lbl !== '' && ! str_starts_with($lbl, 'transfer ')) {
                    $whId = $r->ref_type === 'TRANSFER_IN' ? $r->to_warehouse_id : $r->from_warehouse_id;
                    if ($whId) {
                        $k = $whId . '_' . $r->product_id . '_' . $lbl;
                        $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + (int) $r->qty;
                    }
                }
            }
        } catch (\Exception $e) {}

        try {
            $adjRows = \Illuminate\Support\Facades\DB::table('stock_adjustments')
                ->select('warehouse_id', 'product_id', 'type', 'qty', 'variant_name')
                ->get();
            foreach ($adjRows as $r) {
                $vRaw = trim((string) ($r->variant_name ?? ''));
                $lbl = '';
                if (preg_match('/Size:\s*([^,]+),\s*Color:\s*([^)]+)/i', $vRaw, $m)) {
                    $lbl = strtolower(trim($m[1]) . ' (' . trim($m[2]) . ')');
                } else {
                    $lbl = $this->normalizeVariantLabel($vRaw);
                }
                if ($lbl !== '') {
                    $k = $r->warehouse_id . '_' . $r->product_id . '_' . $lbl;
                    $delta = ($r->type === 'add' ? 1 : -1) * (int) $r->qty;
                    $whVariantExtra[$k] = ($whVariantExtra[$k] ?? 0) + $delta;
                }
            }
        } catch (\Exception $e) {}

        // Use ReportingController::fetchItemStock() as single source of truth for variant-wise stock
        $reportVariantStockMap = [];
        try {
            $reportingController = app(\App\Http\Controllers\ReportingController::class);
            foreach ($warehouses as $whItem) {
                $subReq = new Request(['warehouse_id' => $whItem->id]);
                $resp = $reportingController->fetchItemStock($subReq);
                $data = $resp->getData(true);
                if (!empty($data['data']) && is_array($data['data'])) {
                    $perProdRows = [];
                    $perProdSum = [];
                    foreach ($data['data'] as $row) {
                        $pid = $row['id'] ?? null;
                        $vName = $row['item_name'] ?? '';
                        // Extract "Size | Color" or "Size (Color)" to match "size (color)"
                        $lbl = '';
                        if (preg_match('/\(([^)]+)\)\s*$/', $vName, $m)) {
                            $lbl = $this->normalizeVariantLabel($m[1]);
                        }
                        if ($pid && $lbl !== '') {
                            $bal = (float) ($row['balance'] ?? 0);
                            $rKey = $whItem->id . '_' . $pid . '_' . $lbl;
                            $perProdRows[$pid][$rKey] = $bal;
                            $perProdSum[$pid] = ($perProdSum[$pid] ?? 0) + $bal;
                        }
                    }
                    foreach ($perProdRows as $pid => $rowsMap) {
                        if (($perProdSum[$pid] ?? 0) > 0) {
                            foreach ($rowsMap as $rKey => $bal) {
                                $reportVariantStockMap[$rKey] = $bal;
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {}

        return view('admin_panel.warehouses.warehouse_stocks.index', compact(
            'warehouses',
            'allWarehouses',
            'totalProducts',
            'totalStockQty',
            'activeWarehouses',
            'whVariantStocks',
            'whVariantExtra',
            'reportVariantStockMap',
            'search',
            'warehouseFilter'
        ));
    }

    /**
     * Normalize a variant label (JSON, "size | color", or plain) to match "size (color)".
     */
    private function normalizeVariantLabel(?string $raw): string
    {
        $lbl = trim((string) ($raw ?? ''));
        if ($lbl === '') {
            return '';
        }

        if (!str_starts_with($lbl, '{') && !str_starts_with($lbl, '[')) {
            $b64 = base64_decode($lbl, true);
            if ($b64 !== false && (str_starts_with($b64, '{') || str_starts_with($b64, '['))) {
                $lbl = $b64;
            }
        }

        if (str_starts_with($lbl, '{') || str_starts_with($lbl, '[')) {
            $d = json_decode($lbl, true);
            if (is_array($d)) {
                if (isset($d['size']) || isset($d['color'])) {
                    $lbl = trim(($d['size'] ?? '') . (!empty($d['color']) ? ' (' . $d['color'] . ')' : ''));
                } elseif (isset($d[0])) {
                    $lbl = trim((string) $d[0]);
                }
            }
        }

        if (str_contains($lbl, '|')) {
            $parts = array_map('trim', explode('|', $lbl, 2));
            if ($parts[0] !== '' && $parts[1] !== '') {
                $lbl = $parts[0] . ' (' . $parts[1] . ')';
            } elseif ($parts[0] !== '') {
                $lbl = $parts[0];
            } else {
                $lbl = $parts[1];
            }
        }

        return strtolower(trim($lbl));
    }

    public function show($id)
    {
        return redirect()->route('warehouse_stocks.index');
    }

    // Removed create() and edit() pages as per request

    public function store(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'product_id' => 'required|exists:products,id',
            'total_pieces' => 'required|integer|min:0',
            'total_box' => 'required|integer|min:0',
            'remarks' => 'nullable|string|max:255',
        ]);

        try {
            $this->stockService->addStock(
                $validated['warehouse_id'],
                $validated['product_id'],
                $validated['total_pieces'],
                $validated['total_box'],
                $request->input('remarks')
            );

            return response()->json([
                'success' => true,
                'message' => 'Stock added successfully!',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error adding stock: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get data for editing a stock record via AJAX.
     * This allows us to populate the same modal for editing.
     */
    public function editData($id)
    {
        $stock = WarehouseStock::with(['product', 'warehouse'])->findOrFail($id);

        $piecesPerBox = $stock->product->pieces_per_box ?? 0;

        // Calculate current boxes/loose for display if needed
        $boxes = 0;
        $loose = $stock->total_pieces;

        if ($piecesPerBox > 0) {
            $boxes = floor($stock->total_pieces / $piecesPerBox);
            $loose = $stock->total_pieces % $piecesPerBox;
        }

        return response()->json([
            'id' => $stock->id,
            'warehouse_id' => $stock->warehouse_id,
            'warehouse_name' => $stock->warehouse->warehouse_name ?? '',
            'product_id' => $stock->product_id,
            'product_name' => $stock->product->item_name,
            'product_code' => $stock->product->item_code,
            'pieces_per_box' => $piecesPerBox,
            'total_pieces' => $stock->total_pieces,
            'image' => $stock->product->image ? asset('uploads/products/'.$stock->product->image) : null,
            'remarks' => $stock->remarks,
            // For editing, we might want to let them adjust the total quantity directly or add to it.
            // But usually "Edit" means setting the state.
            // However, the prompt implies "Add Stock" modal style for both.
            // If it is a true "Edit", we usually allow changing the absolute value.
            // Given the context of "Add Stock" modal, we will pre-fill getting ready for an *update*.
            // Since the user asked for "Edit" to open the "same model", we'll treat it as managing that record.
        ]);
    }

    public function update(Request $request, $id)
    {
        // For now, let's assume 'update' means adjusting the stock to a new value OR adding to it.
        // If we reuse the "Add Stock" modal logic, it usually *adds* to stock.
        // But "Edit" button implies changing the existing record.
        // Let's implement a standard update that *sets* the value, but logs the difference.

        $warehouseStock = WarehouseStock::findOrFail($id);

        $request->validate([
            'total_pieces' => 'required|integer|min:0',
            'remarks' => 'nullable|string',
        ]);

        DB::transaction(function () use ($request, $warehouseStock) {
            $oldQty = $warehouseStock->total_pieces;
            $newQty = $request->total_pieces;
            $delta = $newQty - $oldQty;

            if ($delta != 0) {
                // Update
                $warehouseStock->total_pieces = $newQty;
                $warehouseStock->remarks = $request->remarks;
                $warehouseStock->save();

                // Log Movement
                DB::table('stock_movements')->insert([
                    'product_id' => $warehouseStock->product_id,
                    'warehouse_id' => $warehouseStock->warehouse_id,
                    'type' => 'adjustment', // 'adjustment' for edit
                    'qty' => $delta, // Can be negative
                    'ref_type' => 'MANUAL_EDIT_MODAL',
                    'ref_id' => $warehouseStock->id,
                    'note' => 'Manual Stock Edit via Modal',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Stock updated successfully!',
        ]);
    }

    public function destroy(WarehouseStock $warehouseStock)
    {
        $warehouseStock->delete();

        return back()->with('success', 'Stock deleted successfully.');
    }

    // --- AJAX Methods ---

    public function searchProducts(Request $request)
    {
        $term = $request->get('q', '');

        $products = Product::query()
            ->select('id', 'item_name', 'item_code', 'pieces_per_box', 'image')
            ->when($term, function ($query) use ($term) {
                $query->where('item_name', 'like', "%{$term}%")
                    ->orWhere('item_code', 'like', "%{$term}%");
            })
            ->limit(20)
            ->get();

        return response()->json($products->map(function ($p) {
            return [
                'id' => $p->id,
                'text' => "{$p->item_code} - {$p->item_name}",
                'item_name' => $p->item_name,
                'item_code' => $p->item_code,
                'pieces_per_box' => $p->pieces_per_box ?? 0,
                'image' => $p->image ? asset('uploads/products/'.$p->image) : null,
            ];
        }));
    }

    public function getWarehouseStock(Request $request)
    {
        $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'product_id' => 'required|exists:products,id',
        ]);

        $stock = WarehouseStock::where('warehouse_id', $request->warehouse_id)
            ->where('product_id', $request->product_id)
            ->first();

        return response()->json([
            'total_pieces' => $stock ? $stock->total_pieces : 0,
        ]);
    }
}
