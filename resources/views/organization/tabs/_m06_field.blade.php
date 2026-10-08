{{-- حقل نموذج بلغة لوحة التصميم (.fld): تسمية، حقل، تلميح، خطأ — المعرّف o-{name} --}}
@php
    $id = 'o-' . $name;
    $hint = $opts['hint'] ?? null;
    $ltr = $opts['ltr'] ?? false;
    $error = $err->first($name);
@endphp
<div class="m06-fld {{ ! empty($opts['wide']) ? 'md:col-span-2' : '' }}">
    <label for="{{ $id }}">{!! ! empty($opts['raw']) ? $label : e($label) !!}</label>
    @if (! empty($opts['textarea']))
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $opts['textarea'] }}" @if ($ltr) dir="ltr" @endif
                  @if ($hint) aria-describedby="{{ $id }}-h" @endif @if ($error) aria-invalid="true" @endif>{{ $v($name) }}</textarea>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $opts['type'] ?? 'text' }}" value="{{ $v($name) }}"
               @if ($ltr) dir="ltr" style="text-align:right" @endif @if (! empty($opts['required'])) required @endif
               @if ($hint) aria-describedby="{{ $id }}-h" @endif @if ($error) aria-invalid="true" @endif>
    @endif
    @if ($hint)<div class="hint {{ str_contains($hint, '—') && str_contains($hint, 'غير مكتمل') ? 'need' : '' }}" id="{{ $id }}-h">{{ $hint }}</div>@endif
    @if ($error)<p class="mt-1 text-xs text-red-700">{{ $error }}</p>@endif
</div>
