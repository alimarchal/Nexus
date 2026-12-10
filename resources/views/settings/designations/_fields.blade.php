<div class="uf-field">
    <label for="name">Designation <span class="uf-req">*</span></label>
    <input id="name" type="text" name="name" value="{{ old('name', $designation->name ?? '') }}" required maxlength="120" data-review="Designation" placeholder="e.g. Branch Manager" autocomplete="off" autofocus>
    <p class="ak-help">Shown with the user's name on every audit entry.</p>
    @error('name') <p class="uf-error">{{ $message }}</p> @enderror
</div>
<div class="uf-field">
    <label for="is_active">Status <span class="uf-req">*</span></label>
    <select id="is_active" name="is_active" data-review="Status">
        <option value="1" @selected((string) old('is_active', isset($designation) ? (int) $designation->is_active : 1) === '1')>Active — can be assigned</option>
        <option value="0" @selected((string) old('is_active', isset($designation) ? (int) $designation->is_active : 1) === '0')>Inactive — kept on current users only</option>
    </select>
    @isset($designation)
        <p class="ak-help">Held by {{ $designation->users_count }} {{ \Illuminate\Support\Str::plural('user', $designation->users_count) }}.</p>
    @endisset
    @error('is_active') <p class="uf-error">{{ $message }}</p> @enderror
</div>
