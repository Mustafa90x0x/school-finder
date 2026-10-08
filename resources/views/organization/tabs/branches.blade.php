{{-- M06 S03 الفروع (لوحة التصميم ص 30): الصفحة العامة لكل فرع ضمن نطاق المستخدم؛ الفرع التشغيلي في سجل الإعدادات (M11) --}}
@php
    $t = fn (string $key, array $r = []) => __('m06.branches.' . $key, $r);
    $stateColor = ['published' => 'b-green', 'draft' => 'b-amber', 'missing_description' => 'b-amber', 'inactive' => 'b-gray'];
    $settingsUrl = route('settings.index', ['tab' => 'structure']);
    $noM11 = __('m06.no_module', ['module' => __('messages.module.M11')]);
    $showsEn = $publicProfile->showsEnglish();
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <div class="m06-info !border !border-[#EEEBE4] rounded-none">
            <x-icon name="info" class="w-4 h-4 shrink-0" />
            <span class="grow">{{ $t('notice') }}</span>
            @if ($scopeIds !== null)<span class="m06-bd b-gray">{{ $t('out_of_scope_note') }}</span>@endif
        </div>

        @forelse ($branchCards as $card)
            @php
                $branch = $card['branch'];
                $profile = $card['profile'];
                $bag = $errors->getBag('m06_branch_' . $branch->id);
            @endphp
            <section class="m06-card overflow-hidden" aria-labelledby="m06-br-{{ $branch->id }}" x-data="{ open: @js($bag->any()) }">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div class="flex items-center gap-2.5">
                        <h2 id="m06-br-{{ $branch->id }}" class="m06-title !text-base">{{ $branch->name }}</h2>
                        <span class="m06-bd {{ $stateColor[$card['state']] }}">{{ $t('states.' . $card['state']) }}</span>
                        @if ($card['description_missing'] && ! $card['description_required'])
                            <span class="m06-bd b-gray" title="{{ $t('no_description_hint') }}">{{ $t('no_description') }}</span>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" @click="open = true" @disabled(! $canWrite)
                                @if (! $canWrite) title="{{ __('m06.no_write') }}" @endif aria-label="{{ $t('edit_public') }}: {{ $branch->name }}"><x-icon name="edit" class="w-3.5 h-3.5" />{{ $t('edit_public') }}</button>
                        @if ($canModule['M11'])
                            <a href="{{ $settingsUrl }}" class="sf-btn sf-btn-secondary m06-btn-s">{{ $t('open_settings') }}</a>
                        @else
                            <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" disabled title="{{ $noM11 }}">{{ $t('open_settings') }}</button>
                        @endif
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row gap-4 px-5 pb-[18px]">
                    <div class="m06-ph w-full sm:w-[200px] h-[150px] shrink-0 relative" title="{{ __('m06.not_connected_maps') }}" x-data="{ broken: false }">
                        @if ($profile?->cover)
                            <img x-show="!broken" src="{{ $profile->cover->url }}" alt="{{ $profile->cover->alt_text ?: $t('cover') }}" class="absolute inset-0 h-full w-full object-cover" x-on:error="broken = true">
                        @endif
                        <span>{{ $t('map') }}</span>
                    </div>
                    <div class="grow min-w-0">
                        <div class="m06-row"><span class="k">{{ $t('address') }}</span><span class="v">{{ $branch->address ?: '—' }}</span></div>
                        <div class="m06-row"><span class="k">{{ $t('phone') }}</span><span class="v"><span dir="ltr">{{ $branch->phone ?: '—' }}</span></span></div>
                        <div class="m06-row"><span class="k">{{ $t('hours') }}</span><span class="v">{{ $profile?->reception_hours ?: '—' }}</span></div>
                        <div class="m06-row"><span class="k">{{ $t('facilities') }}</span><span class="v">{{ $card['facilities']->isNotEmpty() ? $card['facilities']->implode(' · ') : '—' }}</span></div>
                        <div class="m06-row"><span class="k">{{ $t('visits') }}</span><span class="v">
                            @if ($canModule['M03'])
                                <a href="{{ route('visits.index', ['tab' => 'availability']) }}" class="!text-primary-700 font-medium hover:underline">{{ $t('visits_value') }}</a>
                            @else
                                <span class="text-muted" title="{{ __('m06.no_module', ['module' => __('messages.module.M03')]) }}">{{ $t('visits_value') }}</span>
                            @endif
                        </span></div>
                    </div>
                </div>

                {{-- تحرير العرض العام --}}
                @if ($canWrite)
                    <div x-cloak x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m06-brd-{{ $branch->id }}">
                            <form method="POST" action="{{ route('organization.branches.public', $branch) }}" class="p-5 m06-fld space-y-3.5">
                                @csrf @method('PATCH')
                                <div class="flex items-center justify-between">
                                    <h2 id="m06-brd-{{ $branch->id }}" class="m06-title">{{ $t('edit_public') }}: {{ $branch->name }}</h2>
                                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('m06.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                                </div>
                                @if ($bag->any())<p class="rounded-lg bg-red-100 px-3 py-2 text-sm text-red-700" role="alert">{{ collect($bag->all())->implode(' • ') }}</p>@endif
                                <div>
                                    <label for="b-desc-{{ $branch->id }}">{{ $t('description') }}</label>
                                    <textarea id="b-desc-{{ $branch->id }}" name="public_description" rows="4">{{ old('public_description', $profile?->public_description) }}</textarea>
                                </div>
                                @if ($showsEn)
                                    <div>
                                        <label for="b-desc-en-{{ $branch->id }}">{{ $t('description_en') }}</label>
                                        <textarea id="b-desc-en-{{ $branch->id }}" name="public_description_en" rows="3" dir="ltr">{{ old('public_description_en', $profile?->public_description_en) }}</textarea>
                                    </div>
                                @endif
                                <div>
                                    <label for="b-hours-{{ $branch->id }}">{{ $t('hours') }}</label>
                                    <input id="b-hours-{{ $branch->id }}" name="reception_hours" value="{{ old('reception_hours', $profile?->reception_hours) }}" placeholder="{{ $t('hours_placeholder') }}">
                                </div>
                                <div>
                                    <label for="b-cover-{{ $branch->id }}">{{ $t('cover') }}</label>
                                    <select id="b-cover-{{ $branch->id }}" name="cover_media_id" aria-describedby="b-cover-h-{{ $branch->id }}">
                                        <option value="">{{ $t('no_cover') }}</option>
                                        @foreach ($photos as $photo)
                                            <option value="{{ $photo->id }}" @selected((int) old('cover_media_id', $profile?->cover_media_id) === $photo->id)>{{ $photo->title ?: ('#' . $photo->id) }}</option>
                                        @endforeach
                                    </select>
                                    <div class="hint" id="b-cover-h-{{ $branch->id }}">{{ $t('cover_hint') }}</div>
                                </div>
                                <div class="flex justify-end gap-2 pt-1">
                                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('m06.cancel') }}</button>
                                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m06.save') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            </section>
        @empty
            <section class="m06-card">
                <div class="m06-emp">
                    <x-icon name="building" class="w-6 h-6 text-muted" />
                    <h3>{{ $t('empty_title') }}</h3>
                    <p>{{ $t('empty_body') }}</p>
                </div>
            </section>
        @endforelse
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-addbr">
            <h2 id="m06-addbr" class="m06-title">{{ $t('add_title') }}</h2>
            <p class="m06-note">{{ $t('add_body') }}</p>
            @if ($canModule['M11'])
                <a href="{{ $settingsUrl }}" class="sf-btn sf-btn-secondary w-full mt-3">{{ $t('open_register') }}</a>
            @else
                <button type="button" class="sf-btn sf-btn-secondary w-full mt-3" disabled title="{{ $noM11 }}">{{ $t('open_register') }}</button>
            @endif
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-ro">
            <h2 id="m06-ro" class="m06-title">{{ $t('readonly_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $t('seats') }}</span><span class="v">{{ $t('from_m05') }}</span></div>
            <div class="m06-row"><span class="k">{{ $t('fees') }}</span><span class="v">{{ $t('from_m05_fees') }}</span></div>
            <div class="m06-row"><span class="k">{{ $t('visits_short') }}</span><span class="v">{{ $t('from_m03') }}</span></div>
            <p class="m06-note">{{ $t('readonly_note') }}</p>
        </section>
    </aside>
</div>
