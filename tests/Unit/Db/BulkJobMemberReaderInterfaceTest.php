<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reading one bulk job's members is its own role: the four reads are declared
 * on BulkJobMemberReaderInterface, the mapper interface extends it and keeps
 * the five writes and walks, the role is bound to the mapper, and the reversal
 * action depends on the reads only.
 *
 * @spec exclude interface split, no behaviour change (ConductionNL/openregister#16978)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BulkAction\RestorePriorValuesAction;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Db\BulkJobMemberMapperInterface;
use OCA\OpenRegister\Db\BulkJobMemberReaderInterface;
use OCA\OpenRegister\Db\ProcessesMapperBindings;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

class BulkJobMemberReaderInterfaceTest extends TestCase
{
    private const READS = ['findByJob', 'findByJobAndObject', 'findUuidsByJob', 'findWrittenUuidsByJob'];

    private const WRITES = ['countByOutcome', 'countWalked', 'createFromArray', 'findPendingBatch', 'save'];

    /**
     * @param class-string $interface The interface to read.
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

    public function testTheReaderDeclaresExactlyTheFourReads(): void
    {
        self::assertSame(self::READS, $this->declared(BulkJobMemberReaderInterface::class));
    }

    public function testTheMapperInterfaceKeepsTheFiveWritesAndStillOffersTheReads(): void
    {
        self::assertSame(self::WRITES, $this->declared(BulkJobMemberMapperInterface::class));
        self::assertTrue(is_subclass_of(BulkJobMemberMapperInterface::class, BulkJobMemberReaderInterface::class));
        foreach (self::READS as $name) {
            self::assertTrue(method_exists(BulkJobMemberMapperInterface::class, $name), 'a mapper caller still reaches '.$name);
        }
    }

    public function testTheReaderIsBoundToTheMapper(): void
    {
        self::assertTrue(is_subclass_of(BulkJobMemberMapper::class, BulkJobMemberReaderInterface::class));
        self::assertSame(BulkJobMemberMapper::class, ProcessesMapperBindings::BINDINGS[BulkJobMemberReaderInterface::class] ?? null);
    }

    public function testTheReversalActionDependsOnTheReadsOnly(): void
    {
        $constructor = (new ReflectionClass(RestorePriorValuesAction::class))->getConstructor();
        self::assertNotNull($constructor);

        $memberTypes = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && str_contains($type->getName(), 'BulkJobMember')) {
                $memberTypes[] = $type->getName();
            }
        }

        self::assertSame([BulkJobMemberReaderInterface::class], $memberTypes);
    }
}
