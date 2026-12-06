<label class="text-sm"><span class="block text-xs font-semibold mb-1">Code <span class="text-red-600">*</span></span>
    <input name="code" required maxlength="30" value="{{ $category?->code }}" class="w-full rounded-md border-gray-300 text-sm uppercase" placeholder="PEP"></label>
<label class="text-sm"><span class="block text-xs font-semibold mb-1">Name <span class="text-red-600">*</span></span>
    <input name="name" required maxlength="120" value="{{ $category?->name }}" class="w-full rounded-md border-gray-300 text-sm"></label>
<label class="text-sm"><span class="block text-xs font-semibold mb-1">Level (higher is riskier) <span class="text-red-600">*</span></span>
    <input type="number" name="level" required min="1" max="99" value="{{ $category?->level ?? 1 }}" class="w-full rounded-md border-gray-300 text-sm"></label>
<label class="text-sm"><span class="block text-xs font-semibold mb-1">Note (e.g. the SBP circular)</span>
    <input name="note" maxlength="500" value="{{ $category?->note }}" class="w-full rounded-md border-gray-300 text-sm"></label>
<label class="flex items-center gap-2 text-sm"><input type="hidden" name="requires_compliance" value="0"><input type="checkbox" name="requires_compliance" value="1" @checked($category?->requires_compliance)> Compliance suggested</label>
<label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($category?->is_active ?? true)> Active</label>
