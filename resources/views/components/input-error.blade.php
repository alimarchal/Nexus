@props(['for'])

@error($for)
    <p {{ $attributes->merge(['class' => 'text-sm text-red-600', 'data-error-for' => $for]) }}>{{ $message }}</p>
@enderror
