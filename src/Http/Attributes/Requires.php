<?php

namespace App\Http\Attributes;

use App\Http\Access;
use Attribute;

/**
 * Access rule for a whole page (on the class) or one method (overrides the
 * class). Without it a page requires a logged-in user.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Requires
{
    public function __construct(public Access $access) {}
}
