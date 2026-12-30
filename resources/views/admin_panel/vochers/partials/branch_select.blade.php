@if(auth()->check() && (auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('super admin') || auth()->user()->hasRole('super-admin')))
    @php
        $__createBranches = \App\Models\Branch::orderBy('name')->get();
    @endphp
    <div class="col-md-3 mb-2">
        <label class="form-label fw-bold">Branch <span class="text-danger">*</span></label>
        <select name="branch_id" class="form-control form-select" required>
            <option value="">-- Select Branch --</option>
            @foreach($__createBranches as $__b)
                <option value="{{ $__b->id }}">{{ $__b->name }}</option>
            @endforeach
        </select>
    </div>
@endif
