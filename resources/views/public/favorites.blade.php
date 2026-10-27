@extends('public.layout')
@section('title', 'المفضلة')
@section('demo_note', 'بيئة نموذج — الحفظ تحتاج حسابًا. لوحة المفضلة فارغة في النموذج لأن الحفظ يحتاج حسابًا ولا حسابات وهمية تُنشأ لهذه الشاشة.')

@section('content')
<div class="max-w-3xl mx-auto px-4 py-14 text-center">
    <span class="schools-logo mx-auto text-2xl">SF</span>
    <h1 class="text-2xl font-bold mt-4">المفضلة</h1>
    <p class="text-muted mt-2 text-sm leading-relaxed">
        لا مفضلات بعد — حفظ مؤسسة يحتاج حسابًا (§7): البحث والفتح والمقارنة اللحظية والاستفسار متاحة للجميع،
        والمفضلة مكانٌ يعود إليه صاحبها فلا تُنشأ قوائم وهمية.
    </p>
    <div class="flex items-center justify-center gap-2 mt-5">
        <a href="{{ route('schools.search') }}" class="sf-btn sf-btn-primary">ابدأ من البحث</a>
        <span class="sf-btn sf-btn-secondary" title="قرار معلق: هوية ولي الأمر على المنصة">دخول ولي الأمر</span>
    </div>
</div>
@endsection
