<?php

namespace App\View;

use Illuminate\Container\Container;
use Illuminate\Contracts\View\Factory as FactoryContract;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Engines\PhpEngine;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;

/**
 * Blade without Laravel. Templates live in resources/views, anonymous
 * components in resources/views/components (<x-ui.button> is
 * components/ui/button.blade.php). Compiled templates go to var/view_cache.
 *
 * Blade's component machinery looks things up through Illuminate's global
 * container, so a minimal one is set up here holding just the view factory.
 */
class View
{
    private Factory $factory;
    private BladeCompiler $compiler;

    public function __construct()
    {
        $container = Container::getInstance();
        $files = new Filesystem();

        $this->compiler = new BladeCompiler($files, root('var', 'view_cache'), shouldCache: !config('app.debug'));

        $resolver = new EngineResolver();
        $resolver->register('blade', fn() => new CompilerEngine($this->compiler, $files));
        $resolver->register('php', fn() => new PhpEngine($files));

        $this->factory = new Factory($resolver, new FileViewFinder($files, [root('resources', 'views')]), new Dispatcher($container));
        $this->factory->setContainer($container);

        $container->instance(FactoryContract::class, $this->factory);
        $container->instance('view', $this->factory);
        $container->instance('blade.compiler', $this->compiler);

        // Before trying anonymous components, Blade guesses a class-based one
        // under the Laravel app namespace (App\View\Components\…). Without a
        // Laravel application this stand-in answers the namespace question.
        $container->instance(\Illuminate\Contracts\Foundation\Application::class, new class {
            public function getNamespace(): string
            {
                return 'App\\';
            }
        });

        // Needs the factory in the container, hence after the bindings.
        $this->compiler->anonymousComponentPath(root('resources', 'views', 'components'));

        $this->registerDirectives();
    }

    public function render(string $view, array $data = []): string
    {
        $errors = new ViewErrorBag();
        $errors->put('default', error()->bag());

        // Shared rather than passed, so components (which get their own scope) see it too.
        $this->factory->share('errors', $errors);

        return $this->factory->make($view, $data)->render();
    }

    public function exists(string $view): bool
    {
        return $this->factory->exists($view);
    }

    /** Makes $key available in every template. */
    public function share(string $key, mixed $value): void
    {
        $this->factory->share($key, $value);
    }

    public function compiler(): BladeCompiler
    {
        return $this->compiler;
    }

    private function registerDirectives(): void
    {
        // @vite('resources/js/app.js') - script and stylesheet tags from the Vite manifest
        $this->compiler->directive('vite', fn($expression) => "<?php echo \\App\\View\\Vite::tags($expression); ?>");
    }
}
