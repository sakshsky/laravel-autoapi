# Changelog

## [1.3.0] - 2026-04-14

### Fixed
- **Event serialization** — Events no longer hold a `Model` instance. Now carry `modelClass`, `modelId`, `attributes` — fully queue-safe with `SerializesModels`
- **Scout search ignored searchable whitelist** — Now applies a secondary column filter when `searchable` is specified alongside Scout
- **Missing options validation** — `AutoApiOptions::fromArray()` now validates throttle format and `as` value; throws `InvalidOptionsException` on bad input

### Added
- **Database transactions** — `store`, `update`, `destroy` wrapped in `DB::transaction()` by default. If an event listener throws, the DB write rolls back. Configurable via `'transactions' => false`
- **Response caching** — `'cache' => 3600` caches index/show responses. Cache auto-busted on write. Uses cache tags (Redis/Memcached) or gracefully degrades
- **Include depth limiting** — `?include=a.b.c.d` (depth > `max_include_depth`) is silently dropped, preventing N+1 attacks. Configurable via `'maxIncludeDepth' => 3`
- **`beforeValidation` hook** — runs before validation so you can inject fields (e.g. `user_id`) into the request before rules apply
- **`php artisan autoapi:docs`** — generates a full OpenAPI 3.0 YAML/JSON spec from all registered models. Supports `--output` and `--format` options
- **`InvalidOptionsException`** — new specific exception class for DTO validation errors

## [1.2.0] - 2026-04-14
- viewAny policy check on index()
- Scope failure throws clearly
- Soft delete filtering: ?trashed=only|with
- Force delete: ?force=true
- AutoApiOptions DTO
- Lifecycle hooks: beforeStore, afterStore, beforeUpdate, afterUpdate
- 6 CRUD lifecycle events
- Laravel Scout integration
- Custom API Resource support

## [1.1.0] - 2026-04-14
- Route name collision fix
- Table-prefixed ORDER BY
- Hidden fields stripped from ?fields=
- Negative per_page floored at 1
- ListCommand fixed
- Mass assignment guard
- Duplicate registration guard
- API Versioning, Rate Limiting, Scopes, Policies, Split rules

## [1.0.0] - 2026-04-13
- Initial release
