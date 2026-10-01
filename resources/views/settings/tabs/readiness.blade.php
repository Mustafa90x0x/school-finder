<x-card :title="__('messages.settings.readiness_title')">
    <div class="space-y-6">
        <p class="text-xs text-muted">{{ __('messages.settings.hints.readiness') }}</p>

        @if ($errors->has('readiness_form'))
            <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('readiness_form') }}</div>
        @endif

        {{-- مؤشر إجمالي --}}
        <div class="rounded-xl border border-[#E3DFD6] p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-sm font-semibold text-ink">{{ __('messages.settings.readiness_progress') }}</span>
                <span class="text-sm font-bold text-ink bidi-ltr tabular-nums">{{ $readiness['progress'] }}% · {{ $readiness['done'] }}/{{ $readiness['total'] }} {{ __('messages.settings.readiness_total') }}</span>
            </div>
            <div class="h-2.5 rounded-full bg-[#E3DFD6] overflow-hidden">
                <div class="h-full rounded-full bg-teal-500 transition-all" style="width: {{ $readiness['progress'] }}%"></div>
            </div>
        </div>

        {{-- بطاقات الفئات الثلاث (لا تُفرغ أبداً) --}}
        @foreach (['technical', 'accreditation', 'operations'] as $category)
            @php $cat = $readiness['categories'][$category]; @endphp
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <x-icon name="{{ $category === 'technical' ? 'grid' : ($category === 'accreditation' ? 'shield' : 'target') }}" class="w-4 h-4 text-teal-600" />
                        <h3 class="font-semibold font-display text-ink">{{ __('messages.settings.categories.' . $category) }}</h3>
                    </div>
                    <span class="sf-badge {{ $cat['progress'] === 100 ? 'badge-teal' : ($cat['progress'] >= 50 ? 'badge-amber' : 'badge-gray') }}">
                        {{ $cat['done'] }}/{{ $cat['total'] }} · {{ $cat['progress'] }}%
                    </span>
                </div>

                @if ($readiness['steps']->where('category', $category)->isEmpty())
                    <x-state-empty icon="grid" :hint="__('messages.settings.hints.readiness')" />
                @else
                    <div class="rounded-xl border border-[#E3DFD6] divide-y divide-[#E3DFD6]">
                        @foreach ($readiness['steps']->where('category', $category) as $step)
                            <div class="p-3 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-start gap-3">
                                    <span class="mt-0.5 sf-badge {{ $step->status === 'done' ? 'badge-teal' : ($step->status === 'in_progress' ? 'badge-amber' : ($step->status === 'na' ? 'badge-blue' : 'badge-gray')) }}">
                                        {{ __('messages.settings.statuses.' . $step->status) }}
                                    </span>
                                    <div>
                                        <div class="text-sm font-medium text-ink bidi-ltr">{{ $step->code }} · {{ $step->title }}</div>
                                        @if ($step->description)
                                            <div class="text-[11px] text-muted">{{ $step->description }}</div>
                                        @endif
                                        @if ($step->done_at && $step->status === 'done')
                                            <div class="text-[11px] text-muted bidi-ltr tabular-nums">{{ __('messages.settings.readiness_done') }}: {{ $step->done_at->format('Y-m-d H:i') }}</div>
                                        @endif
                                    </div>
                                </div>
                                @if ($canManage)
                                    <div class="flex items-center gap-2">
                                        @if ($step->status !== 'done')
                                            <form method="POST" action="{{ route('settings.readiness', $step) }}">
                                                @csrf
                                                <input type="hidden" name="action" value="start" />
                                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @unless ($step->status === 'pending') style="display:none" @endunless>
                                                    {{ __('messages.settings.step_start') }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('settings.readiness', $step) }}">
                                                @csrf
                                                <input type="hidden" name="action" value="done" />
                                                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                                                    <x-icon name="check" class="w-4 h-4" />
                                                    {{ __('messages.settings.step_done') }}
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('settings.readiness', $step) }}">
                                                @csrf
                                                <input type="hidden" name="action" value="reopen" />
                                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm">
                                                    {{ __('messages.settings.step_reopen') }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</x-card>