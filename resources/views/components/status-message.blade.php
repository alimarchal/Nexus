@if (session('success'))
    <div data-flash="success" {{ $attributes->merge(['class' => 'w-full bg-green-100 border-l-4 border-green-500 text-green-700 p-4 max-w-7xl mx-auto sm:px-6 lg:px-8 mb-2 shadow-xl']) }}
         role="alert">
        <p class="font-bold">Success</p>
        <p>{{ session('success') }}</p>
    </div>
@endif

@if (session('error'))
    <div data-flash="error" {{ $attributes->merge(['class' => 'w-full max-w-7xl mx-auto sm:px-6 lg:px-8 bg-red-100 border-l-4 border-red-500 text-red-700 py-4']) }}
         role="alert">
        <p class="font-bold">Error</p>
        <p>{{ session('error') }}</p>
    </div>
@endif

@if (session('warning'))
    <div data-flash="warning" {{ $attributes->merge(['class' => 'w-full max-w-7xl mx-auto bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4']) }}
         role="alert">
        <p class="font-bold">Warning</p>
        <p>{{ session('warning') }}</p>
    </div>
@endif

@if (session('info'))
    <div data-flash="info" {{ $attributes->merge(['class' => 'w-full max-w-7xl mx-auto bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4']) }}
         role="alert">
        <p class="font-bold">Information</p>
        <p>{{ session('info') }}</p>
    </div>
@endif
