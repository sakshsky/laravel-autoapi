<?php

namespace Sakshamapp\AutoApi\Events;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired during the AutoApiDeleting lifecycle stage.
 * Queue-safe: uses model class + ID + attributes instead of Model instance.
 */
class AutoApiDeleting
{
    use Dispatchable, SerializesModels;

    public function __construct(
        /** Fully-qualified model class, e.g. App\Models\User */
        public readonly string     $modelClass,

        /** Primary key value of the affected record */
        public readonly int|string $modelId,

        /** Model attributes at the time of the event */
        public readonly array      $attributes,

        /** AutoApi options that were active */
        public readonly array      $options = [],
    ) {}
}
