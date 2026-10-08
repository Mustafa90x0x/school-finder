{{-- العرض السريع (ص 3) — يبقى المستخدم في القائمة. --}}
                    @php
                        $pNext = \App\Services\OpportunityService::nextAction($preview);
                        $pOut = \App\Services\OpportunityService::outcome($preview);
                        $waNumber = preg_replace('/\D+/', '', (string) $preview->phone);
                    @endphp
                    <aside class="sf-card p-5 xl:sticky xl:top-4" aria-labelledby="sf-quick-title">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-muted">{{ __('messages.leads.list.quick_view') }}</span>
                            <a href="{{ $closePreviewUrl }}" class="sf-btn sf-btn-ghost sf-btn-sm !px-2" aria-label="{{ __('messages.leads.list.close_quick') }}">
                                <x-icon name="x" class="w-4 h-4" />
                            </a>
                        </div>

                        <h2 id="sf-quick-title" class="mt-2 text-lg font-bold font-display">{{ $preview->contact_name }}</h2>
                        <p class="text-xs text-muted">{{ $preview->guardian_role_label }} · <span class="bidi-ltr">{{ $preview->reference }}</span></p>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            <x-status-badge :label="$preview->crm_stage_label" :tone="$preview->crm_stage_color" dot />
                            <span class="sf-badge {{ $pOut['closed'] ? 'badge-red' : 'badge-gray' }}">{{ __('messages.leads.outcome.label', ['label' => $pOut['label']]) }}</span>
                        </div>

                        <div class="mt-4 rounded-xl border {{ $pNext['overdue'] ? 'border-red-500/30 bg-red-100/50' : 'border-line bg-background' }} px-3.5 py-3">
                            <div class="text-[11px] text-muted">{{ __('messages.leads.file.f_next') }}</div>
                            <div class="mt-0.5 text-sm font-semibold {{ $pNext['overdue'] ? 'text-red-700' : 'text-ink' }}">{{ $pNext['label'] }}</div>
                        </div>

                        <dl class="mt-4 divide-y divide-line text-sm">
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="text-muted text-xs">{{ __('messages.leads.list.q_branch_grade') }}</dt>
                                <dd class="text-end font-medium">{{ $preview->branch?->name ?? '—' }} · {{ $preview->grade ?? '—' }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="text-muted text-xs">{{ __('messages.leads.list.q_year') }}</dt>
                                <dd class="text-end font-medium bidi-ltr">{{ $preview->academicYear?->name ?? '—' }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="text-muted text-xs">{{ __('messages.leads.list.q_source') }}</dt>
                                <dd class="text-end font-medium">{{ __('messages.leads.channels.' . $preview->source) }} · {{ $preview->campaign?->name ?? __('messages.leads.list.no_campaign') }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="text-muted text-xs">{{ __('messages.leads.list.q_assignee') }}</dt>
                                <dd class="text-end font-medium">
                                    @if ($preview->assignee)
                                        {{ $preview->assignee->name }}
                                    @else
                                        <span class="sf-badge badge-amber">{{ __('messages.leads.list.unassigned') }}</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <h3 class="mt-4 text-xs font-semibold text-muted">{{ __('messages.leads.list.q_recent') }}</h3>
                        @if ($previewEvents)
                            <ol class="mt-2 space-y-2.5">
                                @foreach ($previewEvents as $event)
                                    <li class="flex gap-2.5">
                                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-primary-600" aria-hidden="true"></span>
                                        <div class="min-w-0">
                                            <div class="text-xs font-medium text-ink">{{ $event['title'] }}</div>
                                            <div class="text-[11px] text-muted">
                                                {{ $event['at']?->diffForHumans() }}@if (! empty($event['by'])) · {{ $event['by'] }}@endif
                                            </div>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <p class="mt-2 text-xs text-muted">{{ __('messages.leads.list.q_no_activity') }}</p>
                        @endif

                        <div class="mt-5 grid grid-cols-4 gap-2">
                            <a href="tel:{{ $preview->phone }}" class="sf-btn sf-btn-secondary sf-btn-sm !px-1 flex-col !gap-1 !h-auto py-2">
                                <x-icon name="phone" class="w-4 h-4" /><span class="text-[11px]">{{ __('messages.leads.list.call') }}</span>
                            </a>
                            <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="sf-btn sf-btn-secondary sf-btn-sm !px-1 flex-col !gap-1 !h-auto py-2">
                                <x-icon name="whatsapp" class="w-4 h-4" /><span class="text-[11px]">{{ __('messages.leads.list.whatsapp') }}</span>
                            </a>
                            <a href="{{ route('leads.show', ['opportunity' => $preview, 'tab' => 'tasks']) }}" class="sf-btn sf-btn-secondary sf-btn-sm !px-1 flex-col !gap-1 !h-auto py-2">
                                <x-icon name="list-check" class="w-4 h-4" /><span class="text-[11px]">{{ __('messages.leads.list.task') }}</span>
                            </a>
                            <a href="{{ route('leads.show', ['opportunity' => $preview, 'tab' => 'application']) }}" class="sf-btn sf-btn-secondary sf-btn-sm !px-1 flex-col !gap-1 !h-auto py-2">
                                <x-icon name="document" class="w-4 h-4" /><span class="text-[11px]">{{ __('messages.leads.list.apply_action') }}</span>
                            </a>
                        </div>
                        <a href="{{ route('leads.show', $preview) }}" class="sf-btn sf-btn-primary mt-3 w-full justify-center">
                            {{ __('messages.leads.list.open_full') }}
                        </a>
                    </aside>
