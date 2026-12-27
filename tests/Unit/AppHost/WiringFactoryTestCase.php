<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;

/**
 * Runs a wiring class's registered factories against a container that answers
 * registered ids with their factory and anything else with a stand-in.
 */
abstract class WiringFactoryTestCase extends TestCase
{
    /**
     * The registrations under test.
     *
     * @var RecordingRegistrationContext
     */
    protected RecordingRegistrationContext $context;

    /**
     * What the container handed out, by id.
     *
     * @var array<string, object>
     */
    private array $built = [];

    protected function setUp(): void
    {
        $this->context = new RecordingRegistrationContext();
        $this->register();
    }

    /**
     * Run the wiring under test against $this->context.
     *
     * @return void
     */
    abstract protected function register(): void;

    /**
     * The container the factories receive.
     *
     * @return ContainerInterface The container.
     */
    protected function container(): ContainerInterface
    {
        $resolve = fn (string $id): object => $this->resolve($id);

        return new class ($resolve) implements ContainerInterface {
            /**
             * @param \Closure(string): object $resolve Resolves one id.
             */
            public function __construct(private readonly \Closure $resolve)
            {
            }

            public function get(string $id): mixed
            {
                return ($this->resolve)($id);
            }

            public function has(string $id): bool
            {
                return true;
            }
        };
    }

    /**
     * Resolve one id: a registered factory, else a mock, else an uninitialised instance of a final class.
     *
     * @param string $id The service id.
     *
     * @return object The service.
     */
    protected function resolve(string $id): object
    {
        if (isset($this->built[$id]) === true) {
            return $this->built[$id];
        }

        if (isset($this->context->factories[$id]) === true) {
            $this->built[$id] = ($this->context->factories[$id])($this->container());
            return $this->built[$id];
        }

        $class = new ReflectionClass($id);
        if ($class->isFinal() === true) {
            $this->built[$id] = $class->newInstanceWithoutConstructor();
            return $this->built[$id];
        }

        $this->built[$id] = $this->createMock($id);

        return $this->built[$id];
    }
}
