@if($errors->any() && old('_modal') === $modalId)
    <div class="rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">
        @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
    </div>
@endif
