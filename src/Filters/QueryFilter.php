<?php

namespace Sakshamapp\AutoApi\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class QueryFilter
{
    public function __construct(
        protected Request $request,
        protected array   $options = []
    ) {}

    public function apply(Builder $query): void
    {
        $this->applySearch($query);
        $this->applyFilters($query);
        $this->applySort($query);
    }

    // ----------------------------------------------------------------
    // Search  ?search=john
    // FIX: Scout search now respects searchable whitelist.
    // ----------------------------------------------------------------
    protected function applySearch(Builder $query): void
    {
        $term = trim((string) $this->request->get('search', ''));
        if ($term === '') return;

        $model      = $query->getModel();
        $searchable = $this->options['searchable'] ?? [];

        // Scout integration — if model uses Searchable trait
        if (in_array(\Laravel\Scout\Searchable::class, class_uses_recursive($model::class))) {
            $scoutQuery = $model::search($term);

            // FIX: respect searchable whitelist for Scout
            // Scout doesn't natively support field restriction, but we can filter
            // results post-search using a within() constraint or whereIn on IDs.
            if (!empty($searchable)) {
                // Get all Scout IDs then apply an additional LIKE filter on allowed columns
                $ids = $scoutQuery->keys();
                $table = $model->getTable();

                $query->whereIn($model->getQualifiedKeyName(), $ids)
                      ->where(function (Builder $q) use ($term, $searchable, $table) {
                          foreach ($searchable as $field) {
                              $q->orWhere("{$table}.{$field}", 'LIKE', "%{$term}%");
                          }
                      });
            } else {
                $ids = $scoutQuery->keys();
                $query->whereIn($model->getQualifiedKeyName(), $ids);
            }

            return;
        }

        // Standard LIKE search
        if (empty($searchable)) {
            $searchable = $model->getFillable();
        }

        if (empty($searchable)) return;

        $table = $model->getTable();

        $query->where(function (Builder $q) use ($term, $searchable, $table) {
            foreach ($searchable as $field) {
                $q->orWhere("{$table}.{$field}", 'LIKE', "%{$term}%");
            }
        });
    }

    // ----------------------------------------------------------------
    // Filters  ?filter[status]=active&filter[role]=admin,editor
    // ----------------------------------------------------------------
    protected function applyFilters(Builder $query): void
    {
        $filters = $this->request->get('filter', []);
        if (!is_array($filters) || empty($filters)) return;

        $allowed   = $this->options['filterable'] ?? [];
        $fillable  = $query->getModel()->getFillable();
        $whitelist = empty($allowed) ? $fillable : $allowed;
        $table     = $query->getModel()->getTable();

        foreach ($filters as $column => $value) {
            if (!in_array($column, $whitelist)) continue;

            $value = (string) $value;

            if (str_contains($value, ',')) {
                $query->whereIn("{$table}.{$column}", explode(',', $value));
            } else {
                $query->where("{$table}.{$column}", $value);
            }
        }
    }

    // ----------------------------------------------------------------
    // Sorting  ?sort=name  or  ?sort=-created_at
    // Table-prefixed to prevent ambiguous column errors.
    // ----------------------------------------------------------------
    protected function applySort(Builder $query): void
    {
        $sort = trim((string) $this->request->get('sort', config('autoapi.default_sort', 'id')));
        if ($sort === '') return;

        $direction = 'asc';
        if (str_starts_with($sort, '-')) {
            $direction = 'desc';
            $sort      = ltrim($sort, '-');
        }

        $sortable  = $this->options['sortable'] ?? [];
        $fillable  = $query->getModel()->getFillable();
        $whitelist = empty($sortable)
            ? array_merge(['id', 'created_at', 'updated_at'], $fillable)
            : $sortable;

        if (!in_array($sort, $whitelist)) return;

        $table = $query->getModel()->getTable();
        $query->orderBy("{$table}.{$sort}", $direction);
    }
}
