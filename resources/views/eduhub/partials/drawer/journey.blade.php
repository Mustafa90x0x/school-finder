{{-- Journey steps — numbered cards with an icon block and mint step badge. --}}
<h3 class="mt-6 text-lg font-bold text-navy">{{ $heading }}</h3>
<ol class="mt-5 space-y-4">
    @foreach ($steps as $i => [$icon, $title, $text])
        <li class="flex gap-3 rounded-xl border p-4">
            <span class="relative grid size-10 shrink-0 place-items-center rounded-full bg-primary/10 text-primary"><i data-lucide="{{ $icon }}" class="size-5"></i><span class="absolute -top-1.5 -end-1.5 grid size-5 place-items-center rounded-full bg-mint text-[10px] font-bold text-mint-foreground">{{ $i + 1 }}</span></span>
            <div>
                <h4 class="text-sm font-bold text-navy">{{ $title }}</h4>
                <p class="mt-1 text-xs leading-relaxed text-muted-foreground">{{ $text }}</p>
            </div>
        </li>
    @endforeach
</ol>