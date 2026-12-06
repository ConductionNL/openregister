<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every service factory Application::register() records (162 of 163; the
 * outbound client wraps the server's own client and needs a booted server) is
 * run once against a container that answers each dependency, so a factory
 * whose constructor call went stale fails here, not on the first request.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\AppFramework\IAppContainer;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionNamedType;
use Throwable;

class ApplicationFactoriesBuildTest extends TestCase
{
    /**
     * The application's registrations.
     *
     * @var RecordingRegistrationContext
     */
    private RecordingRegistrationContext $context;

    /**
     * What the container handed out, by id.
     *
     * @var array<string, mixed>
     */
    private array $built = [];

    /**
     * A container that runs the recorded factories and answers anything else with a stand-in.
     *
     * @return ContainerInterface The container.
     */
    private function container(): ContainerInterface
    {
        $container = $this->createMock(IAppContainer::class);
        $container->method('get')->willReturnCallback(fn (string $id): mixed => $this->resolve($id));
        $container->method('query')->willReturnCallback(fn (string $id): mixed => $this->resolve($id));
        $container->method('has')->willReturn(true);

        return $container;
    }

    /**
     * Resolve one id: a recorded factory, else a mock, else an uninitialised final class, else the app id.
     *
     * @param string $id The service id.
     *
     * @return mixed The service.
     */
    public function resolve(string $id): mixed
    {
        if (array_key_exists($id, $this->built) === true) {
            return $this->built[$id];
        }

        if (isset($this->context->factories[$id]) === true) {
            $this->built[$id] = ($this->context->factories[$id])($this->container());
            return $this->built[$id];
        }

        if (class_exists($id) === false && interface_exists($id) === false) {
            $this->built[$id] = 'openregister';
            return $this->built[$id];
        }

        $class = new ReflectionClass($id);
        if ($class->isFinal() === true) {
            $this->built[$id] = $this->autowire(class: $class);
            return $this->built[$id];
        }

        $this->built[$id] = $this->createMock($id);
        if ($id === IAppManager::class) {
            $this->built[$id]->method('getInstalledApps')->willReturn([]);
        }

        return $this->built[$id];
    }

    /**
     * Build a final class (it cannot be doubled) from its constructor's typed parameters.
     *
     * @param ReflectionClass<object> $class The class.
     *
     * @return object The instance.
     */
    private function autowire(ReflectionClass $class): object
    {
        $arguments   = [];
        $constructor = $class->getConstructor();
        foreach (($constructor?->getParameters() ?? []) as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isDefaultValueAvailable() === true
                && ($type instanceof ReflectionNamedType === false || $type->isBuiltin() === true)
            ) {
                $arguments[$parameter->getName()] = $parameter->getDefaultValue();
                continue;
            }

            if ($type instanceof ReflectionNamedType === true && $type->isBuiltin() === false) {
                $arguments[$parameter->getName()] = $this->resolve($type->getName());
                continue;
            }

            $typeName = 'mixed';
            if ($type instanceof ReflectionNamedType === true) {
                $typeName = $type->getName();
            }

            $arguments[$parameter->getName()] = match ($typeName) {
                'array'  => [],
                'int'    => 0,
                'bool'   => false,
                default  => 'openregister',
            };
        }

        return $class->newInstanceArgs($arguments);
    }

    public function testEveryFactoryTheApplicationRegistersBuilds(): void
    {
        $this->context = new RecordingRegistrationContext();
        // The outbound client wraps the SERVER's client through OCP\Server::get(), which needs a booted server:
        // it is the one factory not run here; everything that depends on it gets a double.
        $this->built[IClientService::class] = $this->createMock(IClientService::class);
        (new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($this->context);

        $failures = [];
        foreach (array_keys($this->context->factories) as $id) {
            try {
                $service = $this->resolve($id);
                if ((class_exists($id) === true || interface_exists($id) === true) && $service instanceof $id === false) {
                    $failures[] = $id.': built '.get_debug_type($service);
                }
            } catch (Throwable $e) {
                $failures[] = $id.': '.get_class($e).' '.$e->getMessage();
            }
        }

        self::assertGreaterThan(100, count($this->context->factories), 'The application registers its factories.');
        self::assertSame([], $failures);
    }
}
