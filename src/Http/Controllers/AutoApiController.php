<?php

namespace Sakshamapp\AutoApi\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Sakshamapp\AutoApi\DTOs\AutoApiOptions;
use Sakshamapp\AutoApi\Events\AutoApiCreating;
use Sakshamapp\AutoApi\Events\AutoApiCreated;
use Sakshamapp\AutoApi\Events\AutoApiUpdating;
use Sakshamapp\AutoApi\Events\AutoApiUpdated;
use Sakshamapp\AutoApi\Events\AutoApiDeleting;
use Sakshamapp\AutoApi\Events\AutoApiDeleted;
use Sakshamapp\AutoApi\Filters\QueryFilter;
use Sakshamapp\AutoApi\Traits\BuildsApiResponse;

class AutoApiController extends Controller
{
    use BuildsApiResponse;

    // ----------------------------------------------------------------
    // INDEX  GET /resource
    // ----------------------------------------------------------------
    public function index(Request $request): JsonResponse
    {
        [$modelClass, $opts] = $this->resolveContext($request);

        $this->authorizeAction('viewAny', new $modelClass, $opts);

        $perPage = max(
            1,
            min(
                (int) $request->get('per_page', config('autoapi.per_page', 15)),
                (int) config('autoapi.max_per_page', 100)
            )
        );

        // Cache support
        if ($opts->cache !== false) {
            $cacheKey = $this->buildCacheKey($modelClass, $request);
            $ttl      = is_int($opts->cache) ? $opts->cache : 300;

            $results = Cache::remember($cacheKey, $ttl, function () use ($modelClass, $request, $opts, $perPage) {
                return $this->buildIndexQuery($modelClass, $request, $opts)->paginate($perPage);
            });
        } else {
            $results = $this->buildIndexQuery($modelClass, $request, $opts)->paginate($perPage);
        }

        $fields = $this->resolveFields($request, $opts);
        $results->getCollection()->transform(fn ($item) => $this->formatItem($item, $fields, $opts));

        if ($opts->resource) {
            $resourceClass = $opts->resource;
            return response()->json($resourceClass::collection($results));
        }

        return $this->paginatedResponse($results);
    }

    protected function buildIndexQuery(string $modelClass, Request $request, AutoApiOptions $opts)
    {
        $query = $modelClass::query();
        $this->applyScopes($query, $opts);
        $this->applySoftDeleteFilter($query, $request, $modelClass, $opts);
        $this->applyIncludes($query, $request, $opts);
        (new QueryFilter($request, $opts->toArray()))->apply($query);
        return $query;
    }

    // ----------------------------------------------------------------
    // SHOW  GET /resource/{id}
    // ----------------------------------------------------------------
    public function show(Request $request, int|string $id): JsonResponse
    {
        [$modelClass, $opts] = $this->resolveContext($request);

        $query = $modelClass::query();
        $this->applyScopes($query, $opts);
        $this->applySoftDeleteFilter($query, $request, $modelClass, $opts);
        $this->applyIncludes($query, $request, $opts);

        $item = $query->findOrFail($id);
        $this->authorizeAction('view', $item, $opts);

        $fields = $this->resolveFields($request, $opts);

        if ($opts->resource) {
            $resourceClass = $opts->resource;
            return response()->json((new $resourceClass($item))->resolve());
        }

        return $this->successResponse($this->formatItem($item, $fields, $opts));
    }

    // ----------------------------------------------------------------
    // STORE  POST /resource
    // ----------------------------------------------------------------
    public function store(Request $request): JsonResponse
    {
        [$modelClass, $opts] = $this->resolveContext($request);

        $this->authorizeAction('create', new $modelClass, $opts);

        // Hook: allows request modification before validation
        $request = $this->beforeValidation($request, 'store', $modelClass, $opts);

        $fillable  = (new $modelClass)->getFillable();
        $rules     = $this->resolveRules($opts, 'store', $fillable, false);
        $validated = $request->validate($rules);
        $payload   = $this->stripHidden($validated, $opts);

        // Hook: payload modification after validation
        $payload = $this->beforeStore($request, $modelClass, $payload, $opts);

        $item = $this->runInTransaction($opts, function () use ($modelClass, $payload, $opts) {
            event(new AutoApiCreating($modelClass, 0, $payload, $opts->toArray()));

            $item = $modelClass::create($payload);

            event(new AutoApiCreated($modelClass, $item->getKey(), $item->toArray(), $opts->toArray()));

            return $item;
        });

        // Bust cache for this model
        $this->bustCache($modelClass);

        $item = $this->afterStore($item, $opts);

        return $this->successResponse($this->filterHidden($item, $opts), 201);
    }

