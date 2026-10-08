{{-- M06 S02 البيانات الأساسية (لوحة التصميم ص 29): نموذج البيانات العامة + الشعار والعلامة + العنوان الرئيسي (+ الشهادات) --}}
@php
    $b = fn (string $key, array $r = []) => __('m06.basics.' . $key, $r);
    $err = $errors->getBag('m06');
    $v = fn (string $field) => old($field, $basicValues[$field] ?? null);
    $required = config('schoolfinder.org.publish.required_fields', []);
    $optional = fn (string $field) => in_array($field, $required, true) ? '' : ' <span class="text-muted font-normal">' . e($b('optional')) . '</span>';
    $conflict = session('m06_conflict');
    $original = base64_encode(json_encode($basicValues, JSON_UNESCAPED_UNICODE));
    $links = array_values(array_filter((array) old('social_links', $basicValues['social_links'] ?? []))) ?: [''];
    $showsEn = old('display_languages', $basicValues['display_languages'] ?? 'ar') === 'ar_en';
    $enMissing = $showsEn && (blank($basicValues['description_en'] ?? null) || blank($basicValues['about_en'] ?? null));
    $isEmpty = blank($org->description) && blank($org->phone) && blank($org->email) && blank($org->address);
    $field = function (string $name, string $label, array $opts = []) use ($v, $err, $canWrite) {
        return view('organization.tabs._m06_field', compact('name', 'label', 'opts', 'v', 'err', 'canWrite'));
    };
@endphp

