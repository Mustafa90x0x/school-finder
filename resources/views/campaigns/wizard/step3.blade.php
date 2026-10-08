{{--
    الخطوة 3 — الباقة والجدولة والدفع (تصميم M07 S04):
    ثلاث بطاقات باقات (Pro · Growth · Starter) بمواضع الظهور وإدارة العملاء (متاح ✓ / مقفل 🔒)،
    ثم شريط تفسير الفروق، ثم تقويم الجدولة (حتى :maxDays أيام) وبطاقة الباقة والدفع.
    الباقة والفترة تُقفلان بعد الدفع (CampaignService::savePackage).
--}}
@php
    $features = config('schoolfinder.campaigns.management_features', []);
    $allPlacements = config('schoolfinder.campaigns.placements', []);
    $paid = $c?->paid_at !== null;
    $invoiceNumber = $c?->invoice_id ? \App\Models\Invoice::whereKey($c->invoice_id)->value('number') : null;
    $methodLabel = fn ($m) => trim(($m->label ?: __('messages.campaigns.package.method')) . ($m->masked ? ' · ' . $m->masked : ''));
    $selectedMethod = (string) old('payment_method_id', $c?->payment_method_id ?? $paymentMethods->first()?->id);
@endphp

<input type="hidden" name="package" :value="package" value="{{ $wizardState['package'] }}">
<x-input-error :messages="$errors->get('package')" />

{{-- الباقات (تصميم الصفحة 41): الاسم · السعر الأسبوعي (أو «[سعر الباقة]») · أماكن الظهور · ما تقرؤه الحملة من موديولات أخرى --}}
@php $reads = config('schoolfinder.campaigns.package_reads', []); @endphp
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5" role="radiogroup" aria-label="{{ __('messages.campaigns.package.title') }}">
    @foreach ($packages as $key => $p)
        <section class="sf-card px-6 py-5 flex flex-col border transition"
                 :class="package === @js($key) ? 'border-primary-600 bg-primary-50/30' : 'border-transparent'"
                 aria-labelledby="cw-pkg-{{ $key }}">
            <div class="flex items-center justify-between gap-3">
                <span class="sf-badge badge-gray" dir="ltr" id="cw-pkg-{{ $key }}">{{ __('messages.campaigns.packages.' . $key . '.name') }}</span>
                <span class="sf-badge badge-teal" x-show="package === @js($key)" x-cloak>{{ __('messages.campaigns.package.chosen') }}</span>
            </div>
            <p class="mt-3 text-2xl font-bold font-display">
                @if ($p['price'] === null)
                    {{ __('messages.campaigns.package.price_placeholder') }} / أسبوع
                @else
                    {{ __('messages.campaigns.package.per_week', ['price' => number_format($p['price'])]) }}
                @endif
            </p>
            <p class="mt-1 text-xs text-muted">{{ __('m07.packages.' . $key . '.tagline') }}</p>
            <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m07.packages.' . $key . '.desc') }}</p>

            <h4 class="mt-4 text-xs font-bold">{{ __('m07.wizard.placements_title') }}</h4>
            <ul class="mt-2 space-y-2 text-[13px]">
                @foreach ($allPlacements as $pl)
                    @php $on = in_array($pl, $p['placements'], true); @endphp
                    <li class="flex items-center gap-2 {{ $on ? 'text-ink' : 'text-muted' }}">
                        <x-icon :name="$on ? 'check' : 'lock'" class="w-4 h-4 shrink-0 {{ $on ? 'text-ink' : 'text-gray-400' }}" />
                        <span>{{ __('messages.campaigns.placements.' . $pl) }}</span>
                        @unless ($on)<span class="sr-only">— {{ __('messages.campaigns.package.locked') }}</span>@endunless
                    </li>
                @endforeach
            </ul>

            <h4 class="mt-4 text-xs font-bold">{{ __('m07.wizard.reads_title') }}</h4>
            <ul class="mt-2 space-y-2 text-[13px]">
                @foreach ($reads[$key] ?? [] as [$f, $on])
                    <li class="flex items-center gap-2 {{ $on ? 'text-ink' : 'text-muted' }}">
                        <x-icon :name="$on ? 'check' : 'lock'" class="w-4 h-4 shrink-0 {{ $on ? 'text-ink' : 'text-gray-400' }}" />
                        <span>{{ __('m07.reads.' . $f) }}</span>
                        @unless ($on)<span class="sr-only">— {{ __('messages.campaigns.package.locked') }}</span>@endunless
                    </li>
                @endforeach
            </ul>

            <div class="mt-auto pt-5">
                <button type="button" role="radio" :aria-checked="(package === @js($key)).toString()"
                        class="sf-btn w-full justify-center"
                        :class="package === @js($key) ? 'sf-btn-primary' : 'sf-btn-secondary'"
                        @click="choosePackage(@js($key))" @disabled($paid)>
                    <span x-text="package === @js($key) ? @js(__('messages.campaigns.package.selected_btn')) : @js(__('messages.campaigns.package.choose'))">{{ $wizardState['package'] === $key ? __('messages.campaigns.package.selected_btn') : __('messages.campaigns.package.choose') }}</span>
                </button>
            </div>
        </section>
    @endforeach
