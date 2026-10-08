<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\Organization;

/**
 * M11 S09 — حالة التكاملات مكتوبة صراحة لكل عنصر. وجود التكامل في القائمة لا يعني أنه موصول:
 * «مربوط» لا يُعرض إلا لما يعمل فعلاً داخل اللوحة (واجهة الربط /api/v1 والبريد عبر خادم بريد مُعدّ).
 * ما يحتاج موفراً خارجياً بلا محوّل مبني يظهر «غير مربوط» مع سبب، ولا يُدّعى نجاح.
 */
class IntegrationStatusService
{
    /** @return array<int, array<string, mixed>> */
    public function all(Organization $organization): array
    {
        $mailer = (string) config('mail.default');
        $mailConfigured = ! in_array($mailer, ['log', 'array', ''], true);

        $tokens = ApiToken::query()
            ->whereHas('user', fn ($q) => $q->where('organization_id', $organization->id))
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        $activeTokens = (clone $tokens)->count();
        $lastApiUse = (clone $tokens)->max('last_used_at');

        return [
            [
                'key' => 'school_sis',
                'status' => 'not_connected',
                'last_sync' => null,
                'errors' => null,
                'action' => 'connect',
                'reason' => __('m11.integrations.reasons.no_adapter'),
                'note' => config('settings_pages.integrations.school_sis.configured') ? __('m11.integrations.credentials_present') : null,
            ],
            [
                'key' => 'whatsapp',
                'status' => 'not_connected',
                'last_sync' => null,
                'errors' => null,
                'action' => 'connect',
                'reason' => __('m11.integrations.reasons.provider_required'),
                'note' => config('settings_pages.integrations.whatsapp.configured') ? __('m11.integrations.credentials_present') : null,
                'link' => ['route' => 'communications.index', 'label' => __('m11.integrations.open_channels')],
            ],
            [
                'key' => 'email',
                'status' => $mailConfigured ? 'configured' : 'not_connected',
                'last_sync' => null,
                'errors' => null,
                'action' => 'manage',
                'reason' => $mailConfigured ? __('m11.integrations.reasons.server_managed', ['mailer' => $mailer]) : __('m11.integrations.reasons.mail_log_only'),
                'note' => null,
            ],
            [
                'key' => 'payment',
                'status' => 'not_connected',
                'last_sync' => null,
                'errors' => null,
                'action' => 'connect',
                'reason' => __('m11.integrations.reasons.provider_required'),
                'note' => config('settings_pages.integrations.payment.configured') ? __('m11.integrations.credentials_present') : null,
            ],
            [
                'key' => 'api',
                'status' => $activeTokens > 0 ? 'connected' : 'inactive',
                'last_sync' => $lastApiUse,
                'errors' => null,
                'tokens' => $activeTokens,
                'action' => 'manage',
                'reason' => __('m11.integrations.reasons.api_tokens'),
                'note' => null,
            ],
        ];
    }
}
