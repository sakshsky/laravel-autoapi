<?php

namespace Sakshamapp\AutoApi\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Sakshamapp\AutoApi\AutoApiManager register(array|string $models, array $options = [])
 * @method static array registeredModels()
 *
 * @see \Sakshamapp\AutoApi\AutoApiManager
 */
class AutoApi extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'autoapi';
    }
}