</div>

<p class="flex items-center gap-2 rounded-[10px] border border-line bg-surface px-5 py-3 text-[13px]"><x-icon name="info" class="w-4 h-4 shrink-0" />{{ __('m07.wizard.legend') }}</p>

<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_27.5rem] gap-5 items-start">
    {{-- الجدولة --}}
    <section class="sf-card px-6 py-5" aria-labelledby="cw-schedule-title" x-init="initCal()">
        <h2 id="cw-schedule-title" class="text-base font-semibold font-display">{{ __('messages.campaigns.package.schedule_title') }}</h2>
        <p class="mt-1 text-xs text-muted">{{ __('m07.wizard.max_days_hint') }}</p>
        <input type="hidden" name="start_at" :value="start" value="{{ $wizardState['start'] }}">
        <input type="hidden" name="end_at" :value="end" value="{{ $wizardState['end'] }}">

        <div class="mt-5 rounded-xl border border-line p-4">
            <div class="flex items-center justify-between">
                <button type="button" class="sf-icon-btn" @click="shiftMonth(-1)" aria-label="{{ __('messages.campaigns.package.prev_month') }}"><x-icon name="chevron-right" class="w-4 h-4" /></button>
                <span class="font-bold" aria-live="polite" x-text="calTitle"></span>
                <button type="button" class="sf-icon-btn" @click="shiftMonth(1)" aria-label="{{ __('messages.campaigns.package.next_month') }}"><x-icon name="chevron-left" class="w-4 h-4" /></button>
            </div>
            <div class="mt-3 grid grid-cols-7 gap-1 text-center text-xs text-muted" aria-hidden="true">
                @foreach (['السبت', 'الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة'] as $wd)
                    <span class="py-1">{{ $wd }}</span>
                @endforeach
            </div>
            <div class="mt-1 grid grid-cols-7 gap-1" role="grid" aria-labelledby="cw-schedule-title">
                <template x-for="cell in calDays" :key="cell.iso">
                    <button type="button"
                            class="h-9 rounded-lg text-[13px] tabular-nums transition"
                            :class="{
                                'invisible': !cell.inMonth,
                                'bg-primary-600 text-white font-bold': dayState(cell) === 'edge',
                                'bg-primary-100 text-primary-800': dayState(cell) === 'in',
                                'line-through text-gray-400 bg-gray-100 cursor-not-allowed': isBooked(cell.iso) && !dayState(cell),
                                'text-gray-300 cursor-not-allowed': isPast(cell.iso) && !isBooked(cell.iso),
                                'hover:bg-primary-50': !dayState(cell) && !isPast(cell.iso) && !isBooked(cell.iso),
                            }"
                            :disabled="!cell.inMonth || isPast(cell.iso) || isBooked(cell.iso) || paid"
                            :aria-pressed="(dayState(cell) !== '').toString()"
                            :aria-label="fmt(cell.iso) + (isBooked(cell.iso) ? ' — ' + @js(__('messages.campaigns.package.legend_booked')) : '')"
                            @click="pickDay(cell)" x-text="cell.day"></button>
                </template>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted">
                <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-primary-600"></span>{{ __('messages.campaigns.package.legend_edges') }}</span>
                <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-primary-100"></span>{{ __('messages.campaigns.package.legend_days') }}</span>
                <span class="flex items-center gap-1.5"><span class="line-through">17</span>{{ __('messages.campaigns.package.legend_booked') }}</span>
            </div>
        </div>
        <p class="mt-2 text-xs text-primary-700" aria-live="polite" x-show="!paid"
           x-text="!start || end ? @js(__('messages.campaigns.package.pick_start')) : @js(__('messages.campaigns.package.pick_end', ['days' => $maxDays]))"></p>
        <x-input-error :messages="array_merge($errors->get('start_at'), $errors->get('end_at'))" class="mt-1" />

        <dl class="mt-4 grid grid-cols-3 gap-3">
            @foreach (['from' => 'fmt(start)', 'to' => 'fmt(end)', 'duration' => 'daysText'] as $k => $expr)
                <div class="rounded-xl border border-line px-4 py-3">
                    <dt class="text-xs text-muted">{{ __('messages.campaigns.package.' . $k) }}</dt>
                    <dd class="mt-1 font-bold" x-text="{{ $expr }}">—</dd>
                </div>
            @endforeach
        </dl>
        <p class="mt-3 text-xs text-muted">{{ __('messages.campaigns.package.schedule_note') }}</p>
    </section>

    {{-- الباقة والدفع --}}
    <section class="sf-card px-6 py-5" aria-labelledby="cw-pay-title">
        <div class="flex items-center justify-between gap-3">
            <h2 id="cw-pay-title" class="text-base font-semibold font-display">{{ __('messages.campaigns.package.payment_title') }}</h2>
            <span class="sf-badge badge-teal">{{ __('messages.campaigns.package.step_badge') }}</span>
        </div>
        <dl class="mt-1.5 divide-y divide-line text-[13px]">
            @foreach ([
                's_package' => "pkg ? pkg.name : labels.notChosen",
                's_placements' => "pkg ? pkg.placementsLabel : '—'",
                's_inquiries' => "pkg ? pkg.inquiries : '—'",
                's_leads' => "pkg ? pkg.leads : '—'",
                's_duration' => 'daysText',
            ] as $k => $expr)
                <div class="flex items-start justify-between gap-4 py-2.5">
                    <dt class="text-muted">{{ __('messages.campaigns.package.' . $k) }}</dt>
                    <dd class="font-semibold text-end" x-text="{{ $expr }}">—</dd>
                </div>
            @endforeach
            <div class="flex items-center justify-between gap-4 py-2.5">
                <dt class="font-bold">{{ __('messages.campaigns.package.s_amount') }}</dt>
                <dd class="text-lg font-bold font-display text-end" aria-live="polite" x-text="amountText">—</dd>
            </div>
        </dl>

        @if ($paid)
            <p class="mt-3 flex items-start gap-2 rounded-xl bg-green-100 px-4 py-3 text-sm text-green-800" role="status">
                <x-icon name="check" class="w-4 h-4 shrink-0 mt-0.5" />
                {{ __('messages.campaigns.package.paid_lock', ['amount' => number_format((float) $c->paid_amount), 'invoice' => $invoiceNumber ?? '—']) }}
            </p>
        @else
            @if ($invoice && $invoice->status === 'pending')
                <p class="mt-3 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-800" role="status">
                    {{ __('m07.payment.invoice_pending', ['invoice' => $invoice->number]) }}
                    <a class="font-semibold underline" href="{{ route('subscription.index', ['tab' => 'invoices']) }}">{{ __('messages.campaigns.review.a_invoices_value') }}</a>
                </p>
            @elseif ($c?->payment_requested_at)
                <p class="mt-3 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-800" role="status">
                    {{ __('messages.campaigns.package.requested_note', ['when' => $c->payment_requested_at->translatedFormat('j F')]) }}
                </p>
            @endif
            @if ($canPay && ! $gatewayConnected)
                <p class="mt-3 rounded-xl border border-line bg-[#FAF8F4] px-4 py-3 text-xs text-muted">{{ __('m07.payment.gateway_off_note') }}</p>
            @endif
            @if ($canPay)
                <div class="mt-4">
                    <label for="cw-method" class="sf-field-label">{{ __('messages.campaigns.package.method') }}</label>
                    @if ($paymentMethods->isEmpty())
                        <p class="text-sm text-amber-700">{{ __('messages.campaigns.package.no_methods') }}</p>
                    @else
                        <select id="cw-method" name="payment_method_id" class="sf-input sf-input-lg" aria-describedby="cw-method-hint">
                            @foreach ($paymentMethods as $m)
                                <option value="{{ $m->id }}" @selected($selectedMethod === (string) $m->id)>{{ $methodLabel($m) }}</option>
                            @endforeach
                        </select>
                    @endif
                    <p id="cw-method-hint" class="sf-field-hint">{{ __('messages.campaigns.package.method_hint') }}</p>
                    <x-input-error :messages="$errors->get('payment_method_id')" class="mt-1" />
                </div>
            @endif
            <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.package.once_note') }}</p>
        @endif
        <p class="mt-2 border-t border-line pt-3 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.package.permission_note') }}</p>
    </section>
</div>
