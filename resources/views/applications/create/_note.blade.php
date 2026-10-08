{{-- ملاحظة تحت حقل النموذج الأساسي: المصدر (من ملف العميل) أو قاعدة الإلزام. --}}
<p class="sf-req-note !text-primary-700" x-show="isFromLead(@js($key))" x-cloak>{{ __('m04.create.from_lead') }}</p>
@if ($req === 'submit')
    <p class="sf-req-note na-warn" x-show="!isFromLead(@js($key)) && !filled({{ $key }})" x-cloak>{{ __('m04.create.before_submit') }}</p>
@else
    <p class="sf-req-note" x-show="!isFromLead(@js($key))">{{ __('m04.create.optional') }}</p>
@endif
