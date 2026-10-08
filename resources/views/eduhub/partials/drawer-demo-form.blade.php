{{-- Drawer demo-request embed — port of src/components/demo-request-form.tsx.
     Each drawer's «اطلب عرضًا» tab renders exactly one of these. Sends the
     same payload as the contact form (source_feature = the feature label), so
     an incoming demo request always lands as an M02 opportunity. --}}
@php
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
    $inputClass = 'mt-1 w-full rounded-xl border border-border bg-soft px-4 py-2 text-sm outline-none transition-colors focus:border-mint focus:bg-background';
@endphp
<div x-data="demoForm({ source: 'EduHub', sourceFeature: '{{ $feature }}', sourceCta: 'drawer_demo_tab' })">
    <div x-show="sent" x-cloak role="status" class="mt-6 rounded-2xl border border-success/30 bg-success/5 p-6 text-center">
        <span class="mx-auto grid size-14 place-items-center rounded-full bg-success/15 text-success"><i data-lucide="check-circle-2" class="size-7"></i></span>
        <h4 class="mt-4 font-heading text-xl font-extrabold text-navy">تم استلام طلبك بنجاح</h4>
        <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted-foreground">
            شكرًا <b class="font-semibold text-navy" x-text="values.name"></b>، سجّلنا طلب عرضك التجريبي لميزة {{ $feature }}. هنتواصل معاك على <b class="font-semibold text-navy" x-text="values.phone"></b> لتنسيق الموعد.
        </p>
        <button type="button" x-on:click="reset()" class="{{ $btnBase }} mt-5 h-11 border px-4 py-2 text-primary">إرسال طلب آخر</button>
    </div>

    <form x-show="!sent" x-on:submit.prevent="submit" method="POST" action="{{ route('demo-requests.store') }}" class="mt-6 space-y-4" novalidate>
        @csrf
        <p class="text-sm leading-relaxed text-muted-foreground">اسمك ورقمك يكفوا نبدأ، وفريقنا بيكمل معاك التفاصيل عن ميزة <b class="font-semibold text-navy">{{ $feature }}</b>.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm">
                <span class="text-xs font-medium text-navy">الاسم</span>
                <input type="text" name="name" maxlength="100" placeholder="مثال: أحمد سمير" class="{{ $inputClass }}" x-model="values.name" aria-invalid="errors.name ? 'true' : 'false'">
                <span x-show="errors.name" class="mt-1 block text-xs text-destructive" x-text="errors.name"></span>
            </label>
            <label class="block text-sm">
                <span class="text-xs font-medium text-navy">رقم الهاتف</span>
                <input type="tel" name="phone" dir="ltr" maxlength="20" placeholder="0100 000 0000" class="{{ $inputClass }} text-end" x-model="values.phone" aria-invalid="errors.phone ? 'true' : 'false'">
                <span x-show="errors.phone" class="mt-1 block text-xs text-destructive" x-text="errors.phone"></span>
            </label>
            <label class="block text-sm">
                <span class="text-xs font-medium text-navy">اسم المؤسسة <span class="font-normal text-muted-foreground">(اختياري)</span></span>
                <input type="text" name="institution" maxlength="100" placeholder="مثال: مدرسة النيل الدولية" class="{{ $inputClass }}" x-model="values.institution" aria-invalid="errors.institution ? 'true' : 'false'">
                <span x-show="errors.institution" class="mt-1 block text-xs text-destructive" x-text="errors.institution"></span>
            </label>
            <label class="block text-sm">
                <span class="text-xs font-medium text-navy">البريد الإلكتروني <span class="font-normal text-muted-foreground">(اختياري)</span></span>
                <input type="email" name="email" dir="ltr" maxlength="255" placeholder="name@school.com" class="{{ $inputClass }} text-end" x-model="values.email" aria-invalid="errors.email ? 'true' : 'false'">
                <span x-show="errors.email" class="mt-1 block text-xs text-destructive" x-text="errors.email"></span>
            </label>
        </div>
        <div class="space-y-1.5">
            <label for="demo-notes-{{ \Illuminate\Support\Str::slug($feature) }}" class="text-xs font-medium text-navy">ملاحظات إضافية <span class="font-normal text-muted-foreground">(اختياري)</span></label>
            <textarea id="demo-notes-{{ \Illuminate\Support\Str::slug($feature) }}" name="notes" rows="3" maxlength="1000" class="{{ $inputClass }} resize-none" placeholder="عدد الطلاب، المراحل الدراسية، أو أي تفاصيل تساعدنا نجهز العرض المناسب لك" x-model="values.notes"></textarea>
            <span x-show="errors.notes" class="block text-xs text-destructive" x-text="errors.notes"></span>
        </div>
        <div class="space-y-1.5">
            <p x-show="failed" x-cloak role="alert" class="text-sm text-destructive">تعذّر إرسال الطلب، حاول مرة أخرى.</p>
            <button type="submit" x-bind:disabled="sending" class="{{ $btnBase }} h-12 w-full rounded-xl bg-mint px-4 py-2 font-bold text-mint-foreground hover:bg-mint/90">
                <span x-show="!sending">إرسال طلب العرض التجريبي</span>
                <span x-show="sending">جارٍ الإرسال...</span>
                <i data-lucide="send"></i>
            </button>
        </div>
    </form>
</div>