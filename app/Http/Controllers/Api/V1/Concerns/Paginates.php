<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ترقيم وتصفية وترتيب موحّد لكل نقاط النهاية.
 *
 *خيار مقصود: التصفية غير الصالحة تُرجع 422 ولا تُتجاهل صامتاً.
 * في الويب كان `?status=xxx` غير الصالح يُحذف من الاستعلام بصمت بينما
 * الواجهة تُعلن «التصفية مفعّلة» — وهذا يخدم عميلاً بلا واجهة، لأنه
 * يعطي بيانات غير مفلترة مع انطباع أنها مفلترة.
 */
trait Paginates
{
    /**
     * حجم الصفحة مع التطبيق على config('api.pagination').
     */
    protected function perPage(Request $request): int
    {
        $default = (int) config('api.pagination.per_page', 25);
        $max = (int) config('api.pagination.max_per_page', 100);

        if (! $request->query->has('per_page')) {
            return $default;
        }

        $value = $request->query('per_page');

        if (! is_numeric($value) || (int) $value != $value || (int) $value < 1 || (int) $value > $max) {
            throw ApiException::field(ErrorCode::OUT_OF_RANGE, 'per_page');
        }

        return (int) $value;
    }

    /**
     * ترقيم مُطبَّق على Builder.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function paginateQuery(Request $request, Builder $query): LengthAwarePaginator
    {
        $page = $request->query('page', 1);

        if (! is_numeric($page) || (int) $page != $page || (int) $page < 1) {
            throw ApiException::field(ErrorCode::OUT_OF_RANGE, 'page');
        }

        return $query->paginate($this->perPage($request))
            ->withPath($request->url())
            ->withQueryString();
    }

    /**
     * تصفية مُتحقَّق منها: القيمة يجب أن تكون ضمن $allowed وإلا 422.
     *
     * @param  array<int, string|int>  $allowed
     */
    protected function filterIn(Request $request, string $param, array $allowed, ?string $field = null): ?string
    {
        if (! $request->query->has($param)) {
            return null;
        }

        $value = (string) $request->query($param);

        if ($value === '') {
            return null;
        }

        if (! in_array($value, array_map('strval', $allowed), true)) {
            $this->failFilter($field ?? $param);
        }

        return $value;
    }

    /**
     * تصفية معرّف (فرع/سنة) موجود فعلاً وداخل النطاق.
     */
    protected function filterId(
        Request $request,
        string $param,
        array $validIds,
        ?string $field = null,
    ): ?int {
        if (! $request->query->has($param)) {
            return null;
        }

        $raw = $request->query($param);

        if ($raw === '' || $raw === null) {
            return null;
        }

        if (! is_numeric($raw)) {
            $this->failFilter($field ?? $param);
        }

        $id = (int) $raw;

        if (! in_array($id, array_map('intval', $validIds), true)) {
            $this->failFilter($field ?? $param);
        }

        return $id;
    }

    /**
     * ترتيب مُتحقَّق منه: فقط المفاتيح المسموحة، والاتجاه من قائمتين.
     *
     * اتجاه الافتراضي يُمرَّر من المتحكم لا يُفترض هنا: «الأحدث» صحيح
     * لمعظم القوائم، لكن جدول المواعيد معكوس المعنى — أول زيارة
     * قادمة هي الأهم، فترتيبها تنازلياً يضع أبعد موعد في الأعلى.
     *
     * @param  array<int, string>  $sortable
     */
    protected function applySort(
        Request $request,
        Builder $query,
        array $sortable,
        string $default,
        string $defaultDirection = 'desc',
    ): Builder {
        $sort = $request->query('sort');

        if ($sort === null || $sort === '') {
            $sort = $default;
        } elseif (! in_array($sort, $sortable, true)) {
            $this->failFilter('sort', ErrorCode::INVALID_SORT);
        }

        $raw = $request->query('sort_dir');
        $direction = $raw === null || $raw === '' ? $defaultDirection : strtolower((string) $raw);

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $this->failFilter('sort_dir', ErrorCode::INVALID_SORT);
        }

        return $query->orderBy($sort, $direction);
    }

    /**
     * بحث نصّي على أعمدة محددة — نفس دلالات الويب (LIKE غير مفهرس)،
     * لكن без صمت: العميل يعرف أن البحث جزئي وليس مطابقاً.
     */
    protected function applySearch(Request $request, Builder $query, array $columns): Builder
    {
        $term = trim((string) $request->query('search', ''));

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($columns, $term) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', '%' . $term . '%');
            }
        });
    }

    /**
     * تحقق من قيمة ضمن مجموعة (يبني قاعدة Rule مباشرة).
     *
     * @param  array<int, string>  $allowed
     * @return array<int, mixed>
     */
    protected function validateChoice(Request $request, string $field, array $allowed, bool $required = true): array
    {
        $rules = [$required ? 'required' : 'nullable', Rule::in($allowed)];

        $data = $request->validate([$field => $rules]);

        return $data[$field] ?? [];
    }
}
