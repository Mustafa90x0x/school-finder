{{--
    شريط الخطوات الأربع (تصميم M07 S02): الخطوة الحالية بطاقة ممتلئة بلون المؤسسة،
    والبقية بطاقات فاتحة. كل خطوة رابط إذا اكتملت الخطوات قبلها؛ والحالة مكتوبة نصاً.
    الخادم يفرض قاعدة الإتاحة نفسها (CampaignController::create).
--}}
<nav class="mt-2" aria-label="{{ __('messages.campaigns.wizard.label') }}">
    <ol class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach ($steps as $n => $state)
            @php
                $isCurrent = $n === $step;
                $status = match (true) {
                    $isCurrent => 'current',
                    $state['done'] => 'done',
                    $state['reachable'] && $n < $step => 'todo',
                    default => 'not_started',
                };
                $link = $state['reachable'] && ! $isCurrent;
                $box = match (true) {
                    $isCurrent => 'bg-primary-600 border-primary-600 text-white',
                    $status === 'done' => 'bg-primary-50 border-primary-200 text-ink ' . ($link ? 'hover:border-primary-400' : ''),
                    default => 'bg-surface/70 border-line text-ink ' . ($link ? 'hover:border-primary-300 hover:bg-surface' : ''),
                };
            @endphp
            <li>
                @if ($link)
                    <a href="{{ route('campaigns.create', array_filter(['step' => $n, 'campaign' => $campaign?->id])) }}" class="sf-wizard-step {{ $box }}">
                @else
                    <div class="sf-wizard-step {{ $box }}" @if ($isCurrent) aria-current="step" @endif>
                @endif
                    <span class="block text-[11px] {{ $isCurrent ? 'text-white/85' : 'text-muted' }}">{{ __('messages.campaigns.wizard.step_n', ['n' => $n]) }}</span>
                    <span class="block mt-1 text-sm font-bold {{ $isCurrent ? 'text-white' : 'text-ink' }}">{{ __('messages.campaigns.steps.' . $n) }}</span>
                    <span class="mt-1 flex items-center gap-1 text-[11px] {{ $isCurrent ? 'text-white/85' : ($status === 'done' ? 'text-primary-700 font-semibold' : 'text-muted') }}">
                        @if ($status === 'done')
                            <x-icon name="check" class="w-3.5 h-3.5" />
                        @endif
                        {{ __('messages.campaigns.wizard.state_' . $status) }}
                    </span>
                @if ($link)
                    </a>
                @else
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
