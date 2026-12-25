<?php

namespace Pages;

use App\Auth\RateLimiter;
use App\Http\Access;
use App\Http\Attributes\Get;
use App\Http\Attributes\Post;
use App\Http\Attributes\Requires;
use App\Http\Controller;
use App\Http\Response;

#[Requires(Access::Guest)]
class login extends Controller
{
    public function __construct(private readonly RateLimiter $limiter) {}

    #[Get('/')]
    public function form()
    {
        return response()->view('login', [
            'configured' => password()->isSet(),
            'redirect' => Response::safePath(request()->query('redirect') ?? request()->string('redirect')),
        ], error()->any() ? 422 : 200);
    }

    #[Post('/')]
    public function login()
    {
        $wait = $this->limiter->blockedFor(request()->ip());
        if ($wait > 0) {
            error()->add('password', 'Zu viele Versuche. Bitte in ' . (int) ceil($wait / 60) . ' min erneut versuchen.');
            return $this->form();
        }
        $password = request()->post('password');
        if (!is_string($password) || !password()->attempt($password)) {
            $this->limiter->hit(request()->ip());
            error()->add('password', 'Das Passwort ist falsch.');
            return $this->form();
        }
        $this->limiter->clear(request()->ip());
        return response()->redirect(Response::safePath(request()->string('redirect')));
    }
}
