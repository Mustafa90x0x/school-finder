{{-- الخطوة 2 — المحتوى الإبداعي (تصميم M07 S03): قوالب جاهزة · العنوان · النص · زر الإجراء والوجهة · صورة الإعلان --}}
<section class="sf-card p-5 lg:px-6" aria-labelledby="sf-creative-title">
    <h2 id="sf-creative-title" class="text-base font-semibold font-display">{{ __('messages.campaigns.creative.title') }}</h2>
    <p class="mt-1 text-xs text-muted">{{ __('messages.campaigns.creative.subtitle') }}</p>

    <div class="mt-3.5 flex flex-wrap gap-2" role="group" aria-label="{{ __('messages.campaigns.creative.templates_label') }}">
        @foreach ($templates as $key => $template)
            <button type="button" class="sf-toggle-chip m07-chip-s" @click="useTemplate(@js($key))">{{ $template['label'] }}</button>
        @endforeach
    </div>

    <div class="mt-[18px]">
        <div class="flex items-center justify-between mb-1.5">
            <label for="cw-headline" class="text-[13px] font-medium">{{ __('messages.campaigns.creative.headline') }}</label>
            <span class="text-xs text-muted" dir="ltr" x-text="headline.length + ' / 60'">{{ mb_strlen($wizardState['headline']) }} / 60</span>
        </div>
        <input id="cw-headline" name="headline" type="text" maxlength="60" x-model="headline" value="{{ $wizardState['headline'] }}" class="sf-input sf-input-lg" aria-describedby="cw-headline-hint" @error('headline') aria-invalid="true" @enderror>
        <p id="cw-headline-hint" class="sf-field-hint">{{ __('messages.campaigns.creative.headline_hint') }}</p>
        <x-input-error :messages="$errors->get('headline')" class="mt-1" />
    </div>

    <div class="mt-4">
        <div class="flex items-center justify-between mb-1.5">
            <label for="cw-body" class="text-[13px] font-medium">{{ __('messages.campaigns.creative.body') }}</label>
            <span class="text-xs text-muted" dir="ltr" x-text="body.length + ' / 150'">{{ mb_strlen($wizardState['body']) }} / 150</span>
        </div>
        <textarea id="cw-body" name="body" rows="3" maxlength="150" x-model="body" class="sf-input sf-input-lg" aria-describedby="cw-body-hint" @error('body') aria-invalid="true" @enderror>{{ $wizardState['body'] }}</textarea>
        <p id="cw-body-hint" class="sf-field-hint">{{ __('messages.campaigns.creative.body_hint') }}</p>
        <x-input-error :messages="$errors->get('body')" class="mt-1" />
    </div>

    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-x-5 gap-y-4">
        <div>
            <label for="cw-cta" class="sf-field-label">{{ __('messages.campaigns.creative.cta') }}</label>
            <select id="cw-cta" name="cta" x-model="cta" class="sf-input sf-input-lg" aria-describedby="cw-cta-hint" @error('cta') aria-invalid="true" @enderror>
                @foreach ($allowedCtas as $key)
                    <option value="{{ $key }}" @selected($wizardState['cta'] === $key)>{{ __('messages.campaigns.ctas.' . $key) }}</option>
                @endforeach
            </select>
            <p id="cw-cta-hint" class="sf-field-hint">{{ __('messages.campaigns.creative.cta_hint') }}</p>
            <x-input-error :messages="$errors->get('cta')" class="mt-1" />
        </div>
        <div>
            <label for="cw-landing" class="sf-field-label">{{ __('messages.campaigns.creative.landing') }}</label>
            <input id="cw-landing" @unless (($mode ?? null) === 'edit') name="landing_url" @endunless @if (($mode ?? null) === 'edit') readonly @endif type="text" maxlength="255" dir="ltr" x-model="landing_url" value="{{ $wizardState['landing_url'] }}"
                   class="sf-input sf-input-lg text-start truncate" :title="landing_url" aria-describedby="cw-landing-hint">
            @php $pathName = __('messages.campaigns.creative.paths')[$campaign?->outcome] ?? ''; @endphp
            <p id="cw-landing-hint" class="sf-field-hint flex items-center gap-1.5 {{ $pathEnabled ? '' : 'text-amber-700' }}">
                @if ($pathEnabled)
                    <x-icon name="check" class="w-3.5 h-3.5" />{{ __('messages.campaigns.creative.path_ok', ['path' => $pathName]) }}
                @else
                    <x-icon name="alert" class="w-3.5 h-3.5" />{{ __('messages.campaigns.creative.path_off', ['path' => $pathName]) }}
                @endif
            </p>
        </div>
    </div>

    <div class="mt-4">
        <span id="cw-image-label" class="sf-field-label">{{ __('messages.campaigns.creative.image') }}</span>
        <div class="flex flex-wrap items-center gap-4">
            <div class="flex h-[90px] w-[140px] items-center justify-center overflow-hidden rounded-xl bg-gray-100 text-sm text-muted">
                <img x-show="imageUrl" :src="imageUrl" alt="" class="h-full w-full object-cover" x-cloak>
                <span x-show="!imageUrl">{{ __('messages.campaigns.creative.image_empty') }}</span>
            </div>
            <div>
                <label class="sf-btn sf-btn-secondary cursor-pointer" for="cw-image">
                    <span x-text="imageUrl ? @js(__('messages.campaigns.creative.image_replace')) : @js(__('messages.campaigns.creative.image_upload'))">{{ __('messages.campaigns.creative.image_upload') }}</span>
                </label>
                <input id="cw-image" name="image" type="file" accept="image/jpeg,image/png" class="sr-only" aria-labelledby="cw-image-label" @change="pickImage($event)">
                <p class="sf-field-hint">{{ __('messages.campaigns.creative.image_hint') }}</p>
                <p class="text-xs text-primary-700" x-show="imageName" x-cloak x-text="@js(__('messages.campaigns.creative.image_selected', ['name' => '__N__'])).replace('__N__', imageName)"></p>
                <x-input-error :messages="$errors->get('image')" class="mt-1" />
            </div>
        </div>
    </div>
</section>
