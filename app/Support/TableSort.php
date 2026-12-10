<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

/**
 * Sắp xếp bảng phía server theo quy tắc design system: `?sort=<khoá>&dir=asc|desc`.
 * Controller khai báo whitelist `khoá => cột SQL | Closure(query, dir)`; khoá lạ bị bỏ qua (không bao giờ đưa
 * giá trị người dùng thẳng vào orderBy). Luôn thêm khoá phụ ổn định để thứ tự không nhảy giữa các trang.
 *
 * Dùng cùng component <x-th-sort column="khoá" label="Tên" /> ở view (component đọc kết quả qua request attributes).
 */
class TableSort
{
    /**
     * @param  EloquentBuilder|QueryBuilder  $query
     * @param  array<string, string|Closure>  $columns  khoá sort → tên cột (nên có tiền tố bảng khi có join) hoặc Closure(query, 'asc'|'desc')
     * @param  string|null  $default  khoá mặc định khi không có sort hợp lệ; null = giữ nguyên thứ tự sẵn có của query
     * @return array{0: string|null, 1: string} [khoá đang áp dụng, chiều]
     */
    public static function apply($query, Request $request, array $columns, ?string $default = null, string $defaultDir = 'asc', ?string $tieBreaker = null): array
    {
        $requested = $request->query('sort');
        $valid = is_string($requested) && array_key_exists($requested, $columns);
        $key = $valid ? $requested : $default;
        $dir = $valid
            ? (strtolower((string) $request->query('dir')) === 'desc' ? 'desc' : 'asc')
            : (strtolower($defaultDir) === 'desc' ? 'desc' : 'asc');

        if ($key !== null && isset($columns[$key])) {
            if ($valid) {
                $query->reorder();
            }
            $column = $columns[$key];
            $column instanceof Closure ? $column($query, $dir) : $query->orderBy($column, $dir);

            if ($tieBreaker === null && $query instanceof EloquentBuilder) {
                $tieBreaker = $query->getModel()->getQualifiedKeyName();
            }
            if ($tieBreaker !== null && $tieBreaker !== ($columns[$key] ?? null)) {
                $query->orderBy($tieBreaker, 'asc');
            }
        }

        $request->attributes->set('table_sort', ['sort' => $key, 'dir' => $dir]);

        return [$key, $dir];
    }
}
