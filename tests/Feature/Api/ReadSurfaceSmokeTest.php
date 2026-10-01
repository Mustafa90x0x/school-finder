<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationReview;
use App\Services\CampaignService;

/**
 * مسح شامل لكل مسارات القراءة في /api/v1.
 *
 * هذا ليس اختبار سلوك (لكل موديول ملفه)، بل اختبار بلاء:
 * أي مسار قراءة يمرّ على أصناف الموارد والمراجع نفسها، وأي خطأ
 * استيراد أو صنف مفقود يظهر هنا كـ 500 بدل أن ينتظر أول عميل.
 *
 * كل نقطة نهاية GET تُطلب مرة واحدة ويُشترط أن تكون 200/401
 * لا 500. الاختبار يسقط عند أول خطأ فقط لأنه يوقف التنفيذ.
 */
class ReadSurfaceSmokeTest extends ApiTestCase
{
    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function readEndpoints(): array
    {
        $opportunity = null; // filled at runtime

        return [
            // المصادقة والذات
            'auth.sessions' => ['/api/v1/auth/sessions', []],

            'me' => ['/api/v1/me', []],
            'me.capabilities' => ['/api/v1/me/capabilities', []],
            'me.branches' => ['/api/v1/me/branches', []],
            'me.catalog' => ['/api/v1/me/catalog', []],

            // M01
            'dashboard.index' => ['/api/v1/dashboard', []],
            'dashboard.kpis' => ['/api/v1/dashboard/kpis', []],

            // M02 — needs a record id
            'leads.index' => ['/api/v1/leads', []],
            'leads.filters' => ['/api/v1/leads/filters', []],

            // M03
            'visits.index' => ['/api/v1/visits', []],
            'visits.filters' => ['/api/v1/visits/filters', []],

            // M04
            'applications.index' => ['/api/v1/applications', []],
            'applications.filters' => ['/api/v1/applications/filters', []],

            // M05
            'seats.index' => ['/api/v1/seats', []],
            'seats.fees' => ['/api/v1/seats?tab=fees', []],
            'seats.ledger' => ['/api/v1/seats?tab=ledger', []],
            'seats.filters' => ['/api/v1/seats/filters', []],

            // M06
            'organization.index' => ['/api/v1/organization', []],
            'organization.filters' => ['/api/v1/organization/filters', []],

            // M07
            'campaigns.index' => ['/api/v1/campaigns', []],
            'campaigns.filters' => ['/api/v1/campaigns/filters', []],

            // M08
            'reports.index' => ['/api/v1/reports', []],
            'reports.tabs' => ['/api/v1/reports/tabs', []],

            // M09
            'team.index' => ['/api/v1/team', []],
            'team.filters' => ['/api/v1/team/filters', []],

            // M10
            'subscription.index' => ['/api/v1/subscription', []],
            'subscription.filters' => ['/api/v1/subscription/filters', []],
            'subscription.limits' => ['/api/v1/subscription?tab=limits', []],
            'subscription.subscribe' => ['/api/v1/subscription?tab=subscribe', []],
            'subscription.invoices' => ['/api/v1/subscription?tab=invoices', []],
            'subscription.payments' => ['/api/v1/subscription?tab=payments', []],

            // M11
            'settings.index' => ['/api/v1/settings', []],
            'settings.groups' => ['/api/v1/settings/groups', []],
            'settings.readiness' => ['/api/v1/settings/readiness', []],

            // M12
            'communications.index' => ['/api/v1/communications', []],
            'communications.filters' => ['/api/v1/communications/filters', []],
            'communications.channels' => ['/api/v1/communications?tab=channels', []],
            'communications.templates' => ['/api/v1/communications?tab=templates', []],
            'communications.deliveries' => ['/api/v1/communications?tab=deliveries', []],
        ];
    }

    public function test_every_list_and_catalog_endpoint_answers_without_a_server_error(): void
    {
        $headers = $this->admin();
        $failures = [];

        foreach (static::readEndpoints() as $name => [$uri, $query]) {
            $response = $this->getJson($uri, $headers);

            if ($response->status() >= 500) {
                $failures[] = "{$name} ({$uri}) => {$response->status()}";
            }
        }

        $this->assertSame([], $failures, 'مسارات قراءة ترمي خطأ خادماً.');
    }

