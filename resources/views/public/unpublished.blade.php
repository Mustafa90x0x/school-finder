@extends('public.layout')

@section('title', 'لا مؤسسة معلنة الآن')

@section('demo_note', 'الموقع العام يعرض نشر مؤسسة واحدة — والمُشار إليه بخطأ الإعداد غير منشورة.')

@section('content')
<div class="max-w-xl mx-auto px-4 py-16 text-center">
    <h1 class="text-2xl font-bold">لا مؤسسة معلنة الآن</h1>
    <p class="sf-hint mt-2">هذا الموقع يعرض نشر مؤسسة واحدة، والمؤسسة المُشار إليها غير منشورة أو نشرها مُنقص. الفِراغ هنا صدقٌ لا عُطل — ويُملأ حين تُنشر من اللوحة.</p>
    <p class="text-[0.688rem] text-muted mt-3">[ إعداد الموقع: نقطة <b class="bidi-ltr" dir="ltr">sfpublic.public_org_slug</b> لا تشير إلى مؤسسة منشورة ]</p>
    <div class="mt-5">
        <a href="{{ route('schools.home') }}" class="sf-btn sf-btn-secondary sf-btn-sm">أعد المحاولة</a>
    </div>
</div>
@endsection
