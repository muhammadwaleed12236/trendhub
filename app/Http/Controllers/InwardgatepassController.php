<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InwardGatepass;
use App\Models\InwardGatepassItem;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Vendor;
use App\Models\Warehouse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InwardgatepassController extends Controller
{
    public function pdf($id)
    {
        $gatepass = InwardGatepass::with(['branch', 'warehouse', 'vendor', 'items.product'])->findOrFail($id);
        $pdf = Pdf::loadView('admin_panel.inward.pdf', compact('gatepass'));

        return $pdf->download('gatepass_'.$gatepass->id.'.pdf');
    }

    // LIST
    public function index()
    {
        $gatepasses = InwardGatepass::with('items.product', 'branch', 'warehouse', 'vendor')->latest()->get();

        return view('admin_panel.inward.index', compact('gatepasses'));
    }

    // CREATE FORM
    public function create()
    {
        $branches = Branch::orderBy('name')->get();
        $warehouses = Warehouse::orderBy('warehouse_name')->get();
        $vendors = Vendor::orderBy('name')->get();
        $categories = \App\Models\Category::orderBy('name')->get();

        return view('admin_panel.inward.create', compact('branches', 'warehouses', 'vendors', 'categories'));
    }

    // QUICK CREATE / UPDATE PRODUCT + VARIANTS FOR GATEPASS (NO COSTING)
    public function quickProductStore(Request $request)
    {
        $request->validate([
            'product_id' => 'nullable|exists:products,id',
            'category_id' => 'required_without:product_id',
            'base_product_name' => 'required|string',
            'variant_size' => 'required|array|min:1',
            'variant_color' => 'required|array|min:1',
            'qty' => 'required|array|min:1',
        ]);

        $product = null;
        if ($request->filled('product_id')) {
            $product = Product::findOrFail($request->product_id);
        } else {
            $existing = Product::where('item_name', trim($request->base_product_name))->first();
            if ($existing) {
                $product = $existing;
            } else {
                $lastCode = Product::max('id') ?? 0;
                $itemCode = 'ITEM-' . str_pad($lastCode + 1, 4, '0', STR_PAD_LEFT);
                $product = Product::create([
                    'creater_id' => auth()->id() ?? 1,
                    'category_id' => $request->category_id,
                    'sub_category_id' => $request->sub_category_id,
                    'item_code' => $itemCode,
                    'item_name' => trim($request->base_product_name),
                    'size_mode' => 'by_size',
                    'is_active' => 1,
                    'total_m2' => 0,
                    'total_stock_qty' => 0,
                ]);
            }
        }

        $existingVariants = [];
        if (!empty($product->color)) {
            $decoded = json_decode($product->color, true);
            if (is_array($decoded)) {
                $existingVariants = $decoded;
            }
        }

        $sizes = $request->input('variant_size', []);
        $colors = $request->input('variant_color', []);
        $qtys = $request->input('qty', []);
        $addedRows = [];

        foreach ($sizes as $i => $sizeStr) {
            $sizeVal = trim((string) $sizeStr);
            $colorVal = trim((string) ($colors[$i] ?? ''));
            $q = (float) ($qtys[$i] ?? 0);
            if ($sizeVal === '' && $colorVal === '') {
                continue;
            }

            $matched = null;
            foreach ($existingVariants as $ev) {
                if (
                    strtolower(trim((string) ($ev['size'] ?? ''))) === strtolower($sizeVal) &&
                    strtolower(trim((string) ($ev['color'] ?? ''))) === strtolower($colorVal)
                ) {
                    $matched = $ev;
                    break;
                }
            }

            if (!$matched) {
                $matched = [
                    'name' => trim($product->item_name),
                    'size' => $sizeVal ?: '-',
                    'color' => $colorVal ?: '-',
                    'stock' => 0,
                    'initial_stock' => 0,
                    'orig_initial_stock' => 0,
                    'sale_price' => (string) ($product->sale_price_per_piece ?? 0),
                    'wholesale_price' => (string) ($product->wholesale_price ?? 0),
                    'weight_per_piece' => '0',
                    'purch_price' => (string) ($product->purchase_price_per_piece ?? 0),
                    'alert' => '0',
                    'barcode' => (string) rand(100000, 999999),
                    'conv_factor' => 1,
                    'is_base_variant' => empty($existingVariants) ? '1' : '0',
                    'unit' => 'Pcs',
                ];
                $existingVariants[] = $matched;
            }

            if ($q > 0) {
                $addedRows[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->item_name,
                    'item_code' => $product->item_code,
                    'variant_json' => json_encode($matched),
                    'variant_label' => ($matched['size'] ?? '-') . ' / ' . ($matched['color'] ?? '-'),
                    'qty' => $q,
                ];
            }
        }

        $product->color = json_encode($existingVariants);
        $product->save();
        $product->load('brand');

        $brandName = $product->brand->name ?? '';
        foreach ($addedRows as &$row) {
            $row['brand'] = $brandName;
        }
        unset($row);

        return response()->json([
            'success' => true,
            'rows' => $addedRows,
        ]);
    }

    // STORE (movements + stocks)
    public function store(Request $request)
    {
        $request->merge([
            'branch_id' => $request->input('branch_id') ?: (\App\Models\Branch::value('id') ?? 1),
            'warehouse_id' => $request->input('warehouse_id') ?: (\App\Models\Warehouse::value('id') ?? 1),
        ]);

        $request->validate([
            'branch_id' => 'nullable|integer',
            'warehouse_id' => 'required|exists:warehouses,id',
            'vendor_id' => 'required|exists:vendors,id',
            'gatepass_date' => 'required|date',
            'product_id' => 'required|array|min:1',
            'product_id.*' => 'required|exists:products,id',
            'qty' => 'required|array',
            'qty.*' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:200',
            'transport_name' => 'nullable|string|max:200',
        ]);

        DB::transaction(function () use ($request) {
            $nextGpNo = 'GP-' . str_pad((InwardGatepass::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT);
            $gatepass = InwardGatepass::create([
                'gatepass_no' => $nextGpNo,
                'branch_id' => $request->branch_id,
                'warehouse_id' => $request->warehouse_id,
                'vendor_id' => $request->vendor_id,
                'gatepass_date' => $request->gatepass_date,
                'note' => $request->note,
                'transport_name' => $request->transport_name,
                'created_by' => auth()->id(),
                'status' => 'pending',
            ]);

            $pids = $request->input('product_id', []);
            $colors = $request->input('color', []);
            $qtys = $request->input('qty', []);

            $now = now();
            $movementRows = [];

            for ($i = 0; $i < count($pids); $i++) {
                $pid = (int) ($pids[$i] ?? 0);
                $col = $colors[$i] ?? null;
                $q = (float) ($qtys[$i] ?? 0);
                if (! $pid || $q <= 0) {
                    continue;
                }

                InwardGatepassItem::create([
                    'inward_gatepass_id' => $gatepass->id,
                    'product_id' => $pid,
                    'color' => $col,
                    'qty' => $q,
                ]);

                // movement (+)
                $movementRows[] = [
                    'product_id' => $pid,
                    'type' => 'in',
                    'qty' => $q,
                    'ref_type' => 'INWARD',
                    'ref_id' => $gatepass->id,
                    'note' => 'Inward gatepass',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // stocks upsert
                $this->upsertStocks($pid, +$q, (int) $request->branch_id, (int) $request->warehouse_id);
                $this->syncProductStock($pid, +$q, $col);
            }

            if (! empty($movementRows)) {
                DB::table('stock_movements')->insert($movementRows);
            }
        });

        return redirect()->route('InwardGatepass.home')
            ->with('success', 'Inward Gatepass Created Successfully');
    }

    // SHOW
    public function show($id)
    {
        $gatepass = InwardGatepass::with('items.product', 'branch', 'warehouse', 'vendor')->findOrFail($id);

        return view('admin_panel.inward.show', compact('gatepass'));
    }

    // EDIT FORM
    public function edit($id)
    {
        $gatepass = InwardGatepass::with('items')->findOrFail($id);
        $branches = Branch::orderBy('name')->get();
        $warehouses = Warehouse::orderBy('warehouse_name')->get();
        $vendors = Vendor::orderBy('name')->get();

        return view('admin_panel.inward.edit', compact('gatepass', 'branches', 'warehouses', 'vendors'));
    }

    // UPDATE (delta movements + stocks)
    public function update(Request $request, $id)
    {
        $request->validate([
            'branch_id' => 'nullable|integer',
            'warehouse_id' => 'required|exists:warehouses,id',
            'vendor_id' => 'required|exists:vendors,id',
            'gatepass_date' => 'required|date',
            'product_id' => 'required|array|min:1',
            'product_id.*' => 'required|exists:products,id',
            'qty' => 'required|array',
            'qty.*' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:200',
            'transport_name' => 'nullable|string|max:200',
        ]);

        DB::transaction(function () use ($request, $id) {
            $gatepass = InwardGatepass::with('items')->findOrFail($id);
            $oldBranch = (int) $gatepass->branch_id;
            $oldWh = (int) $gatepass->warehouse_id;

            // old totals per product
            $oldMap = $gatepass->items->groupBy('product_id')->map(fn ($g) => (float) $g->sum('qty'));

            // new items map
            $pids = $request->input('product_id', []);
            $qtys = $request->input('qty', []);
            $newMap = collect();
            for ($i = 0; $i < count($pids); $i++) {
                $pid = (int) ($pids[$i] ?? 0);
                $q = (float) ($qtys[$i] ?? 0);
                if (! $pid || $q <= 0) {
                    continue;
                }
                $newMap[$pid] = ($newMap[$pid] ?? 0) + $q;
            }

            // header update
            $gatepass->update([
                'branch_id' => $request->branch_id,
                'warehouse_id' => $request->warehouse_id,
                'vendor_id' => $request->vendor_id,
                'gatepass_date' => $request->gatepass_date,
                'note' => $request->note,
                'transport_name' => $request->transport_name,
            ]);

            // replace items (preserve color per product/row)
            $oldColors = $gatepass->items->pluck('color', 'product_id');
            $colors = $request->input('color', []);
            InwardGatepassItem::where('inward_gatepass_id', $gatepass->id)->delete();
            for ($i = 0; $i < count($pids); $i++) {
                $pid = (int) ($pids[$i] ?? 0);
                $q = (float) ($qtys[$i] ?? 0);
                if (! $pid || $q <= 0) {
                    continue;
                }
                $col = $colors[$i] ?? ($oldColors[$pid] ?? null);
                InwardGatepassItem::create([
                    'inward_gatepass_id' => $gatepass->id,
                    'product_id' => $pid,
                    'color' => $col,
                    'qty' => $q,
                ]);

                // Ensure any new variant added on edit is also registered on Product->color
                if (! empty($col)) {
                    $inVar = is_string($col) ? json_decode($col, true) : $col;
                    if (is_array($inVar) && (! empty($inVar['size']) || ! empty($inVar['color']))) {
                        $product = Product::find($pid);
                        if ($product) {
                            $exVars = [];
                            if (! empty($product->color)) {
                                $decoded = is_string($product->color) ? json_decode($product->color, true) : $product->color;
                                if (is_array($decoded)) {
                                    $exVars = $decoded;
                                }
                            }
                            $inSize = trim($inVar['size'] ?? '');
                            $inColor = trim($inVar['color'] ?? '');
                            $exists = false;
                            foreach ($exVars as $exVar) {
                                if (
                                    strcasecmp(trim($exVar['size'] ?? ''), $inSize) === 0 &&
                                    strcasecmp(trim($exVar['color'] ?? ''), $inColor) === 0
                                ) {
                                    $exists = true;
                                    break;
                                }
                            }
                            if (! $exists) {
                                $exVars[] = [
                                    'size' => $inSize,
                                    'color' => $inColor,
                                    'purch_price' => (float) ($product->purchase_price_per_piece ?? 0),
                                    'sale_price' => (float) ($product->sale_price_per_piece ?? 0),
                                    'wholesale_price' => (float) ($product->sale_price_per_piece ?? 0),
                                ];
                                $product->color = json_encode(array_values($exVars));
                                $product->save();
                            }
                        }
                    }
                }
            }

            // deltas
            $now = now();
            $movs = [];
            $allKeys = $oldMap->keys()->merge($newMap->keys())->unique();

            $newWh = (int) $request->warehouse_id;
            if ($oldWh !== $newWh) {
                foreach ($oldMap as $pid => $oldQ) {
                    if ($oldQ > 0) {
                        $this->upsertStocks((int) $pid, -$oldQ, $oldBranch, $oldWh);
                    }
                }
                foreach ($newMap as $pid => $newQ) {
                    if ($newQ > 0) {
                        $this->upsertStocks((int) $pid, +$newQ, (int) $request->branch_id, $newWh);
                    }
                }
                foreach ($allKeys as $pid) {
                    $delta = (float) ($newMap[$pid] ?? 0) - (float) ($oldMap[$pid] ?? 0);
                    if ($delta != 0) {
                        $this->syncProductStock((int) $pid, $delta, $oldColors[$pid] ?? null);
                    }
                }
            } else {
                foreach ($allKeys as $pid) {
                    $oldQ = (float) ($oldMap[$pid] ?? 0);
                    $newQ = (float) ($newMap[$pid] ?? 0);
                    $delta = $newQ - $oldQ;
                    if ($delta == 0) {
                        continue;
                    }

                    $type = $delta > 0 ? 'in' : 'out';
                    $qty = abs($delta);

                    $movs[] = [
                        'product_id' => (int) $pid,
                        'type' => $type,
                        'qty' => $qty,
                        'ref_type' => 'INWARD_EDIT',
                        'ref_id' => $gatepass->id,
                        'note' => 'Inward edit delta',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $this->upsertStocks((int) $pid, ($type === 'in' ? +$qty : -$qty), (int) $request->branch_id, $newWh);
                    $this->syncProductStock((int) $pid, ($type === 'in' ? +$qty : -$qty), $oldColors[$pid] ?? null);
                }
            }

            if (! empty($movs)) {
                DB::table('stock_movements')->insert($movs);
            }
        });

        return redirect()->route('InwardGatepass.home')->with('success', 'Inward Gatepass Updated Successfully');
    }

    // DELETE (reverse movements + stocks)
    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $gatepass = InwardGatepass::with('items')->findOrFail($id);
            $now = now();
            $movs = [];

            foreach ($gatepass->items as $item) {
                // log reverse movement
                $movs[] = [
                    'product_id' => (int) $item->product_id,
                    'type' => 'out',
                    'qty' => (float) $item->qty,
                    'ref_type' => 'INWARD_DELETE',
                    'ref_id' => $gatepass->id,
                    'note' => 'Delete inward (reverse)',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // direct stock rollback (NO upsertStocks)
                $stock = \App\Models\WarehouseStock::where('product_id', $item->product_id)
                    ->where('warehouse_id', $gatepass->warehouse_id)
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    $newQty = max(0, $stock->quantity - $item->qty);
                    $stock->quantity = $newQty;
                    $stock->save();
                }
            }

            if (! empty($movs)) {
                DB::table('stock_movements')->insert($movs);
            }

            InwardGatepassItem::where('inward_gatepass_id', $gatepass->id)->delete();
            $gatepass->delete();
        });

        return redirect()->route('InwardGatepass.home')
            ->with('success', 'Inward Gatepass Deleted Successfully');
    }

    // PRODUCT SEARCH (grouped where fix)
    public function searchProducts(Request $request)
    {
        $q = $request->get('q', '');
        $products = Product::with('brand')
            ->where(function ($x) use ($q) {
                $x->where('item_name', 'like', "%{$q}%")
                    ->orWhere('item_code', 'like', "%{$q}%");
            })
            ->limit(10)
            ->get();

        return response()->json($products);
    }

    // --- small helper (same as ProductController) ---
    private function upsertStocks(int $productId, float $qtyDelta, int $branchId, int $warehouseId): void
    {
        $stock = \App\Models\WarehouseStock::where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            $stock->quantity += $qtyDelta;
            $stock->total_pieces = (float) ($stock->total_pieces ?? 0) + $qtyDelta;
            $stock->save();
        } else {
            \App\Models\WarehouseStock::create([
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'quantity' => $qtyDelta,
                'total_pieces' => $qtyDelta,
                'price' => 0,
            ]);
        }
    }

    private function syncProductStock(int $productId, float $qtyDelta, ?string $color = null): void
    {
        $product = Product::lockForUpdate()->find($productId);
        if (! $product) {
            return;
        }

        $product->total_stock_qty = (float) ($product->total_stock_qty ?? 0) + $qtyDelta;

        if (! empty($product->color)) {
            $variants = json_decode($product->color, true);
            if (is_array($variants) && count($variants) > 0 && isset($variants[0]['name'])) {
                $decodedCol = is_string($color) ? json_decode($color, true) : null;
                $needle = strtolower(trim((string) $color));
                $targetName = is_array($decodedCol) ? strtolower(trim((string) ($decodedCol['name'] ?? ''))) : '';
                $targetSize = is_array($decodedCol) ? strtolower(trim((string) ($decodedCol['size'] ?? ''))) : '';
                $targetColor = is_array($decodedCol) ? strtolower(trim((string) ($decodedCol['color'] ?? ''))) : '';

                foreach ($variants as &$v) {
                    $vName = strtolower(trim((string) ($v['name'] ?? '')));
                    $vSize = strtolower(trim((string) ($v['size'] ?? '')));
                    $vColor = strtolower(trim((string) ($v['color'] ?? '')));

                    $matched = false;
                    if (is_array($decodedCol)) {
                        if ($targetName !== '' && $vName === $targetName) {
                            $matched = true;
                        } elseif ($targetSize !== '' && $targetColor !== '' && $vSize === $targetSize && $vColor === $targetColor) {
                            $matched = true;
                        }
                    } elseif ($needle !== '' && ($vName === $needle || $vColor === $needle)) {
                        $matched = true;
                    }

                    if ($matched) {
                        if (! isset($v['orig_initial_stock']) && ! isset($v['initial_stock'])) {
                            $v['orig_initial_stock'] = (float) ($v['stock'] ?? 0);
                        }
                        $v['stock'] = (float) ($v['stock'] ?? 0) + $qtyDelta;
                        break;
                    }
                }
                unset($v);
                $product->color = json_encode($variants);
            }
        }

        $product->save();
    }
}
