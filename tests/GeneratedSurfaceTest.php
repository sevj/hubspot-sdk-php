<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Sevj\HubSpot\Runtime\Model\Model;

/**
 * Loads every generated class and walks every accessor, so a broken signature or a missing class
 * fails here rather than in a user's application.
 */
final class GeneratedSurfaceTest extends TestCase
{
    public function testEveryGeneratedClassLoads(): void
    {
        $count = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../src/Api', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'Versions.php') {
                continue;
            }
            $class = 'Sevj\\HubSpot\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(__DIR__ . '/../src/')));
            self::assertTrue(class_exists($class), $class);
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getMethods() as $method) {
                $method->getReturnType(); // forces signature resolution
                foreach ($method->getParameters() as $p) {
                    $p->getType();
                }
            }
            if ($reflection->implementsInterface(Model::class)) {
                self::assertTrue($reflection->isFinal());
            }
            ++$count;
        }
        self::assertGreaterThan(100, $count);
    }

    public function testEveryAccessorReturnsAnApi(): void
    {
        $client = $this->hubspot->latest();
        $apis = 0;
        foreach ((new \ReflectionClass($client))->getMethods(\ReflectionMethod::IS_PUBLIC) as $groupMethod) {
            if ($groupMethod->isConstructor() || $groupMethod->isStatic()) {
                continue;
            }
            $group = $groupMethod->invoke($client);
            foreach ((new \ReflectionClass($group))->getMethods(\ReflectionMethod::IS_PUBLIC) as $accessor) {
                if ($accessor->isConstructor()) {
                    continue;
                }
                $api = $accessor->invokeArgs($group, array_fill(0, $accessor->getNumberOfRequiredParameters(), 'x'));
                self::assertStringEndsWith('Api', $api::class);
                ++$apis;
            }
        }
        self::assertGreaterThan(50, $apis);
    }
}
