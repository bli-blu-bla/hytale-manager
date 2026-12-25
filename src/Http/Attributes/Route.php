<?php

namespace App\Http\Attributes;

use Attribute;

/**
 * Binds a controller method to a sub-route of its page:
 *
 *     #[Route('GET', '/{id:\d+}')]   // on pages/users.php → GET /users/4
 *
 * Paths use nikic/fast-route syntax and are relative to the page.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Route
{
    public function __construct(
        public string $method,
        public string $path = '/',
    ) {}
}
