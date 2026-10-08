{{-- رأس بطاقة قائمة: عنوان + تلميح + زر إضافة --}}
<div class="flex flex-wrap items-center justify-between gap-3 px-6 pt-5 pb-3">
    <div>
        <h2 class="text-xl font-bold font-display">{{ $title }}</h2>
        @if (! empty($hint))<p class="mt-1 text-sm text-muted">{{ $hint }}</p>@endif
    </div>
    @if (! empty($addEvent))
        <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('{{ $addEvent }}')">
            <x-icon name="plus" class="w-4 h-4" />{{ $addLabel }}
        </button>
    @endif
</div>
