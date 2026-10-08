<?php

namespace Tests\Feature\FxAdmin\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * يجمع كل مفاتيح «الإجراء» التي تُكتب في سجل التدقيق من الكود (app/ وdatabase/seeders):
 * كل نداء AuditLogService::log() / logModelChange() — عبر $this->audit أو $audit أو app(AuditLogService::class).
 *
 * - المعامل حرفي ('x.y') أو تعبير ثلاثي → تؤخذ كل السلاسل الحرفية فيه.
 * - المعامل متغيّر هو معامل الدالة المحيطة (مثل private function log(..., string $action, ...)) →
 *   تُتبَّع نداءات تلك الدالة في الملف نفسه وتؤخذ السلاسل الحرفية في الموضع نفسه.
 * - ما لا يمكن حلّه يُعاد في unresolved ليفشل الاختبار (لا مفتاح يفلت دون تسمية).
 */
class AuditActionScanner
{
    /** @var array<string, list<string>> key => [file:line] */
    public array $keys = [];

    /** @var list<string> */
    public array $unresolved = [];

    public function scan(array $dirs): static
    {
        foreach ($dirs as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->getExtension() === 'php' && ! str_ends_with($f->getPathname(), 'AuditLogService.php')) {
                    $this->scanFile($f->getPathname());
                }
            }
        }
        ksort($this->keys);

        return $this;
    }

    private function scanFile(string $path): void
    {
        $src = file_get_contents($path);
        if (! str_contains($src, 'audit') && ! str_contains($src, 'AuditLogService')) {
            return;
        }
        $toks = array_values(array_filter(token_get_all($src), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $n = count($toks);

        for ($i = 0; $i < $n; $i++) {
            $t = $toks[$i];
            if (! is_array($t) || $t[0] !== T_STRING || ! in_array($t[1], ['log', 'logModelChange'], true)) {
                continue;
            }
            if (! $this->isOp($toks[$i - 1] ?? null) || ($toks[$i + 1] ?? null) !== '(' || ! $this->isAuditReceiver($toks, $i - 2)) {
                continue;
            }
            $args = $this->args($toks, $i + 1);
            $arg = $args[$t[1] === 'log' ? 0 : 1] ?? [];
            $where = basename($path).':'.$t[2];
            $this->collect($arg, $toks, $i, $where);
        }
    }

    private function collect(array $arg, array $toks, int $at, string $where): void
    {
        $lits = $this->literals($arg);
        if ($lits !== []) {
            foreach ($lits as $l) {
                $this->keys[$l][] = $where;
            }

            return;
        }

        // متغيّر واحد هو معامل الدالة المحيطة → تتبّع نداءاتها في الملف.
        if (count($arg) === 1 && is_array($arg[0]) && $arg[0][0] === T_VARIABLE) {
            [$fn, $pos] = $this->enclosingParam($toks, $at, $arg[0][1]);
            if ($fn !== null) {
                $found = false;
                for ($k = 0; $k < count($toks) - 2; $k++) {
                    $x = $toks[$k];
                    if (is_array($x) && $x[0] === T_STRING && $x[1] === $fn && ($toks[$k + 1] ?? null) === '('
                        && ($this->isOp($toks[$k - 1] ?? null) || (is_array($toks[$k - 1] ?? null) && $toks[$k - 1][0] === T_DOUBLE_COLON))) {
                        foreach ($this->literals($this->args($toks, $k + 1)[$pos] ?? []) as $l) {
                            $this->keys[$l][] = $where.' via '.$fn.'()';
                            $found = true;
                        }
                    }
                }
                if ($found) {
                    return;
                }
            }
        }

        $this->unresolved[] = $where;
    }

    /** @return array{0:?string,1:?int} */
    private function enclosingParam(array $toks, int $at, string $var): array
    {
        for ($k = $at; $k >= 0; $k--) {
            if (is_array($toks[$k]) && $toks[$k][0] === T_FUNCTION && is_array($toks[$k + 1] ?? null) && $toks[$k + 1][0] === T_STRING) {
                $params = $this->args($toks, $k + 2);
                foreach ($params as $p => $ptoks) {
                    foreach ($ptoks as $pt) {
                        if (is_array($pt) && $pt[0] === T_VARIABLE && $pt[1] === $var) {
                            return [$toks[$k + 1][1], $p];
                        }
                    }
                }

                return [null, null];
            }
        }

        return [null, null];
    }

    /** @return list<list<mixed>> top-level args starting at "(" index */
    private function args(array $toks, int $open): array
    {
        $depth = 0;
        $args = [[]];
        for ($k = $open; $k < count($toks); $k++) {
            $s = is_array($toks[$k]) ? $toks[$k][1] : $toks[$k];
            if (in_array($s, ['(', '[', '{'], true) || (is_array($toks[$k]) && in_array($toks[$k][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                if ($depth === 1) {
                    continue;
                }
            } elseif (in_array($s, [')', ']', '}'], true)) {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            } elseif ($depth === 1 && $s === ',') {
                $args[] = [];

                continue;
            }
            $args[count($args) - 1][] = $toks[$k];
        }

        return $args;
    }

    /** @return list<string> */
    private function literals(array $arg): array
    {
        $out = [];
        foreach ($arg as $x) {
            if (is_array($x) && $x[0] === T_CONSTANT_ENCAPSED_STRING) {
                $v = substr($x[1], 1, -1);
                // الشرط في التعبير الثلاثي ($to === 'revoked' ? …) ليس مفتاح إجراء: المفاتيح فيها نقطة.
                if (str_contains($v, '.')) {
                    $out[] = $v;
                }
            }
        }

        return $out;
    }

    private function isOp(mixed $t): bool
    {
        return is_array($t) && in_array($t[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);
    }

    /** $this->audit / $audit / app(AuditLogService::class) / app(\App\Services\AuditLogService::class) */
    private function isAuditReceiver(array $toks, int $k): bool
    {
        $t = $toks[$k] ?? null;
        if (is_array($t) && $t[0] === T_STRING && $t[1] === 'audit' && $this->isOp($toks[$k - 1] ?? null)) {
            return true; // $this->audit
        }
        if (is_array($t) && $t[0] === T_VARIABLE && $t[1] === '$audit') {
            return true;
        }
        if ($t === ')') {
            // app(...AuditLogService::class)
            $prev = $toks[$k - 1] ?? null;
            $cls = $toks[$k - 3] ?? null;

            return is_array($prev) && $prev[0] === T_CLASS && is_array($cls) && str_ends_with($cls[1], 'AuditLogService');
        }

        return false;
    }
}
