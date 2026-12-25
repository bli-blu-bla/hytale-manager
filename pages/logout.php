<?php

namespace Pages;

use App\Http\Attributes\Post;
use App\Http\Controller;

class logout extends Controller
{
    #[Post('/')]
    public function logout()
    {
        session()->invalidate();
        return response()->redirect('/login');
    }
}
