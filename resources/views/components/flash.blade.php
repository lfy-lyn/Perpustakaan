@if (session('success'))
    <div class="p-3 rounded-lg bg-green-50 text-green-700 text-sm" role="status">
        {{ session('success') }}
    </div>
@endif

@if (session('error'))
    <div class="p-3 rounded-lg bg-red-50 text-red-700 text-sm" role="alert">
        {{ session('error') }}
    </div>
@endif
