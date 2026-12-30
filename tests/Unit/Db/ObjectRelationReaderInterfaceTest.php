<?php

/**
 * ObjectRelationReaderInterface: the reads of relation rows are their own role.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\ObjectRelationMapper;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Db\ObjectRelationReaderInterface;
use OCA\OpenRegister\Service\Relation\RelationGraphSources;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

// Interfaces are not a coverage target: the checks read their shape by reflection.
#[CoversNothing]
final class ObjectRelationReaderInterfaceTest extends TestCase {

	/**
	 * The methods an interface declares itself, not those it inherits.
	 *
	 * @param class-string $interface The interface.
	 *
	 * @return array<int, string> The method names, sorted.
	 */
	private function ownMethods(string $interface): array {
		$names = [];
		foreach ((new ReflectionClass($interface))->getMethods() as $method) {
			if ($method->getDeclaringClass()->getName() === $interface) {
				$names[] = $method->getName();
			}
		}

		sort($names);
		return $names;
	}//end ownMethods()

	/**
	 * The reader holds exactly the five reads; the mapper interface keeps the writes.
	 *
	 * @return void
	 */
	public function testTheReadsAndTheWritesAreSplit(): void {
		$this->assertSame(
			['findByAnchor', 'findBySource', 'findByTarget', 'findByUuid', 'findTouching'],
			$this->ownMethods(ObjectRelationReaderInterface::class)
		);
		$this->assertSame(
			['createFromArray', 'delete', 'deleteByAnchor', 'save'],
			$this->ownMethods(ObjectRelationMapperInterface::class)
		);
	}//end testTheReadsAndTheWritesAreSplit()

	/**
	 * The wide interface still offers every method, so its callers keep working.
	 *
	 * @return void
	 */
	public function testTheMapperInterfaceExtendsTheReader(): void {
		$this->assertContains(ObjectRelationReaderInterface::class, class_implements(ObjectRelationMapper::class));
		$this->assertTrue(is_subclass_of(ObjectRelationMapperInterface::class, ObjectRelationReaderInterface::class));
	}//end testTheMapperInterfaceExtendsTheReader()

	/**
	 * The registrar binds the reader to the mapper, so the container resolves it.
	 *
	 * @return void
	 */
	public function testTheRegistrarBindsTheReader(): void {
		$this->assertSame(ObjectRelationMapper::class, DbRegistrar::bindings()[ObjectRelationReaderInterface::class] ?? null);
	}//end testTheRegistrarBindsTheReader()

	/**
	 * The relation graph only reads rows, so its sources hold the reader, not the whole mapper.
	 *
	 * @return void
	 */
	public function testTheRelationGraphDependsOnTheReader(): void {
		$parameter = (new ReflectionClass(RelationGraphSources::class))->getConstructor()->getParameters()[0];

		$this->assertSame('relationMapper', $parameter->getName());
		$this->assertSame(ObjectRelationReaderInterface::class, (string) $parameter->getType());
	}//end testTheRelationGraphDependsOnTheReader()
}//end class
