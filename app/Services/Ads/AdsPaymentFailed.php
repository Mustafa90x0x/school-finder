<?php

namespace App\Services\Ads;

use RuntimeException;

/** رفض البوابة أو تعذّر الاتصال بها — لا يُسجَّل أي دفع. */
class AdsPaymentFailed extends RuntimeException {}
