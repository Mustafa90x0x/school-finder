<?php

namespace App\Http\Api;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * غلاف الاستجابة الموحّد لكل نقاط نهاية /api/v1.
 *
 *   نجاح : { "data": ..., "meta": {...} }
 *   خطأ  : { "data": null, "meta": {...}, "errors": [ {code, field, messages} ] }
 *
 * الغلاف موجود لسببين: العميل يجد المسار نفسه دائماً (data)،
 * والصفحة/التصفية تنزل في meta فلا تختلط بجسم العنصر.
 */
final class ApiEnvelope
{
    /**
     * استجابة ناجحة بجسم واحد.
     */
    public static function item(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => $meta ?: null,
        ], $status);
    }

    /**
     * استجابة ناجحة لمورد أُنشئ (201 + Location).
     */
    public static function created(mixed $data, ?string $location = null, array $meta = []): JsonResponse
    {
        $response = self::item($data, $meta, 201);

        if ($location !== null) {
            $response->header('Location', $location);
        }

        return $response;
    }

    /**
     * استجابة ناجحة بلا جسم (DELETE / logout).
     */
    public static function ok(array $meta = []): JsonResponse
    {
        return self::item(null, $meta ?: ['status' => 'ok']);
    }

    /**
     * استجابة قائمة غير مُصفّحة، مع الإجمالي في meta.
     *
     * تُستخدم فقط للمجموعات الصغيرة المرجعية (الفروع، السنوات، القنوات).
     * كل قائمة يمكن أن تكبر تُرجَع paginated() لا هذه.
     */
    public static function collection(iterable $data, array $meta = []): JsonResponse
    {
        $items = is_array($data) ? $data : collect($data)->values()->all();

        return response()->json([
            'data' => $items,
            'meta' => $meta + ['total' => count($items)],
        ]);
    }

    /**
     * استجابة قائمة مُصفّحة — meta.pagination هي عقد الصفحة.
     */
    public static function paginated(LengthAwarePaginator $paginator, $resource, array $meta = []): JsonResponse
    {
        return response()->json([
            'data' => $resource,
            'meta' => $meta + [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'has_more' => $paginator->hasMorePages(),
                ],
            ],
        ]);
    }

    /**
     * استجابة خطأ — الرسالة تُشتق من الكود، لا العكس.
     */
    public static function error(int $status, ApiException $e, array $meta = []): JsonResponse
    {
        $body = [
            'data' => null,
            'meta' => ($meta ?: $e->meta) ?: null,
            'errors' => $e->errors !== [] ? $e->errors : [[
                'code' => $e->errorCode,
                'field' => null,
                'messages' => [self::messageFor($e->errorCode, $e->getMessage())],
            ]],
        ];

        return response()->json($body, $status);
    }

    /**
     * خطأ ببساطة: كود + رسالة.
     */
    public static function fail(string $code, int $status, string $message = '', array $meta = []): JsonResponse
    {
        return self::error($status, new ApiException($code, $status, [], $meta, $message));
    }

    /**
     * خطأ 422 من أخطاء تحقق Laravel.
     */
    public static function validation(\Illuminate\Validation\ValidationException $e): JsonResponse
    {
        $mapped = ApiException::fromValidation($e);

        return self::error($mapped->status, $mapped);
    }

    /**
     * 404 لسجل غير موجود أو غير مملوك.
     *
     * ملاحظة أمنية مقصودة: سجل مؤسسة أخرى يُرجَع 404 لا 403،
     * حتى لا تكشف الواجهة وجود سجل لا يملكه المستدعي.
     */
    public static function missing(string $type = 'record'): JsonResponse
    {
        return self::fail(ErrorCode::NOT_FOUND, 404, __('api.errors.not_found', ['type' => $type]));
    }

    /**
     * 403 مع سبب مميّز — screen permission أم نطاق فرع أم مستوى صلاحية.
     */
    public static function denied(string $code, array $meta = []): JsonResponse
    {
        return self::error(403, new ApiException($code, 403, [], $meta));
    }

    public static function unauthorized(string $code = ErrorCode::UNAUTHENTICATED, string $message = ''): JsonResponse
    {
        return self::fail($code, 401, $message);
    }

    /**
     * نصّ معروض للكود — قابل للتعريب، والعميل لا يعتمد عليه.
     */
    public static function messageFor(string $code, string $fallback = ''): string
    {
        $translated = __('api.errors.' . $code);

        if (is_string($translated) && $translated !== 'api.errors.' . $code) {
            return $translated;
        }

        return $fallback !== '' ? $fallback : $code;
    }

    /**
     * ترويسة Link لترقيم الصفحات (متوافقة مع RFC 5988).
     */
    public static function withLinkHeader(LengthAwarePaginator $paginator, Request $request): LengthAwarePaginator
    {
        return $paginator->withPath($request->url());
    }
}
