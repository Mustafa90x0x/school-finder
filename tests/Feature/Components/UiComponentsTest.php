<?php

namespace Tests\Feature\Components;

use App\Models\Opportunity;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\Feature\Api\ApiTestCase;

/**
 * مكونات الأساس (المرحلة 1) — تُختبر عرضاً معزولاً قبل استعمالها في شاشات M02/M03/M05/M06.
 */
class UiComponentsTest extends ApiTestCase
{
    public function test_status_badge_renders_label_and_tone_from_an_existing_vocabulary(): void
    {
        $this->blade(
            '<x-status-badge :value="$v" :colors="$colors" label-key="messages.leads.stages" />',
            ['v' => 'contacted', 'colors' => config('schoolfinder.opportunity.stages')],
        )
            ->assertSee(__('messages.leads.stages.contacted'))
            ->assertSee('badge-blue', false);

        $this->blade('<x-status-badge label="X" state="warning" icon="clock" />')
            ->assertSee('badge-amber', false)
            ->assertSee('data-state="warning"', false);

        // لون غير معروف لا يكسر الشارة ولا يخترع لوناً.
        $this->blade('<x-status-badge label="Y" tone="neon" />')->assertSee('badge-gray', false);
    }

    public function test_action_button_shows_the_disabled_reason_next_to_the_action(): void
    {
        $this->blade('<x-action-button :disabled="true" reason="الحضور يُسجَّل في يوم الموعد لا قبله">تسجيل الحضور</x-action-button>')
            ->assertSee('disabled', false)
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('aria-describedby="sf-reason-', false)
            ->assertSee(__('messages.ui.blocked_prefix').' — تسجيل الحضور: الحضور يُسجَّل في يوم الموعد لا قبله');

        $this->blade('<x-action-button href="/x" variant="secondary" size="sm">فتح</x-action-button>')
            ->assertSee('href="/x"', false)
            ->assertSee('sf-btn-secondary sf-btn-sm', false)
            ->assertDontSee(__('messages.ui.blocked_prefix'));
    }

    public function test_action_button_reads_permissions_from_the_existing_service(): void
    {
        $limited = $this->userWithPermissions([['module' => 'M05', 'key' => 'm05.screen']]);

        $this->actingAs($limited);
        $this->blade('<x-action-button :permission="[\'M05\', \'record\']">تعديل السعة</x-action-button>')
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('m05.record');

        $this->actingAs($this->primaryAdmin());
        $this->blade('<x-action-button :permission="[\'M05\', \'record\']">تعديل السعة</x-action-button>')
            ->assertDontSee('aria-disabled="true"', false);
    }

    public function test_permission_gate_hides_shows_or_explains(): void
    {
        $limited = $this->userWithPermissions([['module' => 'M02', 'key' => 'm02.screen']]);
        $this->actingAs($limited);

        $this->blade('<x-permission-gate module="M02">visible-content</x-permission-gate>')->assertSee('visible-content');
        $this->blade('<x-permission-gate module="M02" level="record">secret-action</x-permission-gate>')->assertDontSee('secret-action');
        $this->blade('<x-permission-gate module="M02" level="record">secret-action<x-slot:denied>denied-alt</x-slot:denied></x-permission-gate>')
            ->assertDontSee('secret-action')->assertSee('denied-alt');
        $this->blade('<x-permission-gate permission-key="m06.publish" fallback="reason">publish</x-permission-gate>')
            ->assertDontSee('>publish<', false)->assertSee('m06.publish');
        // بلا صلاحية محددة: مغلقة.
        $this->blade('<x-permission-gate>anything</x-permission-gate>')->assertDontSee('anything');
    }

    public function test_error_summary_renders_only_its_bag(): void
    {
        $this->withViewErrors(['status' => 'bad status'], 'filters');

        $this->blade('<x-error-summary bag="filters" title="T" />')
            ->assertSee('role="alert"', false)
            ->assertSee('bad status');

        $this->blade('<x-error-summary />')->assertDontSee('role="alert"', false);
    }

    public function test_form_field_wires_label_hint_required_and_error(): void
    {
        $this->withViewErrors(['first_name' => 'مطلوب']);

        $this->blade('<x-form-field name="first_name" label="الاسم" hint="تلميح" :required="true" id="fn" />')
            ->assertSee('for="fn"', false)
            ->assertSee('required', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="fn-hint fn-error"', false)
            ->assertSee('مطلوب');

        $this->blade('<x-form-field name="grade" type="select" :options="[\'KG1\' => \'KG1\']" value="KG1" :disabled="true" id="g" />')
            ->assertSee('<select', false)
            ->assertSee('selected', false)
            ->assertSee('disabled', false);
    }

    public function test_pagination_uses_the_paginator_urls_unchanged(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 8), 20, 8, 2, ['path' => '/leads', 'query' => ['status' => 'new']]);

        $this->blade('<x-pagination :paginator="$p" :numbers="true" />', ['p' => $paginator])
            ->assertSee('9–16', false)
            ->assertSee('/leads?status=new&amp;page=1', false)
            ->assertSee('/leads?status=new&amp;page=3', false)
            ->assertSee('aria-current="page"', false);

        $single = new LengthAwarePaginator([1], 1, 8, 1);
        $this->blade('<x-pagination :paginator="$p" />', ['p' => $single])->assertDontSee('<nav', false);
    }

    public function test_data_table_renders_rows_empty_and_loading_states(): void
    {
        $columns = [['key' => 'name', 'label' => 'الاسم'], ['key' => 'branch.name', 'label' => 'الفرع']];
        $rows = [['name' => 'هالة', 'branch' => ['name' => 'مدينة نصر']]];

        $this->blade('<x-data-table :columns="$c" :rows="$r" caption="عملاء" :row-actions="fn ($row) => \'act-\'.$row[\'name\']" />', ['c' => $columns, 'r' => $rows])
            ->assertSee('role="region"', false)
            ->assertSee('<th scope="col"', false)
            ->assertSee('هالة')->assertSee('مدينة نصر')->assertSee('act-هالة');

        $this->blade('<x-data-table :columns="$c" :rows="[]" empty-title="لا نتائج" />', ['c' => $columns])
            ->assertSee('لا نتائج')->assertDontSee('<table', false);

        $this->blade('<x-data-table :columns="$c" :loading="true" />', ['c' => $columns])
            ->assertSee('aria-busy="true"', false);
    }

    public function test_filter_bar_renders_search_selects_reset_and_its_errors(): void
    {
        $this->withViewErrors(['status' => 'قيمة غير صالحة'], 'filters');

        $this->blade(
            '<x-filter-bar action="/leads" search="هالة" :filters="$f" reset-url="/leads" />',
            ['f' => [['name' => 'status', 'label' => 'الحالة', 'options' => ['new' => 'جديد'], 'value' => 'new']]],
        )
            ->assertSee('method="GET"', false)
            ->assertSee('value="هالة"', false)
            ->assertSee('<option value="new" selected', false)
            ->assertSee('href="/leads"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('قيمة غير صالحة');
    }

    public function test_confirmation_dialog_is_a_real_csrf_form_with_method_spoofing(): void
    {
        $this->actingAs($this->primaryAdmin());
        $lead = Opportunity::firstOrFail();

        $this->blade('<x-confirmation-dialog name="x" :action="$a" method="PATCH" reason-name="cancel_reason" :reason-required="true" tone="danger" />', ['a' => route('leads.update', $lead)])
            ->assertSee('role="alertdialog"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('name="cancel_reason"', false)
            ->assertSee('sf-btn-danger', false);
    }
}
