<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Nextcloud builds controllers, background jobs, commands and listeners by
 * autowiring their constructors, and every concrete class they ask for in
 * turn. An OpenRegister interface somewhere in that graph that no alias or
 * factory binds fails only when the first request reaches it. This walks the
 * graph from those entry points and requires every such interface parameter
 * to be bound by what Application::register() records.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppInfo\Application;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\Controller;
use OCP\BackgroundJob\Job;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;
use Symfony\Component\Console\Command\Command;

/**
 * Structural: the autowire graph against the container's bindings.
 *
 */
#[CoversNothing]
class AutowiredInterfacesAreBoundTest extends TestCase
{
    private const NS = 'OCA\\OpenRegister\\';

    /**
     * Ids the container can build: recorded factories and aliases.
     *
     * @var array<string, true>
     */
    private array $bound = [];

    /**
     * Classes already walked.
     *
     * @var array<string, true>
     */
    private array $seen = [];

    /**
     * Unbound interface parameters, as "Class::$param -> Interface".
     *
     * @var list<string>
     */
    private array $unbound = [];

    /**
     * The listeners the app records, autowired by Nextcloud.
     *
     * @var list<string>
     */
    private array $roots = [];

    protected function setUp(): void
    {
        $context = new RecordingRegistrationContext();
        (new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

        $this->bound = array_fill_keys(array_keys($context->factories), true);
        foreach ($context->aliases as $alias) {
            $this->bound[$alias['alias']] = true;
        }

        $this->roots = array_column($context->listeners, 'listener');
    }

    /**
     * @return list<string> The autowired entry-point classes found under lib/.
     */
    private function entryPoints(): array
    {
        $lib     = dirname(__DIR__, 3).'/lib/';
        $pattern = '#^(Controller/.*Controller|BackgroundJob/.+|Command/.+|(.+/)?Listener/.+)\.php$#';
        $classes = $this->roots;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
            $relative = substr((string) $file, strlen($lib));
            if (preg_match($pattern, $relative) !== 1) {
                continue;
            }

            $class = self::NS.str_replace('/', '\\', substr($relative, 0, -4));
            if (class_exists($class) === true && self::isAutowired(class: $class) === true) {
                $classes[] = $class;
            }
        }

        return array_values(array_unique($classes));
    }

    /**
     * Whether Nextcloud builds the class itself: a controller, background job, console command or event listener.
     * Value objects that share those folders are built with `new` and stay out of the walk.
     *
     * @param string $class The class.
     *
     * @return bool Whether it is an entry point.
     */
    private static function isAutowired(string $class): bool
    {
        if ((new ReflectionClass($class))->isInstantiable() === false) {
            return false;
        }

        foreach ([Controller::class, Job::class, Command::class, IEventListener::class] as $kind) {
            if (is_a($class, $kind, true) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Walk one class's constructor, recursing into concrete OpenRegister classes the container would autowire.
     *
     * @param string $class The class.
     *
     * @return void
     */
    private function walk(string $class): void
    {
        if (isset($this->seen[$class]) === true || isset($this->bound[$class]) === true) {
            return;
        }

        $this->seen[$class] = true;
        $reflection         = new ReflectionClass($class);
        if ($reflection->isAbstract() === true || $reflection->isInterface() === true) {
            return;
        }

        foreach (($reflection->getConstructor()?->getParameters() ?? []) as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType === false || $type->isBuiltin() === true
                || str_starts_with($type->getName(), self::NS) === false
                || $parameter->isDefaultValueAvailable() === true || $type->allowsNull() === true
            ) {
                continue;
            }

            $this->parameter(class: $class, name: $parameter->getName(), type: $type->getName());
        }
    }

    /**
     * Check one OpenRegister-typed required parameter.
     *
     * @param string $class The class that asks.
     * @param string $name  The parameter name.
     * @param string $type  The parameter's type.
     *
     * @return void
     */
    private function parameter(string $class, string $name, string $type): void
    {
        if (class_exists($type) === false && interface_exists($type) === false) {
            $this->unbound[] = $class.'::$'.$name.' -> '.$type.' (no such type)';
            return;
        }

        $target = new ReflectionClass($type);
        if ($target->isInterface() === false && $target->isAbstract() === false) {
            $this->walk(class: $type);
            return;
        }

        if (isset($this->bound[$type]) === false) {
            $this->unbound[] = $class.'::$'.$name.' -> '.$type;
        }
    }

    public function testEveryInterfaceTheAutowireGraphAsksForIsBound(): void
    {
        $entryPoints = $this->entryPoints();
        foreach ($entryPoints as $class) {
            $this->walk(class: $class);
        }

        self::assertGreaterThan(300, count($entryPoints), 'The entry points are found.');
        self::assertGreaterThan(1000, count($this->seen), 'The graph is walked past the entry points.');
        self::assertSame([], $this->unbound);
    }

    public function testAnUnboundInterfaceIsReported(): void
    {
        unset($this->bound['OCA\\OpenRegister\\Db\\SchemaMapperInterface']);
        foreach ($this->entryPoints() as $class) {
            $this->walk(class: $class);
        }

        self::assertNotSame([], $this->unbound);
        self::assertStringEndsWith('-> OCA\\OpenRegister\\Db\\SchemaMapperInterface', $this->unbound[0]);
    }
}
