<?php

namespace App\Services\Comms\Contracts;

use App\Models\DeliveryLog;

/**
 * حدّ موفر الإرسال لقناة واحدة. لا يوجد تنفيذ في هذا الإصدار (انظر config/sf_comms.php).
 * التنفيذ يرسل الرسالة ويعيد حالة أولية موثوقة من الموفر (sent / accepted / failed + سبب).
 */
interface CommsProvider
{
    /** @return array{status: string, failure_reason?: ?string, error?: ?string} */
    public function dispatch(DeliveryLog $log, string $renderedBody, ?string $subject): array;
}
