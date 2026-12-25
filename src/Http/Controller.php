<?php

namespace App\Http;

use App\Exceptions\HttpException;
use App\Exceptions\MethodNotAllowedHttpException;
use App\Exceptions\NotFoundHttpException;
use App\Exceptions\TokenMismatchException;
use App\Http\Attributes\Requires;
use App\Http\Attributes\Route;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

use function FastRoute\simpleDispatcher;

/**
 * Base class of every file in pages/. public/index.php picks the page from
 * the first URL segment and hands the rest to handle(), which acts as the
 * page's sub-router: methods carrying #[Get]/#[Post] are matched against it.
 *
 *     /console/lines  →  pages/console.php  →  #[Get('/lines')] lines()
 *
 * Before a method runs, handle() checks the sign-in (#[Requires]) and, for
 * anything but GET/HEAD, the CSRF token.
 */
abstract class Controller
{
    public function handle(string $route): void
    {
        $match = $this->dispatcher()->dispatch(request()->isGet() ? 'GET' : request()->method(), rtrim('/' . ltrim($route, '/'), '/') ?: '/');

        $result = match ($match[0]) {
            Dispatcher::NOT_FOUND => throw new NotFoundHttpException(),
            Dispatcher::METHOD_NOT_ALLOWED => throw new MethodNotAllowedHttpException(headers: ['Allow' => implode(', ', $match[1])]),
            default => $this->call($match[1], $match[2]),
        };

        response()->from($result)->send();
    }

    private function call(string $method, array $params): mixed
    {
        if ($redirect = $this->authorize(new ReflectionMethod($this, $method))) {
            return $redirect;
        }
        if (!request()->isGet()) {
            $token = request()->post('_token') ?? request()->header('X-CSRF-TOKEN');
            if (!is_string($token) || !hash_equals(session()->token(), $token)) {
                throw new TokenMismatchException();
            }
        }
        return $this->$method(...$params);
    }

    /** Returns a redirect when the visitor has to go somewhere else first. */
    private function authorize(ReflectionMethod $method): ?Response
    {
        $access = (self::requires($method) ?? self::requires(new ReflectionClass($this)))?->access ?? Access::User;
        $signedIn = password()->signedIn();

        if ($access === Access::Guest) {
            return $signedIn ? response()->redirect('/') : null;
        }
        if ($signedIn) {
            return null;
        }
        if (request()->wantsJson()) {
            throw new HttpException(401, 'Nicht angemeldet');
        }
        return response()->redirect('/login' . (request()->isGet() ? '?redirect=' . rawurlencode(request()->fullPath()) : ''));
    }

    private function dispatcher(): Dispatcher
    {
        return simpleDispatcher(function (RouteCollector $routes) {
            foreach ((new ReflectionClass($this))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    $route = $attribute->newInstance();
                    $routes->addRoute($route->method, rtrim($route->path, '/') ?: '/', $method->getName());
                }
            }
        });
    }

    private static function requires(ReflectionMethod|ReflectionClass $target): ?Requires
    {
        return ($target->getAttributes(Requires::class)[0] ?? null)?->newInstance();
    }
}
