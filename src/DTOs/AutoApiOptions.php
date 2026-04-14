<?php

namespace Sakshamapp\AutoApi\DTOs;

use Sakshamapp\AutoApi\Exceptions\InvalidOptionsException;

/**
 * Strongly-typed, immutable value object for per-model AutoApi configuration.
 */
class AutoApiOptions
{
    public function __construct(
        public readonly ?string     $as            = null,
        public readonly string      $prefix        = 'api',
        public readonly ?string     $version       = null,
        public readonly array       $middleware    = ['api'],
        public readonly bool|string $auth          = false,
        public readonly bool|string $throttle      = false,
        public readonly array       $only          = ['index', 'show', 'store', 'update', 'destroy'],
        public readonly array       $except        = [],
        public readonly array       $scopes        = [],
        public readonly array       $with          = [],
        public readonly int         $maxIncludeDepth = 3,
        public readonly array       $hidden        = [],
        public readonly array       $searchable    = [],
        public readonly array       $filterable    = [],
        public readonly array       $sortable      = [],
        public readonly array       $rules         = [],
        public readonly bool        $policy        = false,
        public readonly bool        $softDeletes   = true,
        public readonly bool        $transactions  = true,
        public readonly ?string     $resource      = null,
        public readonly bool|int    $cache         = false,
    ) {}

    public static function fromArray(array $options): static
    {
        // Validate throttle format
        if (isset($options['throttle']) && $options['throttle'] !== false) {
            if (!preg_match('/^\d+,\d+$/', (string) $options['throttle'])
                && !is_string($options['throttle'])) {
                throw new InvalidOptionsException(
                    'Invalid throttle format. Use "max_requests,decay_minutes" e.g. "60,1".'
                );
            }
        }

        // Validate 'as' doesn't have path separators
        if (isset($options['as']) && preg_match('/[\/\\\\ ]/', $options['as'])) {
            throw new InvalidOptionsException(
                'The "as" option cannot contain slashes or spaces. Got: "' . $options['as'] . '".'
            );
        }

        return new static(
            as:             $options['as']             ?? null,
            prefix:         $options['prefix']         ?? config('autoapi.prefix', 'api'),
            version:        $options['version']        ?? config('autoapi.version'),
            middleware:     $options['middleware']     ?? config('autoapi.middleware', ['api']),
            auth:           $options['auth']           ?? config('autoapi.auth', false),
            throttle:       $options['throttle']       ?? config('autoapi.throttle', false),
            only:           $options['only']           ?? ['index', 'show', 'store', 'update', 'destroy'],
            except:         $options['except']         ?? [],
            scopes:         $options['scopes']         ?? [],
            with:           $options['with']           ?? config('autoapi.with', []),
            maxIncludeDepth:$options['maxIncludeDepth'] ?? config('autoapi.max_include_depth', 3),
            hidden:         $options['hidden']         ?? config('autoapi.hidden', []),
            searchable:     $options['searchable']     ?? config('autoapi.searchable', []),
            filterable:     $options['filterable']     ?? config('autoapi.filterable', []),
            sortable:       $options['sortable']       ?? config('autoapi.sortable', []),
            rules:          $options['rules']          ?? [],
            policy:         $options['policy']         ?? false,
            softDeletes:    $options['softDeletes']    ?? true,
            transactions:   $options['transactions']   ?? config('autoapi.transactions', true),
            resource:       $options['resource']       ?? null,
            cache:          $options['cache']          ?? config('autoapi.cache', false),
        );
    }

    public function toArray(): array
    {
        return [
            'as'             => $this->as,
            'prefix'         => $this->prefix,
            'version'        => $this->version,
            'middleware'     => $this->middleware,
            'auth'           => $this->auth,
            'throttle'       => $this->throttle,
            'only'           => $this->only,
            'except'         => $this->except,
            'scopes'         => $this->scopes,
            'with'           => $this->with,
            'maxIncludeDepth'=> $this->maxIncludeDepth,
            'hidden'         => $this->hidden,
            'searchable'     => $this->searchable,
            'filterable'     => $this->filterable,
            'sortable'       => $this->sortable,
            'rules'          => $this->rules,
            'policy'         => $this->policy,
            'softDeletes'    => $this->softDeletes,
            'transactions'   => $this->transactions,
            'resource'       => $this->resource,
            'cache'          => $this->cache,
        ];
    }

    public function activeActions(): array
    {
        return array_values(array_diff($this->only, $this->except));
    }
}
