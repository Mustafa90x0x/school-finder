<?php

namespace App\Services\Comms;

use App\Services\Comms\Contracts\CommsProvider;

/**
 * حالة موفر كل قناة — مصدر واحد للواجهة والـAPI وفحص الجاهزية.
 *
 * «متصل» يعني مشغّلًا مضبوطًا ومنفّذًا فعلاً. مشغّل مضبوط في البيئة بلا تنفيذ يُعرض
 * «مضبوط ولم يُنفّذ بعد» لا «متصل» — لا ادعاء بأن خدمة خارجية موصولة.
 */
class CommsProviderRegistry
{
    /** @return array{connected: bool, driver: ?string, state: string} */
    public function status(string $channel): array
    {
        $driver = config('sf_comms.providers.'.$channel);
        $implemented = (array) config('sf_comms.implemented', []);

        if (blank($driver)) {
            return ['connected' => false, 'driver' => null, 'state' => 'not_connected'];
        }

        if (! isset($implemented[$driver]) || ! is_subclass_of($implemented[$driver], CommsProvider::class)) {
            return ['connected' => false, 'driver' => (string) $driver, 'state' => 'driver_missing'];
        }

        return ['connected' => true, 'driver' => (string) $driver, 'state' => 'connected'];
    }

    public function connected(string $channel): bool
    {
        return $this->status($channel)['connected'];
    }

    public function provider(string $channel): ?CommsProvider
    {
        $status = $this->status($channel);

        return $status['connected'] ? app(config('sf_comms.implemented')[$status['driver']]) : null;
    }

    /**
     * حالة اعتماد الموفر لقالب على قناة: not_required · provider_not_connected.
     * (approved / in_review تأتي من الموفر نفسه حين يُربط — لا تُخترع هنا.)
     */
    public function templateApprovalState(string $channel): string
    {
        if (! in_array($channel, (array) config('sf_comms.provider_approval_channels', []), true)) {
            return 'not_required';
        }

        return $this->connected($channel) ? 'not_submitted' : 'provider_not_connected';
    }
}
