    {{-- تعديل بيانات الطلب — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-edit.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.edit') }}">
                <form method="POST" action="{{ route('applications.update', $application) }}" class="p-5">
                    @csrf
                    @method('PATCH')

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.edit') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.applications.from_client_profile') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.applications.field_first_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="first_name" class="mt-1 w-full" value="{{ old('first_name', $application->first_name) }}" required />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_last_name') }}</x-input-label>
                            <x-text-input name="last_name" class="mt-1 w-full" value="{{ old('last_name', $application->last_name) }}" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_english_name') }}</x-input-label>
                            <x-text-input name="english_name" class="mt-1 w-full" value="{{ old('english_name', $application->english_name) }}" />
                            <x-input-error :messages="$errors->get('english_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_phone') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="phone" class="mt-1 w-full bidi-ltr text-right" value="{{ old('phone', $application->phone) }}" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_email') }}</x-input-label>
                            <x-text-input name="email" type="email" class="mt-1 w-full" value="{{ old('email', $application->email) }}" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_birth_date') }}</x-input-label>
                            <x-text-input name="birth_date" type="date" class="mt-1 w-full" value="{{ old('birth_date', $application->birth_date?->format('Y-m-d')) }}" />
                            <x-input-error :messages="$errors->get('birth_date')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_grade') }}</x-input-label>
                            <x-text-input name="grade" class="mt-1 w-full" value="{{ old('grade', $application->grade) }}" />
                            <x-input-error :messages="$errors->get('grade')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_guardian') }}</x-input-label>
                            <x-text-input name="guardian_name" class="mt-1 w-full" value="{{ old('guardian_name', $application->guardian_name) }}" />
                            <x-input-error :messages="$errors->get('guardian_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_guardian_relation') }}</x-input-label>
                            <x-text-input name="guardian_relation" class="mt-1 w-full" value="{{ old('guardian_relation', $application->guardian_relation) }}" />
                            <x-input-error :messages="$errors->get('guardian_relation')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_assigned') }}</x-input-label>
                            <select name="assigned_to" class="sf-input mt-1 w-full">
                                <option value="">{{ __('messages.leads.none') }}</option>
                                @foreach ($assignees as $assignee)
                                    <option value="{{ $assignee->id }}" @selected($application->assigned_to === $assignee->id)>{{ $assignee->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assigned_to')" class="mt-1" />
                        </div>
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label>{{ __('messages.applications.field_notes') }}</x-input-label>
                            <textarea name="notes" rows="3" class="sf-input mt-1 w-full">{{ old('notes', $application->notes) }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.leads.save_changes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

