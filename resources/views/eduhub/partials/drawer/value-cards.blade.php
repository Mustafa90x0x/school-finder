{{-- Value cards — the 2×2 tone cards shared by every feature drawer. --}}
<div class="mt-4 grid grid-cols-2 gap-3">
    @foreach ($cards as [$icon, $title, $text, $tone])
        <div class="rounded-xl border bg-card p-4 text-center">
            <span class="mx-auto grid size-11 place-items-center rounded-full {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-5"></i></span>
            <h4 class="mt-3 text-sm font-bold text-navy">{{ $title }}</h4>
            <p class="mt-1 text-xs leading-relaxed text-muted-foreground">{{ $text }}</p>
        </div>
    @endforeach
</div>