{{-- لوحة المراحل القديمة (status) — متاحة برابطها ?tab=stages وخارج شريط الموديول (Phase 2). --}}
            <div class="flex gap-4 overflow-x-auto pb-2" role="list" aria-label="{{ __('messages.leads.tabs.stages') }}">
                @foreach ($board as $column)
                    <div class="w-72 shrink-0 sf-card p-3">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <span class="sf-dot" style="background-color: var(--color-{{ $column['stage_color'] ?? 'gray' }}-500)"></span>
                                <span class="text-xs font-semibold">{{ $column['label'] }}</span>
                            </div>
                            <span class="text-[11px] font-semibold sf-badge badge-gray bidi-ltr">{{ $column['count'] }}</span>
                        </div>
                        <div class="space-y-2">
                            @if ($column['items']->isEmpty())
                                <div class="rounded-lg border border-dashed border-line py-4 text-center text-[11px] text-muted">
                                    {{ __('messages.leads.no_data_title') }}
                                </div>
                            @else
                                @foreach ($column['items'] as $item)
                                    <a href="{{ route('leads.show', $item) }}" class="block rounded-lg border border-line bg-background hover:border-primary-200 px-3 py-2.5">
                                        <div class="text-xs font-semibold text-ink">{{ $item->full_name }}</div>
                                        <div class="mt-0.5 flex justify-between text-[10px] text-muted">
                                            <span class="bidi-ltr">{{ $item->phone }}</span>
                                            <span>{{ $item->branch?->name }}</span>
                                        </div>
                                    </a>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
