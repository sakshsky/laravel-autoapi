<?php

namespace Sakshamapp\AutoApi\Traits;

/**
 * Optional model-level trait to define AutoApi configuration directly
 * on the model, keeping concerns co-located.
 *
 * Usage:
 *
 *   class Post extends Model
 *   {
 *       use HasAutoApi;
 *
 *       public static array $autoApi = [
 *           'only'       => ['index', 'show'],
 *           'auth'       => true,
 *           'searchable' => ['title', 'body'],
 *           'scopes'     => ['published'],
 *           'with'       => ['author', 'tags'],
 *           'throttle'   => '30,1',
 *           'policy'     => true,
 *       ];
 *   }
 *
 *   // Then register without per-model options:
 *   AutoApi::register([Post::class]);
 *   // The $autoApi static property is automatically merged.
 */
trait HasAutoApi
{
    public static function autoApiOptions(): array
    {
        return static::$autoApi ?? [];
    }
}