    // ----------------------------------------------------------------
    // UPDATE  PUT/PATCH /resource/{id}
    // ----------------------------------------------------------------
    public function update(Request $request, int|string $id): JsonResponse
    {
        [$modelClass, $opts] = $this->resolveContext($request);

        $item = $modelClass::findOrFail($id);
        $this->authorizeAction('update', $item, $opts);

        $request   = $this->beforeValidation($request, 'update', $modelClass, $opts);
        $fillable  = $item->getFillable();
        $rules     = $this->resolveRules($opts, 'update', $fillable, true);
        $validated = $request->validate($rules);
        $payload   = $this->stripHidden($validated, $opts);

        $payload = $this->beforeUpdate($request, $item, $payload, $opts);

        $item = $this->runInTransaction($opts, function () use ($item, $payload, $modelClass, $opts) {
            event(new AutoApiUpdating($modelClass, $item->getKey(), $item->toArray(), $opts->toArray()));

            $item->update($payload);
            $fresh = $item->fresh();

            event(new AutoApiUpdated($modelClass, $fresh->getKey(), $fresh->toArray(), $opts->toArray()));

            return $fresh;
        });

        $this->bustCache($modelClass);
        $item = $this->afterUpdate($item, $opts);

        return $this->successResponse($this->filterHidden($item, $opts));
    }

    // ----------------------------------------------------------------
    // DESTROY  DELETE /resource/{id}
    // ----------------------------------------------------------------
    public function destroy(Request $request, int|string $id): JsonResponse
    {
        [$modelClass, $opts] = $this->resolveContext($request);

        $softDeletesEnabled = $this->modelUsesSoftDeletes($modelClass);

        $query = $modelClass::query();
        if ($softDeletesEnabled) $query->withTrashed();

        $item = $query->findOrFail($id);
        $this->authorizeAction('delete', $item, $opts);

        $force = filter_var($request->get('force', false), FILTER_VALIDATE_BOOLEAN);

        $result = $this->runInTransaction($opts, function () use ($item, $force, $softDeletesEnabled, $modelClass, $opts) {
            event(new AutoApiDeleting($modelClass, $item->getKey(), $item->toArray(), $opts->toArray()));

            if ($force && $softDeletesEnabled) {
                $item->forceDelete();
                $message      = 'Resource permanently deleted.';
                $softDeleted  = false;
                $forceDeleted = true;
            } else {
                $item->delete();
                $message      = 'Resource deleted successfully.';
                $softDeleted  = $softDeletesEnabled;
                $forceDeleted = false;
            }

            event(new AutoApiDeleted($modelClass, $item->getKey(), $item->toArray(), $opts->toArray()));

            return compact('message', 'softDeleted', 'forceDeleted');
        });

        $this->bustCache($modelClass);

        return $this->successResponse([
            'message'       => $result['message'],
            'soft_deleted'  => $result['softDeleted'],
            'force_deleted' => $result['forceDeleted'],
        ]);
    }

    // ----------------------------------------------------------------
    // Transactions
    // ----------------------------------------------------------------

    protected function runInTransaction(AutoApiOptions $opts, callable $callback): mixed
    {
        if ($opts->transactions) {
            return DB::transaction($callback);
        }

        return $callback();
    }

    // ----------------------------------------------------------------
    // Cache
    // ----------------------------------------------------------------

    protected function buildCacheKey(string $modelClass, Request $request): string
    {
        $params = $request->query();
        ksort($params);
        return 'autoapi:' . md5($modelClass . serialize($params));
    }

    protected function bustCache(string $modelClass): void
    {
        // Uses cache tags if supported (Redis/Memcached), otherwise skips gracefully
        try {
            Cache::tags(['autoapi', $modelClass])->flush();
        } catch (\BadMethodCallException) {
            // Driver doesn't support tags — no-op
        }
    }

    // ----------------------------------------------------------------
    // Soft Deletes
    // ----------------------------------------------------------------

    protected function applySoftDeleteFilter($query, Request $request, string $modelClass, AutoApiOptions $opts): void
    {
        if (!$opts->softDeletes) return;
        if (!$this->modelUsesSoftDeletes($modelClass)) return;

        match ($request->get('trashed')) {
            'only'  => $query->onlyTrashed(),
            'with'  => $query->withTrashed(),
            default => null,
        };
    }

    protected function modelUsesSoftDeletes(string $modelClass): bool
    {
        return in_array(
            \Illuminate\Database\Eloquent\SoftDeletes::class,
            class_uses_recursive($modelClass)
        );
    }

    // ----------------------------------------------------------------
    // Scopes
    // ----------------------------------------------------------------

    protected function applyScopes($query, AutoApiOptions $opts): void
    {
        foreach ($opts->scopes as $scope) {
            if (!method_exists($query->getModel(), 'scope' . ucfirst($scope))) {
                throw new \InvalidArgumentException(
                    "Scope [{$scope}] does not exist on " . get_class($query->getModel()) . ". " .
                    "Define scope" . ucfirst($scope) . "() on the model."
                );
            }
            $query->$scope();
        }
    }

