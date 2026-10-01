<?php

namespace Tests\Feature\Api;

use App\Models\Application;
use App\Models\OrganizationSetting;
use App\Services\SettingService;

/**
 * M11 S04 — قائمة المستندات: هل يستطيع المدير ما يعدّه أن يُغيّر شيئاً؟
 *
 * فحص واحد يجيب عن سؤال واحد: هل مربّعات S04 تتكلّم لغة المستندات
 * التي تبنيها الطلبات فعلاً؟
 *
 * القائمتان today مختلفتان لا متداخلتين:
 *   - SettingService::documentTypes() وdefault لهي S04:
 *       id_copy, guardian_id, birth_cert, transcript, photo,
 *       consent, transfer, vaccination
 *   - config('schoolfinder.application.documents') الذي تقرأه
 *     ApplicationService::syncDocuments():
 *       birth_certificate, guardian_id, medical_report, transcript, photos
 *
 * النتيجة: ستّة مفاتيح يختارها المدير لا يبني منها سطراً واحداً،
 * وثلاثة مستندات حقيقية لا يستطيع الإصبع عليها أصلاً. الواجهة
 * تبدو نافذة فلا يفهم المستخدم لماذا لم يتغيّر شيء.
 *
 * الاختبار يوثّق التناقض ولا يصلحه: توحيد المصدر يغيّر قائمة
 * مستندات كل طلب قائم، وهو قرار منتج لا إصلاح صامت.
 */
class DocumentVocabularyTest extends ApiTestCase
{
    public function test_the_offered_keys_are_disjoint_from_the_keys_actually_built(): void
    {
        $offered = $this->service()->documentTypes();
        $built = $this->keysActuallyBuilt();

        $unreachable = array_values(array_diff($offered, $built));
        $untickable = array_values(array_diff($built, $offered));

        // كل مفتاح يعرضه نموذج S04 هو مفتاح تبنيه syncDocuments.
        $this->assertSame(
            [],
            $unreachable,
            'S04 يعرض مفاتيح لا يبني منها syncDocuments أي سطر: '.implode(', ', $unreachable),
        );

        // وكل مستند تبنيه الخدمة قابل للاختيار من النموذج.
        $this->assertSame(
            [],
            $untickable,
            'مستندات حقيقية لا يستطيع المدير تعليمها مطلوبة/اختيارية: '.implode(', ', $untickable),
        );
    }

    public function test_the_two_defaults_split_covers_exactly_the_built_keys(): void
    {
        $required = (array) $this->service()->default('docs_required');
        $optional = (array) $this->service()->default('docs_optional');
        $built = $this->keysActuallyBuilt();

        $this->assertSame(
            [],
            array_values(array_diff(array_merge($required, $optional), $built)),
            'افتراض S04 يحوي مفاتيح لا وجود لها في قائمة المستندات الفعلية.',
        );
    }

    public function test_the_documents_actually_built_are_read_from_the_organization_setting(): void
    {
        // المدير يعدّل S04 فيتغيّر البناء فعلاً. قبل هذا كانت
        // المربّعات تعرض مفاتيح لا يقرأها أحد، فكان التعديل صحيحاً
        // على الشاشة وبلا أثر على أي طلب يُبنى بعدها.
        $org = $this->primaryOrg();

        OrganizationSetting::updateOrCreate(
            ['organization_id' => $org->id, 'key' => 'docs_required'],
            ['group' => 's04', 'value' => ['transcript'], 'is_default' => false],
        );

        $lead = $this->freshOpportunity($org);

        $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $this->admin())->assertCreated();

        $required = Application::where('opportunity_id', $lead->id)
            ->firstOrFail()
            ->documents()
            ->where('required', true)
            ->pluck('key')
            ->all();

        $this->assertSame(['transcript'], $required, 'الإعداد لم يغيّر قائمة المطلوبة.');
    }

    public function test_a_form_style_none_value_does_not_empty_the_document_list(): void
    {
        // نموذج الويب يرسل '__none__' عند إلغاء تحديد كل المربّعات.
        // لو مرّ إلى البناء لصارت القائمة كلها اختيارية بصمت.
        $org = $this->primaryOrg();

        OrganizationSetting::updateOrCreate(
            ['organization_id' => $org->id, 'key' => 'docs_required'],
            ['group' => 's04', 'value' => ['__none__'], 'is_default' => false],
        );

        $lead = $this->freshOpportunity($org);

        $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $this->admin())->assertCreated();

        $documents = Application::where('opportunity_id', $lead->id)
            ->firstOrFail()
            ->documents()
            ->get();

        $this->assertCount(
            count($this->keysAlreadySorted()),
            $documents,
            "'__none__' يجب ألا يمسح القائمة.",
        );

        $this->assertGreaterThan(
            0,
            $documents->where('required', true)->count(),
            'يجب أن تبقى مستندات مطلوبة من config.',
        );
    }

    public function test_a_request_carries_every_configured_document_by_default(): void
    {
        // الطلب يبني القائمة نفسها كاملةً بلا إعداد للمؤسسة.
        $lead = $this->freshOpportunity();

        $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $this->admin())->assertCreated();

        $keys = Application::where('opportunity_id', $lead->id)
            ->firstOrFail()
            ->documents()
            ->pluck('key')
            ->sort()
            ->values()
            ->all();

        $this->assertSame($this->keysAlreadySorted(), $keys, 'الطلب لا يبني القائمة الكاملة.');
    }

    /* ------------------------------------------------------------------ */

    private function service(): SettingService
    {
        return new SettingService;
    }

    /** @return array<int, string> */
    private function keysActuallyBuilt(): array
    {
        return $this->keysAlreadySorted();
    }

    /** @return array<int, string> مفاتيح مرتبة تصاعدياً */
    private function keysAlreadySorted(): array
    {
        $keys = array_map(
            fn (array $doc) => (string) $doc['key'],
            config('schoolfinder.application.documents', []),
        );

        sort($keys);

        return $keys;
    }
}
