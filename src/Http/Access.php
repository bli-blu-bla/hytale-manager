<?php

namespace App\Http;

/** Who may call a page or one of its methods, see #[Requires]. */
enum Access
{
    /** Only visitors who are not signed in (login). */
    case Guest;
    /** Signed in. The default. */
    case User;
}
