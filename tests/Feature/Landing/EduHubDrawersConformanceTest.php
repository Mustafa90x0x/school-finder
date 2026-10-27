<?php

namespace Tests\Feature\Landing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * مطابقة دراور المزايا في صفحة EduHub العامة مع مرجع React
 * (src/components/*-drawer.tsx في «EduHub»): العناوين والتعليقات العلوية،
 * مجموعات التبويبات، التعليقات التوضيحية «نموذج توضيحي»، تذييل كل درور
 * (CTA طلب العرض + «الرابط الثانوي» حيث يوجد في المرجع)، ونموذج العرض
 * التوضيحي بكل ميزة ينشر إلى demo-requests.store. الكل مُثبَّت على «/».
 */
class EduHubDrawersConformanceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function homeHtml(): string
    {
        return $this->get('/')->assertOk()->getContent();
    }

    public function test_all_eight_drawers_mount_once_with_overlay_and_panel(): void
    {
        $html = $this->homeHtml();

        $drawers = ['features', 'inquiries', 'admissions', 'seats', 'ads', 'reports', 'mobile-app', 'white-label'];
        foreach ($drawers as $id) {
            $this->assertStringContainsString("eduhubDrawer('".$id."')", $html, "درور {$id} غير منصوب");
        }
        $this->assertSame(8, substr_count($html, "eduhubDrawer('"), 'عدد الدروس المنصوبة');

        // كل درور حوار كامل (مثبت في المرجع وهو مخفي حتى يفتح): طبقة تعتيم + لوحة + إغلاق.
        $this->assertSame(8, substr_count($html, 'eu-sheet-overlay'));
        $this->assertSame(8, substr_count($html, 'eu-sheet-panel'));
        $this->assertSame(8, substr_count($html, 'eu-sheet-close'));
        $this->assertSame(10, substr_count($html, 'role="dialog"'), '8 درور + عارضا الصور بملء الشاشة');
        $this->assertSame(10, substr_count($html, 'aria-modal="true"'));
    }

    public function test_drawer_titles_and_taglines_match_the_reference(): void
    {
        $html = $this->homeHtml();

        $expected = [
            ['ملف المؤسسة', 'امنح الأسرة أسبابًا واضحة لاختيار زيارة مدرستك'],
            ['إدارة الاستفسارات والعملاء المحتملين', 'اهتمام الأسرة يستحق متابعة تقرّبه من التقديم'],
            ['إدارة القبول والتسجيل', 'كل طلب له مسار، وكل خطوة تقرّب التسجيل'],
            ['إدارة المقاعد الشاغرة', 'اعرف أين تقترب من الامتلاء وأين تحتاج إلى طلب جديد'],
            ['الإعلانات الذكية', 'استهدف الطلب الذي تحتاجه، وقِس ما يحدث بعد الإعلان'],
            ['التقارير والتحليلات', 'قِس ما يقود إلى التسجيل، لا حجم النشاط فقط'],
            ['تطبيق الجوال للمؤسسات', 'تابع فرص التسجيل من هاتفك: استفسارات وزيارات وطلبات في مكان واحد، مع تنبيهات وإجراءات تُبقيك قريبًا من فريقك حتى بعيدًا عن المكتب.'],
            ['النظام الخاص باسم مدرستك', 'رحلة قبول متكاملة تديرها مدرستك وتظهر باسمها'],
        ];

        foreach ($expected as [$title, $tagline]) {
            $this->assertStringContainsString($title, $html, "عنوان درور مفقود: «{$title}»");
            $this->assertStringContainsString($tagline, $html, "تعليق درور مفقود: «{$title}»");
        }
    }

    public function test_drawer_tab_sets_match_the_reference(): void
    {
        $html = $this->homeHtml();

        // المرجع: ملف المؤسسة 6 · الاستفسارات 6 · القبول 5 · المقاعد 5 ·
        // الإعلانات 5 · التقارير 5 · الجوال 5 · النظام الخاص 3 = 40.
        $this->assertSame(40, substr_count($html, 'role="tab"'), 'عدد التبويبات الكلي');
        $this->assertSame(8, substr_count($html, 'role="tablist"'), 'عدد شرائط التبويبات');

        $sets = [
            ['نظرة عامة', 'رحلة ولي الأمر', 'ماذا يتضمن؟', 'معاينة الصفحة', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'العملاء المحتملون', 'رحلة الاستفسار', 'معاينة اللوحة', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'رحلة الطلب', 'معاينة اللوحة', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'رحلة المقعد', 'معاينة اللوحة', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'رحلة الحملة', 'معاينة اللوحة', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'من البيانات للقرار', 'معاينة اللوحة', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'رحلة الإشعار', 'معاينة التطبيق', 'فوائد لك', 'اطلب عرضًا'],
            ['نظرة عامة', 'خطوات الإطلاق', 'اطلب عرضًا'],
        ];

        $offset = 0;
        foreach ($sets as $set) {
            foreach ($set as $label) {
                $pos = strpos($html, $label, $offset);
                $this->assertNotFalse($pos, "تبويب «{$label}» مفقود أو خارج الترتيب");
                $offset = $pos + strlen($label);
            }
        }
    }

    public function test_drawer_footers_match_the_reference_cta_structure(): void
    {
        $html = $this->homeHtml();

        // CTA «اطلب عرضًا تجريبيًا» بخلفية mint في خمسة درور، وb-bg-primary في ثلاثة
        // (المقاعد، التقارير، النظام الخاص)، ورابط «عرض التفاصيل الكاملة» في الخمسة.
        $this->assertSame(5, substr_count($html, 'inline-flex h-12 items-center justify-center gap-2 rounded-md bg-mint'));
        $this->assertSame(3, substr_count($html, 'inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-md bg-primary'));
        $this->assertSame(7, substr_count($html, 'اطلب عرضًا تجريبيًا'));
        $this->assertSame(1, substr_count($html, 'اطلب عرضًا للنظام الخاص'));
        $this->assertSame(5, substr_count($html, 'عرض التفاصيل الكاملة'));

        $leadIns = [
            'شاهد كيف يصبح ملف مدرستك بداية للتواصل',
            'شاهد كيف ينتقل اهتمام الأسرة إلى طلب قبول',
            'شاهد رحلة الطلب من التقديم إلى التسجيل',
            'شاهد كيف ترتبط المقاعد المتاحة بخطة القبول والتسويق',
            'شاهد كيف تخدم حملاتك المراحل التي تحتاج إلى تسجيلات',
            'شاهد مؤشرات تربط التسويق بالقبول وإشغال المقاعد',
            'شاهد كيف تتابع فرص التسجيل من هاتفك',
            'شاهد رحلة القبول كاملة بهوية مدرستك',
        ];
        foreach ($leadIns as $text) {
            $this->assertStringContainsString($text, $html, "تذييل درور مفقود: «{$text}»");
        }
    }

    public function test_illustrative_captions_match_the_reference_wording(): void
    {
        $html = $this->homeHtml();

        $captions = [
            'نموذج توضيحي لملف المؤسسة وصفحة التقديم لأولياء الأمور',
            'نموذج توضيحي لصفحة مدرسة كما تظهر لأولياء الأمور',
            'نموذج توضيحي لصندوق الاستفسارات وتطبيق ولي الأمر',
            'نموذج توضيحي للوحة العملاء المحتملين كما تظهر لفريق المؤسسة',
            'نموذج توضيحي للوحة القبول وتطبيق ولي الأمر',
            'نموذج توضيحي للوحة المقاعد وتطبيق ولي الأمر',
            'نموذج توضيحي للوحة الحملة وتطبيق ولي الأمر',
            'نموذج توضيحي للوحة التقارير وتطبيق ولي الأمر',
            'نموذج توضيحي لتطبيق المؤسسات على الهاتف',
            'نموذج توضيحي — الأسماء والأرقام أمثلة للعرض فقط',
            'نموذج توضيحي — نفس النظام بثلاث هويات مدارس مختلفة',
        ];
        foreach ($captions as $caption) {
            $this->assertStringContainsString($caption, $html, "التعليق التوضيحي مفقود: «{$caption}»");
        }
    }

    public function test_each_drawer_renders_the_demo_form_into_demo_requests(): void
    {
        $html = $this->homeHtml();

        // نموذج العرض التوضيحي يتكرر مرة في كل درور، بنفس كتابة المرجع.
        $this->assertSame(8, substr_count($html, 'اسمك ورقمك يكفوا نبدأ'), 'عدد نماذج العرض بالدروس');
        $this->assertSame(8, substr_count($html, "sourceCta: 'drawer_demo_tab'"));
        $this->assertSame(8, substr_count($html, 'مثال: أحمد سمير'), 'حقل الاسم يتكرر في كل درور');

        // كل درور يمرر ميزته إلى المصدر ليُحفظ في ملاحظات الفرصة عند وصولها.
        $features = [
            'ملف المؤسسة',
            'إدارة الاستفسارات والعملاء المحتملين',
            'إدارة القبول',
            'إدارة المقاعد',
            'الإعلانات الذكية',
            'التقارير والتحليلات',
            'تطبيق المؤسسات',
            'النظام الخاص باسم مدرستك',
        ];
        foreach ($features as $feature) {
            $this->assertStringContainsString("sourceFeature: '{$feature}'", $html, "ميزة مفقودة في نموذج درور: «{$feature}»");
        }

        // كل نموذج ينشر إلى نقطة نهاية واحدة تؤلف فرصة M02 (8 درور + نموذج قسم التواصل).
        $this->assertSame(9, substr_count($html, route('demo-requests.store')), '8 نماذج درور + نموذج قسم التواصل');
        $this->assertSame(8, substr_count($html, 'هنتواصل معاك على'), 'رسالة النجاح تتكرر 8 مرات، مرة بكل درور');
    }

    public function test_bento_cards_open_the_drawer_matching_the_reference(): void
    {
        $html = $this->homeHtml();

        // المرجع (src/routes/index.tsx): كل بطاقة تبث openDrawer(href.slice(1)).
        // البطاقة الأولى («Leads والاستفسارات») تفتح درور الاستفسارات وليس ملف المؤسسة.
        $cards = [
            ['Leads والاستفسارات', 'inquiries'],
            ['القبول', 'admissions'],
            ['المقاعد', 'seats'],
            ['الإعلانات الذكية', 'ads'],
            ['ملف المؤسسة', 'features'],
            ['التقارير', 'reports'],
            ['تطبيق الجوال', 'mobile-app'],
        ];

        $start = strpos($html, 'auto-rows-[minmax(150px,auto)]');
        $this->assertNotFalse($start, 'شبكة الحلول غير موجودة');
        $end = strpos($html, '</ul>', $start);
        $grid = substr($html, $start, $end - $start);

        $cursor = 0;
        foreach ($cards as [$title, $signal]) {
            $trigger = strpos($grid, "openDrawer('".$signal."')", $cursor);
            $this->assertNotFalse($trigger, "بطاقة «{$title}» لا تبث عنصرها ولا مفتوح («{$signal}»)");
            $titlePos = strpos($grid, $title, $trigger);
            $this->assertNotFalse($titlePos, "عنوان «{$title}» خارج بطاقته التي تبث «{$signal}»");
            $cursor = $trigger + 1;
        }

        // مواضع المرساة مطابقة للصفحة المرجعية: ملف المؤسسة يحمل id="institution-profile".
        $this->assertStringContainsString('id="inquiries"', $grid);
        $this->assertStringContainsString('id="institution-profile"', $grid);
    }

    public function test_gallery_mocks_open_a_fullscreen_viewer(): void
    {
        $html = $this->homeHtml();

        // درور ملف المؤسسة يحمل معرضي صور، وكلاهما يفتح عارضًا بملء الشاشة
        // يدير مفتاح Escape ولا يغلق الدرور تحته (AGENTS.md).
        $this->assertSame(2, substr_count($html, 'x-data="eduhubGallery('), 'عدد معارض الصور في درور ملف المؤسسة');
        $this->assertSame(2, substr_count($html, 'data-gallery-fullscreen'), 'عداد العارض بملء الشاشة');
        $this->assertStringContainsString('cursor-zoom-in', $html, 'الصور قابلة للتكبير');
    }
}
