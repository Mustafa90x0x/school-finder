{{-- Capability list — bordered rows with a sky icon block. --}}
<h3 class="text-lg font-bold text-navy">{{ $heading }}</h3>
<div class="mt-3 grid grid-cols-1 sm:grid-cols-2">
    @foreach ($items as [$icon, $title, $text])
        <div class="flex gap-3 border-b py-4 sm:pe-4">
            <span class="grid size-9 shrink-0 place-items-center rounded-md bg-sky/10 text-sky"><i data-lucide="{{ $icon }}" class="size-5"></i></span>
            <div>
                <h4 class="text-sm font-bold text-navy">{{ $title }}</h4>
                <p class="mt-1 text-xs leading-relaxed text-muted-foreground">{{ $text }}</p>
            </div>
        </div>
    @endforeach
</div>