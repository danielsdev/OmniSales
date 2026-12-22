<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ArchitectureTest extends TestCase
{
    public function testCoreDoesNotImportFrameworksOrAdapters(): void
    {
        $violations = [];
        $source = dirname(__DIR__, 2).'/src/';
        foreach (['Sales/Domain', 'Sales/Application', 'Analytics/Application'] as $layer) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.$layer));
            foreach ($files as $file) {
                if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                foreach (PhpToken::tokenize((string) file_get_contents($file->getPathname())) as $token) {
                    if (!$token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                        continue;
                    }
                    $name = ltrim($token->text, '\\');
                    if (!$this->allowed($layer, $name)) {
                        $violations[] = $file->getBasename().' imports '.$name;
                    }
                }
            }
        }

        self::assertSame([], $violations);
    }

    private function allowed(string $layer, string $name): bool
    {
        $name .= '\\';
        if (str_starts_with($name, 'App\\Sales\\Domain\\')) {
            return true;
        }
        if ($layer === 'Sales/Domain') {
            return false;
        }

        return str_starts_with($name, 'App\\Sales\\Application\\')
            || ($layer === 'Analytics/Application' && str_starts_with($name, 'App\\Analytics\\Application\\'));
    }
}
