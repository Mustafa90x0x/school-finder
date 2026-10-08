{{-- S01 بيانات المؤسسة (ص 62) --}}
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        <section class="sf-card p-5" aria-labelledby="m11-org-card" x-data>
            <div class="flex items-center justify-between gap-3">
                <h2 id="m11-org-card" class="font-display font-semibold text-base">{{ __('m11.rows.org.card') }}</h2>
                @include('settings.pages._editbtn', ['dlgRow' => 'card'])
            </div>
            @foreach ($rows as $row)
                @include('settings.pages._row', ['row' => $row, 'cardEdit' => true])
            @endforeach
            @if ($canManage)
                @include('settings.pages._dialog', ['dlgRow' => 'card', 'dlgTitle' => __('m11.rows.org.card'), 'dlgFields' => collect($rows)->flatMap(fn ($r) => $r['edit_fields'])->all(), 'dlgUnenforced' => collect($rows)->flatMap(fn ($r) => collect($r['edit_fields'])->reject(fn ($k) => $pages->fieldEnforced($r, $k)))->values()->all(), 'dlgNote' => null])
            @endif
        </section>
        <div class="m11-banner">
            <x-icon name="info" class="w-4 h-4 shrink-0" />
            <span class="text-xs flex-1">{{ __('m11.aside.org.banner') }}</span>
            <a class="sf-btn sf-btn-secondary" href="{{ route('organization.index') }}">{{ __('m11.aside.org.banner_cta') }}</a>
        </div>
        @include('settings.pages._others')
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.aside.org.impact_title'), 'kv' => __('m11.aside.org.impact'), 'text' => __('m11.aside.org.impact_note')])
        @include('settings.pages._aside', ['title' => __('m11.aside.org.split_title'), 'text' => __('m11.aside.org.split_text')])
    </aside>
</div>
