<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Widening number columns is its own role of the magic mapper: the three
 * widening methods are declared on MagicDecimalWideningInterface, no longer on
 * the column drift role, and the mapper still answers to both.
 *
 * @spec exclude interface split, no behaviour change (ConductionNL/openregister#16978)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDriftInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicDecimalWideningInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class MagicDecimalWideningInterfaceTest extends TestCase
{
    private const WIDENING = ['findDecimalColumnsNeedingWiden', 'widenDecimalColumns', 'widenNumberColumnsToDefault'];

    /**
     * @param string $interface The interface to read.
     *
     * @return list<string> The methods the interface itself declares, sorted.
     */
    private function declared(string $interface): array
    {
        $names = [];
        foreach ((new ReflectionClass($interface))->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() === $interface) {
                $names[] = $method->getName();
            }
        }

        sort($names);

        return $names;
    }

    public function testTheWideningRoleDeclaresExactlyTheThreeWideningMethods(): void
    {
        self::assertSame(self::WIDENING, $this->declared(MagicDecimalWideningInterface::class));
    }

    public function testTheDriftRoleNoLongerDeclaresTheWideningMethods(): void
    {
        self::assertSame([], array_intersect(self::WIDENING, $this->declared(MagicColumnDriftInterface::class)));
        self::assertCount(6, $this->declared(MagicColumnDriftInterface::class));
    }

    public function testTheMapperInterfaceStillOffersTheWideningMethods(): void
    {
        self::assertContains(MagicDecimalWideningInterface::class, class_implements(MagicMapperInterface::class));
        foreach (self::WIDENING as $name) {
            self::assertTrue(method_exists(MagicMapperInterface::class, $name), 'a mapper caller still reaches '.$name);
        }
    }

    public function testTheMapperImplementsTheWideningRoleWithTheSameSignatures(): void
    {
        self::assertTrue(is_subclass_of(MagicMapper::class, MagicDecimalWideningInterface::class));
        foreach (self::WIDENING as $name) {
            $declared    = new ReflectionMethod(MagicDecimalWideningInterface::class, $name);
            $implemented = new ReflectionMethod(MagicMapper::class, $name);
            self::assertSame($declared->getNumberOfParameters(), $implemented->getNumberOfParameters(), $name);
            self::assertSame('array', (string) $implemented->getReturnType(), $name);
        }
    }
}
