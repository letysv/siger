<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

class WindowedPaginator
{
    private const TOTAL_ALIAS = 'window_total';

    /**
     * @param  Builder<Model>  $query
     */
    public static function paginate(Builder $query, int $perPage, string $pageName = 'page'): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage($pageName);
        $query = clone $query;
        $countQuery = clone $query;
        if ($query->getQuery()->columns === null) {
            $query->select($query->getModel()->qualifyColumn('*'));
        }

        $items = $query
            ->selectRaw('COUNT(*) OVER() AS '.self::TOTAL_ALIAS)
            ->forPage($page, $perPage)
            ->get();

        $first = $items->first();
        $total = $first === null
            ? ($page > 1 ? $countQuery->toBase()->getCountForPagination() : 0)
            : (int) $first->getAttribute(self::TOTAL_ALIAS);

        $items->each(static function (Model $model): void {
            unset($model[self::TOTAL_ALIAS]);
        });

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => $pageName,
            ],
        );
    }
}
