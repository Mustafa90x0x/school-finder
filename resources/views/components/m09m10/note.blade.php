{{-- سطر توضيحي صغير أسفل البطاقة. --}}
<p {{ $attributes->merge(['class' => 'mt-2.5 text-xs leading-[1.8] text-muted']) }}>{{ $slot }}</p>
