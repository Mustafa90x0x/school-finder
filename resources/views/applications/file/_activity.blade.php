            {{-- T5: النشاط — على نمط نشاط العميل (M02 S06 T2) لكن بأحداث الطلب لا أحداث الفرصة --}}
            <x-card :title="__('messages.applications.tabs_profile.activity')">
                @if ($events)
                    <ol class="relative border-s border-line ms-3 space-y-6">
                        @foreach ($events as $event)
                            <li class="ms-6">
                                <span class="absolute -start-[0.9rem] flex h-5 w-5 items-center justify-center rounded-full bg-primary-50 ring-4 ring-background">
                                    <x-icon :name="$event['icon']" class="w-3 h-3 text-primary-700" />
                                </span>
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-xs font-semibold text-ink">{{ $event['title'] }}</span>
                                    @if ($event['at'])
                                        <time class="text-[10px] text-muted bidi-ltr">{{ $event['at']->diffForHumans() }}</time>
                                    @endif
                                </div>
                                @if (! empty($event['by']))
                                    <div class="text-[11px] text-muted mt-0.5">— {{ $event['by'] }}</div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-state-empty icon="activity" :hint="__('messages.leads.activity_empty_hint')" />
                @endif
            </x-card>

