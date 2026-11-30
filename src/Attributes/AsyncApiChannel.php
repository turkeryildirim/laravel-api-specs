<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Declares an AsyncAPI channel and operation on a class or method.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class AsyncApiChannel
{
    /**
     * @param 'send'|'receive' $action
     */
    public function __construct(
        public string $address,
        public string $action = 'send',
        public ?string $description = null,
        public ?string $messageSchema = null,
    ) {
    }
}