    public function test_every_record_scoped_read_endpoint_answers_without_a_server_error(): void
    {
        // مسارات تحتاج معرّفاً: تُبنى من سجلات حقيقية لا أرقام مفتوحة،
        // فأي خطأ في تحميل الموارد يظهر هنا.
        $headers = $this->admin();

        $lead = $this->freshOpportunity();
        // visit() تُرجع [visit, opportunity] لا موديلاً واحداً.
        [$visit] = $this->visit();
        $application = $this->applicationFor($lead);
        $campaign = $this->campaign();
        $branch = $this->branch();

        // سجلات قد لا وجود لها في البذور: كل حالة تضيف مسارها ولا
        // تضيف غيرها، فلا يسقط الفحص كله بسبب صفٍّ غائب.
        $cases = [
            "/api/v1/leads/{$lead->id}" => "leads.show {$lead->id}",
            "/api/v1/leads/{$lead->id}/inquiries" => "leads.inquiries {$lead->id}",
            "/api/v1/visits/{$visit->id}" => "visits.show {$visit->id}",
            "/api/v1/applications/{$application->id}" => "applications.show {$application->id}",
            "/api/v1/applications/{$application->id}/decision" => "applications.decision {$application->id}",
            "/api/v1/campaigns/{$campaign->id}" => "campaigns.show {$campaign->id}",
            "/api/v1/campaigns/{$campaign->id}?tab=performance" => "campaigns.performance {$campaign->id}",
            "/api/v1/organization/branches/{$branch->id}" => "branches.show {$branch->id}",
            "/api/v1/seats?branch_id={$branch->id}" => 'seats.filtered',
        ];

        foreach ([
            'organization/programs' => OrganizationProgram::class,
            'organization/facilities' => OrganizationFacility::class,
            'organization/media' => OrganizationMedia::class,
            'organization/reviews' => OrganizationReview::class,
            'organization/followers' => OrganizationFollower::class,
            'communications/channels' => CommChannel::class,
            'communications/templates' => MessageTemplate::class,
            'communications/deliveries' => DeliveryLog::class,
        ] as $segment => $model) {
            $row = $this->optional($model);

            if ($row !== null) {
                $cases["/api/v1/{$segment}/{$row->id}"] = "{$segment}.show {$row->id}";
            }
        }

        $failures = [];
        $covered = [];

        foreach ($cases as $uri => $name) {
            $response = $this->getJson($uri, $headers);
            $covered[] = $name;

            if ($response->status() >= 500) {
                $failures[] = "{$name} ({$uri}) => {$response->status()}";
            }
        }

        $this->assertSame([], $failures, 'مسارات قراءة بمعرّف ترمي خطأ خادماً.');
        $this->assertGreaterThanOrEqual(9, count($covered), 'تغطية مسارات القراءة بمعرّف انكمشت.');
    }

    public function test_no_read_endpoint_leaks_another_organizations_records(): void
    {
        // المتسرب الأشد خطورة يظهر هنا: 200 مع بيانات مستأجر آخر.
        $this->rivalTenant(['M01', 'M02', 'M03', 'M04', 'M05', 'M06', 'M07', 'M08', 'M09', 'M10', 'M11', 'M12']);

        $headers = $this->admin();
        $markers = [
            'Rival Branch', 'Rival Grade', 'Rival Fee', 'Rival Only Campaign',
            'Rival Admin', 'Rival School', 'Rival 2026',
        ];

        $leaks = [];

        foreach (static::readEndpoints() as $name => [$uri, $query]) {
            $body = $this->getJson($uri, $headers)->getContent();

            foreach ($markers as $marker) {
                if (str_contains((string) $body, $marker)) {
                    $leaks[] = "{$name} ({$uri}) revealed «{$marker}»";
                }
            }
        }

        $this->assertSame([], $leaks, 'تسريب بيانات مستأجر آخر في مسار قراءة.');
    }

    public function test_an_unknown_identifier_is_404_in_the_json_envelope_not_500(): void
    {
        $headers = $this->admin();

        foreach ([
            '/api/v1/leads/999999',
            '/api/v1/visits/999999',
            '/api/v1/applications/999999',
            '/api/v1/campaigns/999999',
            '/api/v1/organization/branches/999999',
            '/api/v1/communications/channels/999999',
        ] as $uri) {
            $this->getJson($uri, $headers)
                ->assertNotFound()
                ->assertJsonStructure(['data', 'meta', 'errors' => [['code']]]);
        }
    }

    public function test_a_read_without_a_token_is_401_with_the_json_envelope(): void
    {
        foreach (static::readEndpoints() as $name => [$uri, $query]) {
            if ($name === 'auth.sessions') {
                continue;
            }

            $this->getJson($uri)
                ->assertUnauthorized()
                ->assertJsonPath('errors.0.code', ErrorCode::UNAUTHENTICATED);
        }
    }

    /* ------------------------------------------------------------------ */

    private function applicationFor(Opportunity $lead): Application
    {
        $response = $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $this->admin())->assertCreated();

        return Application::findOrFail($response->json('data.id'));
    }

    private function campaign(): AdsCampaign
    {
        $response = $this->postJson('/api/v1/campaigns', [
            'name' => 'حملة المسح',
            'objective' => array_key_first(CampaignService::objectives()),
        ], $this->admin())->assertCreated();

        return AdsCampaign::findOrFail($response->json('data.id'));
    }

    private function optional(string $model, string $column = 'organization_id'): ?object
    {
        return $model::where($column, $this->primaryOrg()->id)->first();
    }
}
