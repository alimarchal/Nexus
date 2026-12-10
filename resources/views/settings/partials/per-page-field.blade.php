{{-- Rows per page for the settings lists. Part of the filter form: it changes nothing until Apply. --}}
<div class="ak-field">
    <label for="f_per_page">Rows per page</label>
    <select id="f_per_page" name="per_page">
        @foreach (\App\Support\ListPerPage::OPTIONS as $option)
            <option value="{{ $option }}" @selected($perPage === $option)>{{ \App\Support\ListPerPage::label($option) }}</option>
        @endforeach
    </select>
</div>
