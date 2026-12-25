<?php

namespace Pages;

use App\Http\Attributes\Get;
use App\Http\Controller;

class index extends Controller
{
    #[Get('/')]
    public function show()
    {
        return view()->render('overview');
    }
}
