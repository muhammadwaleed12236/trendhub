<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockEntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OpeningStockController extends Controller
{
    protected $stockService;

    public function __construct(StockEntryService $stockService)
    {
        $this->stockService = $stockService;
    }

    /**
     * Display the Opening Stock entry page and recent warehouse stock list.
     */
    public function index()
    {
        $warehouses = Warehouse::orderBy('warehouse_name')->get();
        $warehouseMap = $warehouses->pluck('warehouse_name', 'id');

        $openingEntries = StockMovement::with(['product', 'branch'])
            ->where('ref_type', 'OPENING_STOCK')
            ->latest()
            ->paginate(15);

        $liveStocks = WarehouseStock::whereIn('product_id', $openingEntries->pluck('product_id')->unique())
            ->get()
            ->keyBy(fn ($s) => $s->warehouse_id . '_' . $s->product_id);

        return view('admin_panel.warehouses.opening_stock.index', compact('warehouses', 'warehouseMap', 'openingEntries', 'liveStocks'));
    }

    /**
     * Search products for Opening Stock entry (AJAX).
     */
    public function searchProducts(Request $request)
    {
        $term = trim($request->get('q', ''));
        $warehouseId = $request->get('warehouse_id');

        $products = Product::query()
            ->select('id', 'item_name', 'item_code', 'color')
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($q) use ($term) {
                    $q->where('item_name', 'like', "%{$term}%")
                      ->orWhere('item_code', 'like', "%{$term}%");
                });
            })
            ->orderBy('item_name')
            ->limit(25)
            ->get();

        $results = [];
        foreach ($products as $p) {
            $decoded = $p->color ? json_decode($p->color, true) : null;
            if (is_array($decoded) && count($decoded) > 0) {
                foreach ($decoded as $vIdx => $variant) {
                    if (is_array($variant)) {
                        $size = trim((string) ($variant['size'] ?? ''));
                        $color = trim((string) ($variant['color'] ?? $variant['name'] ?? $variant['variant_name'] ?? ''));
                        $label = $p->item_name;
                        if ($size !== '') {
                            $label .= ' ' . $size;
                        }
                        if ($color !== '' && strtolower($color) !== strtolower($p->item_name)) {
                            $label .= ' (' . $color . ')';
                        }
                    } else {
                        $label = trim($p->item_name . ' ' . (string) $variant);
                    }

                    $results[] = [
                        'id' => $p->id . '::' . $vIdx,
                        'text' => $label,
                        'sku' => $p->item_code ?? '',
                    ];
                }
            } else {
                $results[] = [
                    'id' => (string) $p->id,
                    'text' => $p->item_name,
                    'sku' => $p->item_code ?? '',
                ];
            }
        }

        return response()->json($results);
    }

    /**
     * Store Opening Stock entries for one or more products in a warehouse.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'remarks' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|string',
            'items.*.total_pieces' => 'required|integer|min:1',
        ]);

        $remarks = $validated['remarks'] ?: 'Opening Stock';

        try {
            DB::transaction(function () use ($validated, $remarks) {
                foreach ($validated['items'] as $item) {
                    $parts = explode('::', (string) $item['product_id']);
                    $productId = (int) $parts[0];
                    $vIdx = isset($parts[1]) ? (int) $parts[1] : null;
                    $totalPieces = (int) $item['total_pieces'];

                    $variantNote = '';
                    if ($vIdx !== null) {
                        $prod = Product::find($productId);
                        $decoded = $prod && $prod->color ? json_decode($prod->color, true) : null;
                        if (is_array($decoded) && isset($decoded[$vIdx])) {
                            $v = $decoded[$vIdx];
                            if (is_array($v)) {
                                $s = trim((string) ($v['size'] ?? ''));
                                $c = trim((string) ($v['color'] ?? $v['name'] ?? $v['variant_name'] ?? ''));
                                $variantNote = trim($s . ($c !== '' ? " ({$c})" : ''));

                                $decoded[$vIdx]['stock'] = (int) ($v['stock'] ?? 0) + $totalPieces;
                                $prod->color = json_encode($decoded);
                                $prod->save();
                            } else {
                                $variantNote = (string) $v;
                            }
                        }
                    }

                    $itemRemarks = $remarks;
                    if ($variantNote !== '') {
                        $itemRemarks = $remarks . ' - ' . $variantNote;
                    }

                    $stock = $this->stockService->addStock(
                        (int) $validated['warehouse_id'],
                        $productId,
                        $totalPieces,
                        0,
                        $itemRemarks
                    );

                    $stock->remarks = $itemRemarks;
                    $stock->save();

                    $movement = StockMovement::create([
                        'product_id' => $productId,
                        'type' => 'in',
                        'qty' => $totalPieces,
                        'ref_type' => 'OPENING_STOCK',
                        'ref_id' => (int) $validated['warehouse_id'],
                        'note' => $variantNote !== '' ? $variantNote : $remarks,
                    ]);
                    if (request()->filled('opening_date')) {
                        $movement->timestamps = false;
                        $movement->updated_at = \Carbon\Carbon::parse(request('opening_date'))->setTimeFrom(now());
                        $movement->save();
                    }
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Opening stock added successfully!',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error saving opening stock: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update an existing warehouse opening/live stock record.
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|integer|exists:warehouses,id',
            'total_pieces' => 'required|integer|min:0',
            'remarks' => 'nullable|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($validated, $id) {
                $movement = StockMovement::where('ref_type', 'OPENING_STOCK')->findOrFail($id);
                $oldWarehouseId = (int) $movement->ref_id;
                $newWarehouseId = (int) $validated['warehouse_id'];
                $oldQty = (int) $movement->qty;
                $newQty = (int) $validated['total_pieces'];
                $diff = $newQty - $oldQty;

                $movement->ref_id = $newWarehouseId;
                $movement->qty = $newQty;
                if (array_key_exists('remarks', $validated) && $validated['remarks'] !== null) {
                    $movement->note = $validated['remarks'];
                }
                if (request()->filled('opening_date')) {
                    $movement->timestamps = false;
                    $movement->updated_at = \Carbon\Carbon::parse(request('opening_date'))->setTimeFrom(now());
                }
                $movement->save();

                if ($oldWarehouseId !== $newWarehouseId) {
                    if ($oldWarehouseId) {
                        $oldStock = WarehouseStock::where('warehouse_id', $oldWarehouseId)
                            ->where('product_id', $movement->product_id)
                            ->first();
                        if ($oldStock) {
                            $oldStock->total_pieces = max(0, (int) ($oldStock->total_pieces ?? 0) - $oldQty);
                            $oldStock->save();
                        }
                    }
                    $newStock = WarehouseStock::firstOrNew([
                        'warehouse_id' => $newWarehouseId,
                        'product_id' => $movement->product_id,
                    ]);
                    $newStock->total_pieces = max(0, (int) ($newStock->total_pieces ?? 0) + $newQty);
                    $newStock->save();
                } elseif ($diff !== 0 && $movement->ref_id) {
                    $stock = WarehouseStock::firstOrNew([
                        'warehouse_id' => $movement->ref_id,
                        'product_id' => $movement->product_id,
                    ]);
                    $stock->total_pieces = max(0, (int) ($stock->total_pieces ?? 0) + $diff);
                    $stock->save();
                }

                if ($diff !== 0 && $movement->note) {
                    $prod = Product::find($movement->product_id);
                    $decoded = $prod && $prod->color ? json_decode($prod->color, true) : null;
                    if (is_array($decoded)) {
                        foreach ($decoded as $idx => $v) {
                            if (!is_array($v)) continue;
                            $s = trim((string) ($v['size'] ?? ''));
                            $c = trim((string) ($v['color'] ?? $v['name'] ?? $v['variant_name'] ?? ''));
                            $vLabel = trim($s . ($c !== '' ? " ({$c})" : ''));
                            if ($vLabel === $movement->note) {
                                $decoded[$idx]['stock'] = max(0, (int) ($v['stock'] ?? 0) + $diff);
                                $prod->color = json_encode($decoded);
                                $prod->save();
                                break;
                            }
                        }
                    }
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Opening stock updated successfully!',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating opening stock: ' . $e->getMessage(),
            ], 500);
        }
    }
}
