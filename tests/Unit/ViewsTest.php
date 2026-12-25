<?php

namespace Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

class ViewsTest extends TestCase
{
    /** Blade only notices unbalanced directives when a page is opened. */
    public function testEveryTemplateCompilesToValidPhp(): void
    {
        $compiler = view()->compiler();
        foreach (new Filesystem()->allFiles(root('resources', 'views')) as $file) {
            try {
                token_get_all($compiler->compileString($file->getContents()), TOKEN_PARSE);
                $this->addToAssertionCount(1);
            } catch (\ParseError $e) {
                self::fail($file->getRelativePathname() . ': ' . $e->getMessage());
            }
        }
    }
}
