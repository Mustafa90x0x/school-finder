{{-- الخطوة 1 — الاستهداف والنتيجة (M07 S02) --}}
<section class="sf-card p-5 lg:px-6" aria-labelledby="sf-targeting-title">
    <h2 id="sf-targeting-title" class="text-base font-semibold font-display">{{ __('messages.campaigns.targeting.title') }}</h2>
    <p class="mt-1 text-xs text-muted">{{ __('messages.campaigns.targeting.subtitle') }}</p>

    {{-- اسم الحملة — داخلي --}}
    <div class="mt-5">
        <div class="flex items-center gap-2 mb-2">
            <label for="cw-name" class="text-sm font-semibold">{{ __('messages.campaigns.targeting.name') }}</label>
            <span class="sf-pill">{{ __('messages.campaigns.targeting.internal') }}</span>
        </div>
        <input id="cw-name" name="name" type="text" maxlength="160" x-model="name" value="{{ $wizardState['name'] }}"
               class="sf-input sf-input-lg" aria-describedby="cw-name-hint"
               @error('name') aria-invalid="true" @enderror>
        <p id="cw-name-hint" class="sf-field-hint flex items-center gap-1.5">
            <x-icon name="eye" class="w-3.5 h-3.5" />
            {{ __('messages.campaigns.targeting.name_hint') }}
        </p>
        <x-input-error :messages="$errors->get('name')" class="mt-1" />
    </div>

    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-x-5 gap-y-5">
        {{-- النتيجة المطلوبة --}}
        <div>
            <label for="cw-outcome" class="sf-field-label">{{ __('messages.campaigns.targeting.outcome') }}</label>
            <select id="cw-outcome" name="outcome" x-model="outcome" @change="onOutcome()" class="sf-input sf-input-lg" aria-describedby="cw-outcome-hint">
                <option value="">{{ __('messages.campaigns.targeting.choose') }}</option>
                @foreach ($outcomes as $key => $_)
                    <option value="{{ $key }}" @selected($wizardState['outcome'] === $key)>{{ __('messages.campaigns.outcomes.' . $key) }}</option>
                @endforeach
            </select>
            <p id="cw-outcome-hint" class="sf-field-hint">{{ __('messages.campaigns.targeting.outcome_hint') }}</p>
            <x-input-error :messages="$errors->get('outcome')" class="mt-1" />
        </div>

        {{-- الفرع --}}
        <div>
            <label for="cw-branch" class="sf-field-label">{{ __('messages.campaigns.targeting.branch') }}</label>
            <select id="cw-branch" name="branch_id" x-model="branch" class="sf-input sf-input-lg" aria-describedby="cw-branch-hint">
                <option value="">{{ __('messages.campaigns.targeting.choose') }}</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($wizardState['branch'] === (string) $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
            <p id="cw-branch-hint" class="sf-field-hint">{{ __('messages.campaigns.targeting.branch_hint') }}</p>
            <x-input-error :messages="$errors->get('branch_id')" class="mt-1" />
        </div>

        {{-- العام الدراسي --}}
        <div>
            <label for="cw-year" class="sf-field-label">{{ __('messages.campaigns.targeting.year') }}</label>
            <select id="cw-year" name="academic_year_id" x-model="year" class="sf-input sf-input-lg bidi-ltr">
                <option value="">{{ __('messages.campaigns.targeting.choose') }}</option>
                @foreach ($years as $year)
                    <option value="{{ $year->id }}" @selected($wizardState['year'] === (string) $year->id)>{{ $year->name }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('academic_year_id')" class="mt-1" />
        </div>

        {{-- المحافظة --}}
        <div>
            <label for="cw-governorate" class="sf-field-label">{{ __('messages.campaigns.targeting.governorate') }}</label>
            <select id="cw-governorate" name="governorate" x-model="governorate" @change="onGovernorate()" class="sf-input sf-input-lg" aria-describedby="cw-governorate-hint">
                <option value="">{{ __('messages.campaigns.targeting.choose') }}</option>
                @foreach (array_keys($geo) as $governorate)
                    <option value="{{ $governorate }}" @selected($wizardState['governorate'] === $governorate)>{{ $governorate }}</option>
                @endforeach
            </select>
            <p id="cw-governorate-hint" class="sf-field-hint">{{ __('messages.campaigns.targeting.governorate_hint') }}</p>
            <x-input-error :messages="$errors->get('governorate')" class="mt-1" />
        </div>

        {{-- المنطقة (تتبع المحافظة) --}}
        <div>
            <label for="cw-area" class="sf-field-label">{{ __('messages.campaigns.targeting.area') }}</label>
            <select id="cw-area" name="area" x-model="area" @change="onArea()" class="sf-input sf-input-lg" :disabled="areas.length === 0">
                <option value="" x-text="governorate ? (areas.length ? @js(__('messages.campaigns.targeting.choose')) : @js(__('messages.campaigns.targeting.whole_governorate'))) : @js(__('messages.campaigns.targeting.pick_governorate_first'))"></option>
                <template x-for="a in areas" :key="a">
                    <option :value="a" x-text="a" :selected="a === area"></option>
                </template>
            </select>
            <x-input-error :messages="$errors->get('area')" class="mt-1" />
        </div>

        {{-- الأحياء (اختيار متعدد) --}}
        <div class="relative" @keydown.escape="neighborhoodsOpen = false" @click.outside="neighborhoodsOpen = false">
            <span id="cw-neighborhoods-label" class="sf-field-label">{{ __('messages.campaigns.targeting.neighborhoods') }}</span>
            <button type="button" class="sf-input sf-input-lg flex items-center justify-between text-start"
                    aria-labelledby="cw-neighborhoods-label" aria-describedby="cw-neighborhoods-hint"
                    :aria-expanded="neighborhoodsOpen.toString()" aria-haspopup="listbox"
                    :disabled="neighborhoodOptions.length === 0"
                    @click="neighborhoodsOpen = !neighborhoodsOpen">
                <span x-text="neighborhoodsLabel"></span>
                <x-icon name="chevron-down" class="w-4 h-4 text-muted" />
            </button>
            <div x-cloak x-show="neighborhoodsOpen" x-transition.opacity
                 class="absolute z-20 mt-1 w-full sf-card shadow-pop p-2 max-h-64 overflow-y-auto" role="listbox" aria-multiselectable="true"
                 aria-labelledby="cw-neighborhoods-label">
                <template x-for="n in neighborhoodOptions" :key="n">
                    <label class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-primary-50 cursor-pointer">
                        <input type="checkbox" :value="n" :checked="has('neighborhoods', n)" @change="toggle('neighborhoods', n)" class="rounded border-line text-primary-600">
                        <span x-text="n"></span>
                    </label>
                </template>
            </div>
            <template x-for="n in neighborhoods" :key="'h' + n">
                <input type="hidden" name="neighborhoods[]" :value="n">
            </template>
            <p id="cw-neighborhoods-hint" class="sf-field-hint">{{ __('messages.campaigns.targeting.neighborhoods_hint') }}</p>
        </div>
    </div>

    {{-- المرحلة الدراسية — مطلوب --}}
    <fieldset class="mt-6">
        <legend class="flex items-center gap-2 mb-3">
            <span class="text-sm font-semibold">{{ __('messages.campaigns.targeting.stage') }}</span>
            <span class="sf-pill sf-pill-required">{{ __('messages.common.required') }}</span>
        </legend>
        <div class="flex flex-wrap gap-2">
            @foreach ($stages as $stage)
                <label class="sf-toggle-chip" :class="has('stages', @js($stage)) && 'is-on'">
                    <input type="checkbox" name="stages[]" value="{{ $stage }}" @checked(in_array($stage, $wizardState['stages'], true)) class="sr-only"
                           :checked="has('stages', @js($stage))" @change="toggle('stages', @js($stage))">
                    {{ __('messages.campaigns.stages.' . $stage) }}
                </label>
            @endforeach
        </div>
        <p class="sf-field-hint">{{ __('messages.campaigns.targeting.stage_hint') }}</p>
        <x-input-error :messages="$errors->get('stages')" class="mt-1" />
    </fieldset>

    {{-- نوع التعليم أو المنهج — اختياري --}}
    <fieldset class="mt-6">
        <legend class="text-sm font-semibold mb-3">{{ __('messages.campaigns.targeting.curriculum') }}</legend>
        <div class="flex flex-wrap gap-2">
            @foreach ($curricula as $curriculum)
                <label class="sf-toggle-chip" :class="has('curricula', @js($curriculum)) && 'is-on'">
                    <input type="checkbox" name="curricula[]" value="{{ $curriculum }}" @checked(in_array($curriculum, $wizardState['curricula'], true)) class="sr-only"
                           :checked="has('curricula', @js($curriculum))" @change="toggle('curricula', @js($curriculum))">
                    {{ __('messages.campaigns.curricula.' . $curriculum) }}
                </label>
            @endforeach
        </div>
        <p class="sf-field-hint">{{ __('messages.campaigns.targeting.curriculum_hint') }}</p>
    </fieldset>
</section>
