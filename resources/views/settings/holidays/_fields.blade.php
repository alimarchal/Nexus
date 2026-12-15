<label class="text-sm"><span class="block text-xs font-semibold mb-1">Date <span class="text-red-600">*</span></span>
    <input type="date" name="date" required value="{{ $holiday?->date?->toDateString() ?? old('date', preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request('date')) ? request('date') : null) }}" class="w-full rounded-md border-gray-300 text-sm"></label>
<label class="text-sm"><span class="block text-xs font-semibold mb-1">Holiday <span class="text-red-600">*</span></span>
    <input name="name" required maxlength="150" value="{{ $holiday?->name ?? old('name') }}" class="w-full rounded-md border-gray-300 text-sm" placeholder="e.g. Kashmir Solidarity Day" @if ($focusName ?? false) autofocus @endif></label>
