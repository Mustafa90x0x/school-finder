{{-- Benefits list — check bullets for the «فوائد لك» tab. --}}
<h3 class="mt-6 text-lg font-bold text-navy">{{ $heading }}</h3>
<ul class="mt-5 space-y-5">
    @foreach ($items as $text)
        <li class="flex gap-3 text-sm leading-relaxed text-foreground"><i data-lucide="check" class="mt-1 size-4 shrink-0 text-success"></i>{{ $text }}</li>
    @endforeach
</ul>