    // ----------------------------------------------------------------
    // Includes — depth-limited
    // ----------------------------------------------------------------

    protected function applyIncludes($query, Request $request, AutoApiOptions $opts): void
    {
        $raw = array_filter(explode(',', (string) $request->get('include', '')));
        if (empty($raw)) return;

        $allowed   = $opts->with;
        $maxDepth  = $opts->maxIncludeDepth;

        // Limit include depth — e.g. "posts.comments.author" = depth 3
        $raw = array_filter($raw, fn ($rel) => substr_count($rel, '.') < $maxDepth);

        $toLoad = empty($allowed) ? $raw : array_intersect($raw, $allowed);

        if (!empty($toLoad)) {
            $query->with(array_values($toLoad));
        }
    }

    // ----------------------------------------------------------------
    // Field resolution
    // ----------------------------------------------------------------

    protected function resolveFields(Request $request, AutoApiOptions $opts): array
    {
        $requested = array_filter(explode(',', (string) $request->get('fields', '')));
        if (empty($requested)) return [];
        return $this->removeHiddenKeys($requested, $opts);
    }

    // ----------------------------------------------------------------
    // Response formatting
    // ----------------------------------------------------------------

    protected function formatItem(mixed $item, array $fields, AutoApiOptions $opts): array
    {
        return $fields
            ? $this->filterHidden(is_array($item) ? $item : $item->only($fields), $opts)
            : $this->filterHidden($item, $opts);
    }

    protected function filterHidden(mixed $item, AutoApiOptions $opts): array
    {
        $data = is_array($item) ? $item : $item->toArray();
        return array_diff_key($data, array_flip($this->hiddenFields($opts)));
    }

    protected function stripHidden(array $data, AutoApiOptions $opts): array
    {
        return array_diff_key($data, array_flip($this->hiddenFields($opts)));
    }

    protected function removeHiddenKeys(array $keys, AutoApiOptions $opts): array
    {
        return array_values(array_diff($keys, $this->hiddenFields($opts)));
    }

    protected function hiddenFields(AutoApiOptions $opts): array
    {
        return !empty($opts->hidden)
            ? $opts->hidden
            : config('autoapi.hidden', [
                'password', 'remember_token',
                'two_factor_secret', 'two_factor_recovery_codes',
            ]);
    }

    // ----------------------------------------------------------------
    // Validation rules
    // ----------------------------------------------------------------

    protected function resolveRules(AutoApiOptions $opts, string $action, array $fillable, bool $patch): array
    {
        if (empty($opts->rules)) {
            return $this->autoRules($fillable, $patch);
        }

        if (isset($opts->rules['store']) || isset($opts->rules['update'])) {
            return $opts->rules[$action] ?? $this->autoRules($fillable, $patch);
        }

        return $opts->rules;
    }

    protected function autoRules(array $fillable, bool $patch = false): array
    {
        $rules = [];
        foreach ($fillable as $field) {
            $rules[$field] = $patch ? 'sometimes|nullable' : 'nullable';
        }
        return $rules;
    }

    // ----------------------------------------------------------------
    // Authorization
    // ----------------------------------------------------------------

    protected function authorizeAction(string $ability, mixed $model, AutoApiOptions $opts): void
    {
        if (!$opts->policy) return;
        if (!auth()->check()) return;

        app(\Illuminate\Auth\Access\Gate::class)->authorize($ability, $model);
    }

    // ----------------------------------------------------------------
    // Lifecycle hooks — override in your own controller
    // ----------------------------------------------------------------

    /**
     * Called BEFORE validation — modify the request (e.g. inject user_id).
     */
    protected function beforeValidation(Request $request, string $action, string $modelClass, AutoApiOptions $opts): Request
    {
        return $request;
    }

    /**
     * Called after validation, before create — modify payload.
     */
    protected function beforeStore(Request $request, string $modelClass, array $payload, AutoApiOptions $opts): array
    {
        return $payload;
    }

    /**
     * Called after create — modify or log the created item.
     */
    protected function afterStore(mixed $item, AutoApiOptions $opts): mixed
    {
        return $item;
    }

    /**
     * Called after validation, before update — modify payload.
     */
    protected function beforeUpdate(Request $request, mixed $item, array $payload, AutoApiOptions $opts): array
    {
        return $payload;
    }

    /**
     * Called after update — modify or log the updated item.
     */
    protected function afterUpdate(mixed $item, AutoApiOptions $opts): mixed
    {
        return $item;
    }

    // ----------------------------------------------------------------
    // Context
    // ----------------------------------------------------------------

    protected function resolveContext(Request $request): array
    {
        $autoapi = $request->route()->defaults['autoapi'] ?? [];
        $opts    = AutoApiOptions::fromArray($autoapi['options'] ?? []);
        return [$autoapi['model'], $opts];
    }
}
