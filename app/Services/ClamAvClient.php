<?php

namespace App\Services;

use RuntimeException;

/**
 * عميل clamd ببروتوكول INSTREAM.
 *
 * لا تبعية composer: المقبس الخام مع `stream_socket_client` يكفي،
 * والربط بجهة خارجية على مستوى الشبكة يجعل كل ترقية حزمة أثراً
 * أمنياً في مسار تنزيل الملفات.
 *
 * **لا يميّز الفشل عن التنظيف.** clamd المتوقّف يعطي استثناء
 * سمسة، والاستثناء ليس `OK`. من يجرّبه لا يمرّر الملف: يعيد
 * `DocumentScanResult::unavailable`، والملف يبقى محبوساً. لولاه
 * لأصبح تعطّل الخدمة باباً يتجاوز الفحص.
 */
class ClamAvClient
{
    /**
     * @param  string  $host  مُعرِّف ماك clamd (بما فيه PING:PONG).
     * @param  int  $timeout  ثوانٍ. قصير عمداً: المسح عند الرفع
     *                        synchronous، ومهلة طويلة تُجمّد الطلب.
     */
    public function __construct(
        private readonly string $host = '127.0.0.1:3310',
        private readonly int $timeout = 10,
    ) {}

    /**
     * فحص ملف. تُرجع `OK` أو `FOUND` أو نصّ الخطأ.
     *
     * @return string
     */
    public function scanFile(string $absolutePath): string
    {
        $stream = $this->connect();

        if ($stream === null) {
            return 'ERROR: clamd unreachable';
        }

        $size = filesize($absolutePath);

        if ($size === false) {
            fclose($stream);

            return 'ERROR: cannot stat file';
        }

        // ترويسة INSTREAM: أمر + أربع بايتات حجم بصيغة network order.
        $header = "zINSTREAM\0".pack('N', $size);
        fwrite($stream, $header);

        $handle = fopen($absolutePath, 'rb');

        if ($handle === false) {
            fclose($stream);

            return 'ERROR: cannot open file';
        }

        $remaining = $size;

        while ($remaining > 0 && ! feof($handle)) {
            $chunk = fread($handle, (int) min(8192, $remaining));

            if ($chunk === false) {
                break;
            }

            fwrite($stream, $chunk);
            $remaining -= strlen($chunk);
        }

        fclose($handle);

        // بايت صفر = نهاية الدفعة.
        fwrite($stream, "\0");

        $reply = fgets($stream);
        fclose($stream);

        if ($reply === false || trim($reply) === '') {
            return 'ERROR: empty reply';
        }

        // `stream: OK` / `stream: Eicar-Signature FOUND` / `... ERROR`
        $parts = explode(' ', trim($reply));
        $last = (string) end($parts);

        if ($last === 'OK' || $last === 'FOUND') {
            return $last;
        }

        if (in_array($last, ['ERROR', 'INSTREAM size limit exceeded'], true)) {
            return 'ERROR: '.$last;
        }

        throw new RuntimeException('Unexpected clamd reply: '.$reply);
    }

    /**
     * @return resource|null
     */
    private function connect()
    {
        $errno = 0;
        $error = '';

        $stream = @stream_socket_client(
            'tcp://'.$this->host,
            $errno,
            $error,
            $this->timeout,
        );

        return $stream ?: null;
    }
}