<div x-data="{ dirty: false, showDiff: false }"
     x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = ''; }">

    {{-- تعديل غير محفوظ --}}
    <section x-cloak x-show="dirty" class="m06-card flex flex-wrap items-center gap-3 px-5 py-4 mb-4 !border-[#C9922B] !bg-[#FDF8EE]" role="status">
        <span class="m06-bd b-amber">{{ $b('dirty_badge') }}</span>
        <p class="grow text-xs leading-relaxed m-0">{{ $b('dirty_body') }}</p>
        <button type="button" class="sf-btn sf-btn-secondary" @click="$refs.form.reset(); dirty = false">{{ $b('undo') }}</button>
        <button type="submit" form="m06-basics" class="sf-btn sf-btn-primary" @click="dirty = false">{{ __('m06.save') }}</button>
    </section>

    {{-- تعارض تعديل --}}
    @if ($conflict)
        <section class="m06-card px-5 py-4 mb-4 !border-[#B4453C] !bg-[#FBF0EF]" role="alert">
            <div class="flex flex-wrap items-center gap-3">
                <span class="m06-bd b-red">{{ $b('conflict_badge') }}</span>
                <p class="grow text-xs leading-relaxed m-0">{{ $b('conflict_body') }}</p>
                <button type="button" class="sf-btn sf-btn-secondary" @click="showDiff = !showDiff" :aria-expanded="showDiff">{{ $b('show_diff') }}</button>
                <a href="{{ $tabUrl('basic') }}" class="sf-btn sf-btn-primary">{{ $b('reload') }}</a>
            </div>
            <div x-cloak x-show="showDiff" class="mt-3 overflow-x-auto">
                <table class="sf-table w-full text-sm">
                    <thead><tr><th class="text-right">{{ __('m06.versions.col_changes') }}</th><th class="text-right">{{ $b('diff_current') }}</th><th class="text-right">{{ $b('diff_mine') }}</th></tr></thead>
                    <tbody>
                        @foreach ($conflict as $f => $pair)
                            <tr>
                                <td class="font-semibold">{{ \App\Services\OrgDraftService::fieldLabel($f) }}</td>
                                <td>{{ is_array($pair['current']) ? implode('، ', $pair['current']) : ($pair['current'] ?? '—') }}</td>
                                <td>{{ is_array($pair['mine']) ? implode('، ', array_filter($pair['mine'])) : ($pair['mine'] ?? '—') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="m06-note">{{ $b('keep_mine') }}: {{ __('m06.save') }} ↓</p>
            </div>
        </section>
    @endif

    @if ($isEmpty && ! $errors->any())
        <section class="m06-card mb-4">
            <div class="m06-emp !py-6">
                <h3>{{ $b('empty_title') }}</h3>
                <p>{{ $b('empty_body') }}</p>
            </div>
        </section>
    @endif

    <div class="flex flex-col lg:flex-row gap-5 items-start">
        <div class="flex-1 min-w-0 w-full">
            <form id="m06-basics" x-ref="form" method="POST" action="{{ route('organization.basics.update') }}" class="m06-card overflow-hidden" novalidate
                  @input="dirty = true" @change="dirty = true" @submit="dirty = false">
                @csrf
                <input type="hidden" name="original" value="{{ $original }}">
                <div class="m06-info">
                    <x-icon name="info" class="w-4 h-4 shrink-0" />
                    <span class="grow">{{ $b('notice') }}</span>
                    @unless ($canWrite)<span class="m06-bd b-gray">{{ __('m06.states.read_only') }}</span>@endunless
                </div>
                @if ($err->any())
                    <div class="mx-6 mt-4 rounded-xl bg-red-100 border border-red-500/30 px-4 py-3 text-sm text-red-700" role="alert">{{ collect($err->all())->implode(' • ') }}</div>
                @endif
                <fieldset @disabled(! $canWrite) class="grid grid-cols-1 md:grid-cols-2 gap-x-5 gap-y-4 px-6 py-5">
                    <legend class="sr-only">{{ __('messages.org.tabs.basic') }}</legend>
                    {!! $field('name', __('m06.fields.name'), ['required' => true]) !!}
                    {!! $field('legal_name', __('m06.fields.legal_name'), ['hint' => $b('legal_hint')]) !!}
                    {!! $field('description', __('m06.fields.description'), ['hint' => $b('short_hint')]) !!}
                    <div class="m06-fld">
                        <label for="o-display_languages">{{ __('m06.fields.display_languages') }}</label>
                        <select id="o-display_languages" name="display_languages" aria-describedby="o-display_languages-h">
                            @foreach ($b('langs') as $key => $label)
                                <option value="{{ $key }}" @selected($v('display_languages') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="hint" id="o-display_languages-h">{{ $b('langs_hint') }}</div>
                    </div>
                    {!! $field('about', __('m06.fields.about'), ['textarea' => 4, 'wide' => true, 'hint' => $enMissing ? $b('en_missing') : null]) !!}
                    @if ($showsEn)
                        {!! $field('description_en', __('m06.fields.description_en'), ['ltr' => true]) !!}
                        {!! $field('about_en', __('m06.fields.about_en'), ['textarea' => 3, 'ltr' => true]) !!}
                    @endif
                    {!! $field('phone', __('m06.fields.phone'), ['ltr' => true, 'type' => 'tel']) !!}
                    {!! $field('email', __('m06.fields.email'), ['ltr' => true, 'type' => 'email']) !!}
                    {!! $field('website', __('m06.fields.website') . $optional('website'), ['ltr' => true, 'raw' => true]) !!}
                    <div class="m06-fld" x-data="{ links: @js($links) }">
                        <span class="m06-lbl" id="o-social-l">{!! e(__('m06.fields.social_links')) !!} <span class="text-muted font-normal">{{ $b('optional') }}</span></span>
                        <template x-for="(link, i) in links" :key="i">
                            <input type="text" name="social_links[]" x-model="links[i]" placeholder="{{ $b('add_link') }}" dir="ltr" class="!text-right mb-2" aria-labelledby="o-social-l">
                        </template>
                        <button type="button" class="text-xs font-medium text-primary-700 hover:underline" x-show="links.length < 6" @click="links.push('')">+ {{ $b('add_another') }}</button>
                    </div>
                </fieldset>
                <div class="flex flex-wrap items-center gap-3 px-6 py-3.5 bg-[#FAF8F4] border-t border-[#EEEBE4]">
                    @if ($changes->isNotEmpty())
                        <span class="m06-bd b-amber">{{ $b('draft_badge') }}</span>
                    @else
                        <span class="m06-bd b-green">{{ $b('synced_badge') }}</span>
                    @endif
                    <span class="grow text-xs text-muted">{{ $lastSave ? $b('last_save', ['when' => \App\Services\OrgDraftService::when($lastSave['at']), 'by' => $lastSave['by'] ?? $ui('unknown_author')]) : $b('never_saved') }}</span>
                    <button type="submit" class="sf-btn sf-btn-secondary" @disabled(! $canWrite) @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif>{{ __('m06.header.save_draft') }}</button>
                    <a href="{{ $tabUrl('publish') }}" class="sf-btn sf-btn-primary">{{ __('m06.header.review_publish') }}</a>
                </div>
            </form>
        </div>

        <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
            {{-- الشعار والعلامة --}}
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-logo">
                <h2 id="m06-logo" class="m06-title">{{ $b('logo_title') }}</h2>
                <div class="mt-3 flex items-center gap-3">
                    <div class="m06-ph w-[72px] h-[72px] shrink-0" x-data="{ broken: false }">
                        @if ($logo)
                            <img x-show="!broken" src="{{ $logo->url }}" alt="{{ $logo->alt_text ?: $b('logo') }}" class="h-full w-full object-contain" x-on:error="broken = true">
                            <span x-cloak x-show="broken">{{ $b('logo') }}</span>
                        @else
                            {{ $b('logo') }}
                        @endif
                    </div>
                    <form method="POST" action="{{ route('organization.logo') }}" enctype="multipart/form-data" class="grow" x-data>
                        @csrf
                        <label class="sf-btn sf-btn-secondary w-full {{ $canWrite ? 'cursor-pointer' : 'opacity-60 cursor-not-allowed' }}" @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif>
                            {{ $b('replace') }}
                            <input type="file" name="logo" accept=".png,.svg" class="sr-only" @disabled(! $canWrite) @change="$el.form.submit()">
                        </label>
                        <p class="mt-2 text-xs text-muted">{{ $b('logo_hint') }}</p>
                        @if ($err->has('logo'))<p class="mt-1 text-xs text-red-700">{{ $err->first('logo') }}</p>@endif
                    </form>
                </div>
            </section>

            {{-- العنوان الرئيسي --}}
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-addr">
                <h2 id="m06-addr" class="m06-title">{{ $b('address_title') }}</h2>
                <div class="m06-row m06-fld !block">
                    <label for="o-city" class="!text-xs !text-muted !font-normal">{{ __('m06.fields.city') }}</label>
                    <input id="o-city" form="m06-basics" name="city" value="{{ $v('city') }}" @disabled(! $canWrite) @input="dirty = true" class="!h-9">
                </div>
                <div class="m06-row m06-fld !block">
                    <label for="o-address" class="!text-xs !text-muted !font-normal">{{ __('m06.fields.address') }}</label>
                    <input id="o-address" form="m06-basics" name="address" value="{{ $v('address') }}" @disabled(! $canWrite) @input="dirty = true" class="!h-9">
                </div>
                <div class="m06-ph h-[120px] mt-3 flex-col gap-1" title="{{ __('m06.not_connected_maps') }}">
                    <span>{{ $b('map') }}</span>
                    <span class="text-[11px]">{{ __('m06.not_connected_maps') }}</span>
                </div>
                <p class="m06-note">{{ $b('address_note') }}</p>
            </section>

            {{-- الشهادات والاعتمادات (تُعرض ببياناتها وإثباتاتها) --}}
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-creds" x-data="{ adding: @js($errors->getBag('m06_credential')->any()) }">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="m06-creds" class="m06-title">{{ $b('credentials_title') }}</h2>
                    @if ($canWrite)
                        <button type="button" class="text-xs font-medium text-primary-700 hover:underline" @click="adding = !adding">+ {{ __('m06.credentials.add') }}</button>
                    @endif
                </div>
                @forelse ($credentials as $c)
                    <div class="m06-row" x-data="{ confirming: false }">
                        <span class="min-w-0">
                            <span class="block font-medium text-ink truncate">{{ $c->title }}</span>
                            <span class="text-xs text-muted">{{ $c->issuer ? $c->issuer . ' · ' : '' }}{{ $c->expires_at ? __('m06.credentials.expires', ['date' => $c->expires_at->translatedFormat('j F Y')]) : __('m06.credentials.no_expiry') }}</span>
                        </span>
                        <span class="flex items-center gap-1.5 shrink-0">
                            <span class="m06-bd {{ $c->verified_at ? 'b-green' : 'b-gray' }}">{{ $c->verified_at ? __('m06.credentials.verified') : __('m06.credentials.not_verified') }}</span>
                            @if ($canWrite)
                                <form method="POST" action="{{ route('organization.credentials.destroy', $c) }}">
                                    @csrf @method('DELETE')
                                    <button type="button" x-show="!confirming" class="sf-btn sf-btn-ghost m06-btn-xs" @click="confirming = true" aria-label="{{ __('m06.credentials.remove') }}: {{ $c->title }}">{{ __('m06.credentials.remove') }}</button>
                                    <button type="submit" x-cloak x-show="confirming" class="sf-btn sf-btn-danger m06-btn-xs">{{ __('m06.media.confirm_remove') }}</button>
                                </form>
                            @endif
                        </span>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-muted">{{ $b('credentials_empty') }}</p>
                @endforelse
                @if ($canWrite)
                    <form x-cloak x-show="adding" method="POST" action="{{ route('organization.credentials.store') }}" class="mt-3 space-y-2.5 m06-fld">
                        @csrf
                        @php $ce = $errors->getBag('m06_credential'); @endphp
                        @if ($ce->any())<p class="text-xs text-red-700" role="alert">{{ collect($ce->all())->implode(' • ') }}</p>@endif
                        <div><label for="c-title">{{ __('m06.credentials.title') }}</label><input id="c-title" name="title" value="{{ old('title') }}" required></div>
                        <div><label for="c-issuer">{{ __('m06.credentials.issuer') }}</label><input id="c-issuer" name="issuer" value="{{ old('issuer') }}"></div>
                        <div><label for="c-exp">{{ __('m06.credentials.expires_at') }}</label><input id="c-exp" type="date" name="expires_at" value="{{ old('expires_at') }}"></div>
                        <div><label for="c-proof">{{ __('m06.credentials.proof_url') }}</label><input id="c-proof" name="proof_url" dir="ltr" value="{{ old('proof_url') }}" placeholder="https://…"></div>
                        <button type="submit" class="sf-btn sf-btn-primary w-full">{{ __('m06.credentials.add') }}</button>
                    </form>
                @endif
                <p class="m06-note">{{ __('m06.overview.credentials_note') }}</p>
            </section>
        </aside>
    </div>
</div>
