<?php

/**
 * TasksProviderServices: the task, register, schema and object services the tasks provider works through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\BuiltinProviders
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\BuiltinProviders;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProviderServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

#[CoversClass(TasksProviderServices::class)]
class TasksProviderServicesTest extends TestCase
{
    public function testKeepsEachServiceItWasBuiltWith(): void
    {
        $tasks     = $this->createStub(ObjectCalendarTasksInterface::class);
        $registers = $this->createStub(RegisterMapperInterface::class);
        $schemas   = $this->createStub(SchemaMapperInterface::class);
        $objects   = $this->createStub(ObjectOperationsInterface::class);

        $services = new TasksProviderServices($tasks, $registers, $schemas, $objects);

        $this->assertSame($tasks, $services->taskService);
        $this->assertSame($registers, $services->registerMapper);
        $this->assertSame($schemas, $services->schemaMapper);
        $this->assertSame($objects, $services->objectService);
    }

    public function testEveryServiceIsReadonly(): void
    {
        foreach (['taskService', 'registerMapper', 'schemaMapper', 'objectService'] as $name) {
            $this->assertTrue((new ReflectionProperty(TasksProviderServices::class, $name))->isReadOnly(), $name);
        }
    }

    public function testTheContainerWiringNamesExactlyTheConstructorParameters(): void
    {
        $file   = dirname(__DIR__, 5).'/lib/Service/Integration/builtin-integration-services.json';
        $wiring = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);

        $entry = $wiring['factories'][TasksProvider::class]['services'] ?? null;
        $this->assertIsArray($entry, 'TasksProvider wires its services bundle');
        $this->assertSame(TasksProviderServices::class, $entry[0]);

        $expected = [];
        foreach ((new ReflectionClass(TasksProviderServices::class))->getConstructor()->getParameters() as $parameter) {
            $type = $parameter->getType();
            $this->assertInstanceOf(ReflectionNamedType::class, $type);
            $expected[$parameter->getName()] = $type->getName();
        }

        $this->assertSame($expected, $entry[1]);
    }
}
