{{-- دعوة عضو: الدور والنطاق يُحددان مسبقًا، ولا صلاحية قبل القبول. --}}
<x-m09m10.dialog name="m09-invite" maxWidth="lg" :show="$errors->has('invite_form')">
    <form method="POST" action="{{ route('team.invitations.store') }}" class="p-6 space-y-4">
        @csrf
        <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.members.invite') }}</h2>
        <p class="text-xs text-muted">{{ __('m09m10.invitations.intro') }}</p>
        <x-form-field name="name" :label="__('messages.team.field_name')" required maxlength="120" autocomplete="off" />
        <x-form-field name="email" type="email" :label="__('messages.team.field_email')" required maxlength="120" autocomplete="off" class="bidi-ltr" />
        <x-form-field name="locale" type="select" :label="__('messages.team.field_locale')" value="ar" :options="['ar' => __('messages.common.ar'), 'en' => __('messages.common.en')]" />
        @include('team.tabs._role_scope_fields', ['prefix' => 'new', 'roleId' => null, 'scope' => []])
        <p class="rounded-lg bg-[#FAF8F4] px-3 py-2 text-xs text-muted">{{ __('m09m10.invitations.delivery_note') }}</p>
        <div class="flex justify-end gap-2">
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.invitations.send') }}</button>
        </div>
    </form>
</x-m09m10.dialog>
