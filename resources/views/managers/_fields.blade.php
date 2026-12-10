<div class="uf-field">
    <label for="division_id">Division <span class="uf-req">*</span></label>
    <select id="division_id" name="division_id" required data-review="Division">
        <option value="">Select division</option>
        @foreach ($divisions as $division)
            <option value="{{ $division->id }}" @selected((string) old('division_id', $manager->division_id ?? '') === (string) $division->id)>
                {{ $division->name }}{{ $division->short_name ? ' ('.$division->short_name.')' : '' }}
            </option>
        @endforeach
    </select>
    @error('division_id') <p class="uf-error">{{ $message }}</p> @enderror
</div>
<div class="uf-field">
    <label for="manager_user_id">Manager <span class="uf-req">*</span></label>
    <select id="manager_user_id" name="manager_user_id" required data-review="Manager">
        <option value="">Select user</option>
        @foreach ($users as $user)
            <option value="{{ $user->id }}" @selected((string) old('manager_user_id', $manager->manager_user_id ?? '') === (string) $user->id)>{{ $user->name }} — {{ $user->email }}</option>
        @endforeach
    </select>
    <p class="ak-help">The person who heads and approves for this division. Only active users are listed.</p>
    @error('manager_user_id') <p class="uf-error">{{ $message }}</p> @enderror
</div>
<div class="uf-field" style="grid-column: 1 / -1">
    <label for="title">Title</label>
    <input id="title" type="text" name="title" value="{{ old('title', $manager->title ?? '') }}" maxlength="255" data-review="Title" placeholder="e.g. Divisional Head IT" autocomplete="off">
    @error('title') <p class="uf-error">{{ $message }}</p> @enderror
</div>
