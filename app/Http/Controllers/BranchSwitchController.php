<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Http\Request;

class BranchSwitchController extends Controller
{
    public function switch(Request $request)
    {
        $branchId = $request->input('branch_id');

        if ($branchId === 'all') {
            session(['active_branch_id' => 'all']);
            return back()->with('success', 'Switched to All Branches view.');
        }

        $branch = Branch::findOrFail($branchId);
        session(['active_branch_id' => $branch->id]);

        return back()->with('success', 'Switched to branch: ' . $branch->name);
    }
}
