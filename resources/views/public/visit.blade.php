@extends('public.layout')
@section('title', 'احجز زيارة — '.config('sfpublic.org.name_ar'))
@section('demo_note', 'واجهة ولي الأمر — ربط المرحلة الثانية. توافر المواعيد كله حيّ من الزيارات والمواعيد (M03): ساعات الأسبوع والفترات المستثناة والسعة المتزامنة وإيقاف الحجز تُقرأ لحظة العرض من تقويم الفرع المُنتقى، والفترات المعطَّلة تحمل سببها المعلن. إعدادات الموعد (الأنواع · المدة · أفق الحجز) معلنة من إعدادات الزيارة — لا يضيف السطح قاعدة ولا يخترع موعدًا. والحجز يُنشئ فرصة وموعدًا ولا يُنشئ طلب تقديم.')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 flex flex-col gap-5" x-data="{ slot: null }">
    <header>
        <h1 class="text-2xl font-bold">احجز زيارة — {{ config('sfpublic.org.name_ar') }}</h1>
        <p class="text-sm text-muted mt-1">زيارة المدرسة ليست شرطًا للتقديم، وهي ليست طلبًا: تُنشئ فرصة وموعدًا، ولا تُنشئ طلب تقديم.</p>
    </header>

    {{-- الخطوة 1: الفرع ونوع الموعد — نوعا الموعد معلنان في إعدادات الزيارة --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-1"><span class="schools-step-num me-1">1</span> الفرع ونوع الموعد</h2>
        <p class="sf-hint mb-3">أنواع الموعد المعلنة من إعدادات الزيارة (M03) — ولا نوع يُخترَع هنا.</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <span class="sf-label">الفرع</span>
                <div class="flex flex-wrap gap-2">
                    @foreach (config('sfpublic.branch_names') as $bName)
                        <button type="button" class="sf-chip {{ $loop->first ? 'is-active' : '' }}">{{ $bName }}</button>
                    @endforeach
                </div>
                <p class="sf-hint mt-1">التوافر المعروض للفرع المُنتقى: {{ config('sfpublic.default_branch.name') }} — ومقعده كله يعاد احتسابه من تقويمه.</p>
            </div>
            <div>
                <span class="sf-label">نوع الموعد</span>
                <div class="flex flex-wrap gap-2">
                    @foreach (config('sfpublic.visit.types') as $tName)
                        <button type="button" class="sf-chip {{ $loop->first ? 'is-active' : '' }}">{{ $tName }}</button>
                    @endforeach
                </div>
            </div>
        </div>
        @if (config('sfpublic.visit.paused'))
            <p class="mt-3"><span class="sf-badge badge-amber">الحجز موقوف مؤقتًا لهذا الفرع — إعلان من اللوحة (M03). المواعيد القائمة لا تتأثر.</span></p>
        @endif
    </section>

    {{-- الخطوة 2: اليوم والوقت — الفترات من تقويم الفرع لحظة العرض (ساعات الأسبوع · الاستثناءات · السعة) --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-1"><span class="schools-step-num me-1">2</span> اليوم والوقت</h2>
        <p class="sf-hint mb-3">سبعة أيام قادمة: كل يوم بعدد فتراته المتاحة الآن — واليوم المغلق أو المستثنى أو المكتمل يظهر بحاله، فلا يُقدَّم وقتَ شاغرًا يبدو خطأ ضبط.</p>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            @foreach (config('sfpublic.visit.days') as $d)
                @php($isSelected = $d['day'] === config('sfpublic.visit.selected_day'))
                <button type="button" class="sf-card p-3 text-start hover:border-primary-300 transition-colors {{ $isSelected ? 'border-2 border-ink' : '' }}">
                    <b class="block font-display">{{ $d['day'] }}</b>
                    @if ($d['open'] && $d['slots'] > 0)
                        <span class="text-xs text-success">{{ $d['slots'] }} متاح</span>
                    @elseif ($d['open'])
                        <span class="text-xs text-muted">مكتمل — لا فترات متاحة</span>
                    @else
                        <span class="text-xs text-muted">مغلق في التقويم</span>
                    @endif
                </button>
            @endforeach
        </div>

        <div class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-8 gap-2 mt-4">
            @foreach (config('sfpublic.visit.times') as $t)
                <button type="button" class="schools-slot {{ $t['available'] ? '' : 'opacity-50' }}" :class="slot === '{{ $t['time'] }}' && 'is-on'"
                        @if ($t['available']) @click="slot = '{{ $t['time'] }}'" @else disabled title="{{ $t['why'] }}" @endif>
                    {{ $t['time'] }}
                </button>
            @endforeach
        </div>

        @if (count(config('sfpublic.visit.times')) === 0)
            <span class="schools-blank mt-2">لا فترات متاحة في الأيام المعروضة اليوم — واليوم التالي يظهر حالة التقويم نفسها</span>
        @else
            <span class="schools-blank mt-2">الوقت المعطَّل يحمِل سببه (معلَّق فوقه): موعد قائم · فترة مستثناة · خارج الساعات</span>
        @endif
        <p class="sf-hint mt-1">{{ config('sfpublic.visit.grid_note') }} — {{ config('sfpublic.visit.buffer_note') }}.</p>
        <p class="sf-hint">مواعيد الاستقبال للفرع: {{ config('sfpublic.visit.reception') }}</p>
    </section>

    {{-- الخطوة 3: بيانات التواصل — أربعة حقول لا أكثر: ما يكفي لإنشاء فرصة وربط الموعد بها --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-1"><span class="schools-step-num me-1">3</span> بيانات التواصل</h2>
        <p class="sf-hint mb-3">لا نُنشئ سجلًّا مكررًا: يُبحث عن ولي أمر وطفل وفرصة بالسياق نفسه أولًا — وخلط التقاط التواصل مع ملف التقديم يجعل الحجز المفتوح بوابة كاملة بلا بيان، فما يُطلب هنا أربعة حقول لا أكثر: ما يكفي لإنشاء فرصة وربط الموعد بها. والتقديم نموذجه، فلا تُطلب هنا بيانات الطلب الأحد عشر.</p>
        <div class="sf-card p-3 mb-3 border-dashed" style="border-style: dashed;">
            <b class="text-sm">بيانات التواصل: <span class="schools-blank">ناقصة</span> — اضغط لتعبئة</b>
            <p class="text-xs text-muted mt-1">الاسم · الهاتف · اسم الطفل · الصف</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="sf-label" for="visit-name">الاسم</label><input id="visit-name" class="sf-input" type="text"></div>
            <div><label class="sf-label" for="visit-phone">الهاتف</label><input id="visit-phone" class="sf-input" type="tel" dir="ltr" placeholder="+966 …"></div>
            <div><label class="sf-label" for="visit-child">اسم الطفل</label><input id="visit-child" class="sf-input" type="text"></div>
            <div><label class="sf-label" for="visit-grade">الصف</label><select id="visit-grade" class="sf-input">
                <option>اختر</option>
                @foreach (config('sfpublic.grades') as $g)
                    <option>{{ $g }}</option>
                @endforeach
            </select></div>
        </div>
    </section>

    {{-- ملخص الحجز: التأكيد يحتاج حسابًا — والنقص يُعلن باسمه --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">ملخص الحجز</b>
        <dl class="grid gap-2 sm:grid-cols-2 mt-2 text-sm">
            <div class="schools-fact"><dt>الفرع</dt><dd>{{ config('sfpublic.default_branch.name') }}</dd></div>
            <div class="schools-fact"><dt>نوع الموعد</dt><dd>{{ config('sfpublic.visit.types')[0] ?? '[ نوع غير معلن ]' }}</dd></div>
            <div class="schools-fact"><dt>اليوم</dt><dd>@if (config('sfpublic.visit.selected_day')) {{ config('sfpublic.visit.selected_day') }} @else <span class="schools-blank">[ لم تُعتمد ]</span> @endif</dd></div>
            <div class="schools-fact"><dt>الوقت</dt><dd><span class="schools-blank" x-show="!slot">لم يُختر بعد</span><b x-show="slot" x-cloak x-text="slot"></b></dd></div>
            <div class="schools-fact" style="grid-column: span 2"><dt>المدة</dt><dd>{{ config('sfpublic.visit.duration') }} — {{ config('sfpublic.visit.buffer_note') }}</dd></div>
            <div class="schools-fact" style="grid-column: span 2"><dt>أقصى حجز مسبق</dt><dd>{{ config('sfpublic.visit.max_notice') }}</dd></div>
        </dl>
        <div class="flex items-center gap-2 mt-4 flex-wrap" x-cloak x-show="true">
            <button type="button" class="sf-btn sf-btn-primary" x-bind:disabled="slot === null" x-text="slot === null ? 'تأكيد معطَّل — اختر موعدًا متاحًا أولًا' : 'أكّد الحجز'"></button>
            <span class="sf-hint" x-show="slot === null">[ تأكيد معطَّل: اختر موعدًا متاحًا أولًا ]</span>
            <span class="sf-hint" x-show="slot !== null" x-cloak>الحجز يصل الفرع فورًا · [ التأكيد يحتاج حسابًا (§7) ]</span>
        </div>
        {{-- ملاحظة خاتمة: لا تُخمَّن معلومة ناقصة --}}
        <p class="sf-hint mt-4">مدخل الزيارة للفرع <span class="schools-blank">[ غير منشور — لا حقل له في اللوحة بعد ]</span>، فلا تُرى تعليمات وصول مُختلَقة، والمواعيد القائمة تعني ذلك بذاتها.</p>
    </section>

</div>
@endsection
