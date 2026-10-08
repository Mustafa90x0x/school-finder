{{-- M06 S06 الوسائط (لوحة التصميم ص 33): رفع/ترتيب/غلاف + شبكة الوسائط بحالة النشر والوصف البديل | الجولة · الوصف البديل · حجم الملفات --}}
@php
    $m = fn (string $key, array $r = []) => __('m06.media.' . $key, $r);
    $uploadBag = $errors->getBag('m06_upload');
    $withAlt = $mediaRows->filter(fn ($i) => filled($i->alt_text))->count();
    $photos = $mediaRows->where('type', 'photo');
    $accept = collect([...config('m06.media.image_mimes'), ...config('m06.media.video_mimes')])->map(fn ($e) => '.' . $e)->implode(',');
    $noWrite = __('m06.no_write');
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full">
        <section class="m06-card overflow-hidden" x-data="{ reorder: false, upload: @js($uploadBag->any()), cover: false }">
            <div class="m06-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="grow">{{ $m('notice') }}</span></div>
            <div class="flex flex-wrap gap-2 px-5 pt-4">
                <button type="button" class="sf-btn sf-btn-primary" @click="upload = true" @disabled(! $canWrite) @if (! $canWrite) title="{{ $noWrite }}" @endif><x-icon name="plus" class="w-4 h-4" />{{ $m('upload') }}</button>
                <button type="button" class="sf-btn sf-btn-secondary" @click="reorder = !reorder" :aria-pressed="reorder" @disabled(! $canWrite || $mediaRows->count() < 2) @if (! $canWrite) title="{{ $noWrite }}" @endif>
                    <span x-text="reorder ? @js($m('reorder_done')) : @js($m('reorder'))">{{ $m('reorder') }}</span>
                </button>
                <button type="button" class="sf-btn sf-btn-secondary" @click="cover = true" @disabled(! $canWrite) @if (! $canWrite) title="{{ $noWrite }}" @endif>{{ $m('choose_cover') }}</button>
            </div>

            @if ($mediaRows->isEmpty())
                <div class="m06-emp">
                    <x-icon name="upload" class="w-6 h-6 text-muted" />
                    <h3>{{ $m('empty_title') }}</h3>
                    <p>{{ $m('empty_body') }}</p>
                </div>
            @else
                <ul class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 p-5">
                    @foreach ($mediaRows as $item)
                        @php
                            $bag = $errors->getBag('m06_media_' . $item->id);
                            $isPublished = in_array($item->id, $publishedMedia, true);
                            $name = $item->title ?: __('messages.org.untitled');
                        @endphp
                        <li class="rounded-xl border border-line bg-surface overflow-hidden" x-data="{ describe: @js($bag->any()), confirming: false, broken: false }">
                            <div class="m06-ph !rounded-none h-[120px] relative">
                                @if (in_array($item->type, ['photo', 'logo'], true))
                                    <img x-show="!broken" src="{{ $item->url }}" alt="{{ $item->alt_text ?: '' }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover" x-on:error="broken = true">
                                @endif
                                <span>{{ $item->type === 'video' ? $m('video') : ($item->type === 'photo' || $item->type === 'logo' ? $m('image') : $m('file')) }}</span>
                            </div>
                            <div class="p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-sm truncate">{{ $name }}</span>
                                    <span class="flex gap-1 shrink-0">
                                        @if ($item->is_featured && $item->type === 'photo')<span class="m06-bd b-blue">{{ $m('cover') }}</span>@endif
                                        <span class="m06-bd {{ $isPublished ? 'b-green' : 'b-amber' }}">{{ $isPublished ? $m('published') : $m('draft') }}</span>
                                    </span>
                                </div>
                                <div class="text-xs text-muted mt-1">{{ $m('alt', ['state' => filled($item->alt_text) ? $m('alt_written') : $m('alt_missing')]) }}</div>
                                @if ($bag->any())<p class="mt-1 text-xs text-red-700" role="alert">{{ collect($bag->all())->implode(' • ') }}</p>@endif
                                <div class="flex flex-wrap gap-1.5 mt-2.5" x-show="!reorder">
                                    <form method="POST" action="{{ route('organization.media.replace', $item) }}" enctype="multipart/form-data">
                                        @csrf
                                        <label class="sf-btn sf-btn-secondary m06-btn-s {{ $canWrite ? 'cursor-pointer' : 'opacity-60 cursor-not-allowed' }}" @if (! $canWrite) title="{{ $noWrite }}" @endif>
                                            {{ $m('replace') }}<span class="sr-only">: {{ $name }}</span>
                                            <input type="file" name="file" accept="{{ $accept }}" class="sr-only" @disabled(! $canWrite) @change="$el.form.submit()">
                                        </label>
                                    </form>
                                    <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" @click="describe = true" @disabled(! $canWrite) aria-label="{{ $m('describe') }}: {{ $name }}">{{ $m('describe') }}</button>
                                    <form method="POST" action="{{ route('organization.media.destroy', $item) }}" class="inline-flex gap-1">
                                        @csrf @method('DELETE')
                                        <button type="button" x-show="!confirming" class="sf-btn sf-btn-secondary m06-btn-s" @click="confirming = true" @disabled(! $canWrite) aria-label="{{ $m('remove') }}: {{ $name }}">{{ $m('remove') }}</button>
                                        <button type="submit" x-cloak x-show="confirming" class="sf-btn sf-btn-danger m06-btn-s">{{ $m('confirm_remove') }}</button>
                                    </form>
                                </div>
                                <div class="flex gap-1.5 mt-2.5" x-cloak x-show="reorder">
                                    @foreach (['up' => '↑', 'down' => '↓'] as $dir => $arrow)
                                        <form method="POST" action="{{ route('organization.media.move', $item) }}">
                                            @csrf <input type="hidden" name="direction" value="{{ $dir }}">
                                            <button type="submit" class="sf-btn sf-btn-secondary m06-btn-s" aria-label="{{ __('m06.' . $dir) }}: {{ $name }}" @disabled(($dir === 'up' && $loop->parent->first) || ($dir === 'down' && $loop->parent->last))>{{ $arrow }}</button>
                                        </form>
                                    @endforeach
                                </div>
                            </div>

                            @if ($canWrite)
                                <div x-cloak x-show="describe" class="sf-modal-backdrop" @keydown.escape.window="describe = false">
                                    <div class="sf-modal-panel" @click.outside="describe = false" role="dialog" aria-modal="true" aria-labelledby="m06-md-{{ $item->id }}">
                                        <form method="POST" action="{{ route('organization.media.update', $item) }}" class="p-5 m06-fld space-y-3.5">
                                            @csrf @method('PATCH')
                                            <h2 id="m06-md-{{ $item->id }}" class="m06-title">{{ $m('describe_title', ['name' => $name]) }}</h2>
                                            <div><label for="m-title-{{ $item->id }}">{{ $m('f_title') }}</label><input id="m-title-{{ $item->id }}" name="title" value="{{ $bag->any() ? old('title') : $item->title }}"></div>
                                            <div><label for="m-alt-{{ $item->id }}">{{ $m('f_alt') }}</label><input id="m-alt-{{ $item->id }}" name="alt_text" value="{{ $bag->any() ? old('alt_text') : $item->alt_text }}" aria-describedby="m-alt-h-{{ $item->id }}"><div class="hint" id="m-alt-h-{{ $item->id }}">{{ $m('f_alt_hint') }}</div></div>
                                            <div class="flex justify-end gap-2">
                                                <button type="button" class="sf-btn sf-btn-ghost" @click="describe = false">{{ __('m06.cancel') }}</button>
                                                <button type="submit" class="sf-btn sf-btn-primary">{{ __('m06.save') }}</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($canWrite)
                {{-- رفع وسائط --}}
                <div x-cloak x-show="upload" class="sf-modal-backdrop" @keydown.escape.window="upload = false">
                    <div class="sf-modal-panel" @click.outside="upload = false" role="dialog" aria-modal="true" aria-labelledby="m06-up">
                        <form method="POST" action="{{ route('organization.media.upload') }}" enctype="multipart/form-data" class="p-5 m06-fld space-y-3.5">
                            @csrf
                            <h2 id="m06-up" class="m06-title">{{ $m('upload_title') }}</h2>
                            @if ($uploadBag->any())<p class="rounded-lg bg-red-100 px-3 py-2 text-sm text-red-700" role="alert">{{ collect($uploadBag->all())->implode(' • ') }}</p>@endif
                            <div><label for="m-file">{{ $m('f_file') }}</label><input id="m-file" type="file" name="file" accept="{{ $accept }}" required class="text-sm" aria-describedby="m-file-h"><div class="hint" id="m-file-h">{{ $m('size_images_value') }} — {{ $m('size_video_value') }}</div></div>
                            <div><label for="m-title">{{ $m('f_title') }}</label><input id="m-title" name="title" value="{{ old('title') }}"></div>
                            <div><label for="m-alt">{{ $m('f_alt') }}</label><input id="m-alt" name="alt_text" value="{{ old('alt_text') }}"><div class="hint">{{ $m('f_alt_hint') }}</div></div>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="sf-btn sf-btn-ghost" @click="upload = false">{{ __('m06.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary">{{ $m('upload') }}</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- تحديد صورة الغلاف --}}
                <div x-cloak x-show="cover" class="sf-modal-backdrop" @keydown.escape.window="cover = false">
                    <div class="sf-modal-panel" @click.outside="cover = false" role="dialog" aria-modal="true" aria-labelledby="m06-cov">
                        <div class="p-5">
                            <div class="flex items-center justify-between mb-3">
                                <h2 id="m06-cov" class="m06-title">{{ $m('cover_title') }}</h2>
                                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="cover = false" aria-label="{{ __('m06.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                            </div>
                            @forelse ($photos as $photo)
                                <div class="m06-row">
                                    <span class="font-medium">{{ $photo->title ?: __('messages.org.untitled') }}</span>
                                    @if ($photo->is_featured)
                                        <span class="m06-bd b-blue">{{ $m('is_cover') }}</span>
                                    @else
                                        <form method="POST" action="{{ route('organization.media.cover', $photo) }}">
                                            @csrf
                                            <button type="submit" class="sf-btn sf-btn-secondary m06-btn-s">{{ $m('set_cover') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm text-muted">{{ $m('cover_none') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-mtour">
            <h2 id="m06-mtour" class="m06-title">{{ $m('tour_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $m('tour_status') }}</span><span class="v text-muted">{{ $m('tour_unavailable') }}</span></div>
            <p class="m06-note">{{ $m('tour_note') }}</p>
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-malt">
            <h2 id="m06-malt" class="m06-title">{{ $m('alt_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $m('alt_with') }}</span><span class="v">{{ $m('alt_with_value', ['with' => Number::format($withAlt), 'total' => Number::format($mediaRows->count())]) }}</span></div>
            <div class="m06-row"><span class="k">{{ $m('alt_missing_count') }}</span><span class="v">{{ Number::format($mediaRows->count() - $withAlt) }}</span></div>
            <p class="m06-note">{{ $m('alt_note') }}</p>
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-msize">
            <h2 id="m06-msize" class="m06-title">{{ $m('size_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $m('size_images') }}</span><span class="v">{{ $m('size_images_value') }}</span></div>
            <div class="m06-row"><span class="k">{{ $m('size_video') }}</span><span class="v">{{ $m('size_video_value') }}</span></div>
        </section>
    </aside>
</div>
