<?php

/**
 * Direct tests for InverseRelationPreload::getInversedProperties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\InverseObjectHooks;
use OCA\OpenRegister\Service\Object\InverseRelationCache;
use OCA\OpenRegister\Service\Object\InverseRelationPreload;
use OCA\OpenRegister\Service\Object\InverseRenderSupport;
use OCA\OpenRegister\Service\Object\InverseSchemaLookups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Which properties of a schema declare an inverse relation, on the property or on its items.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
final class InverseRelationPreloadInversedPropertiesDirectTest extends TestCase {

	/**
	 * The inversed properties of a schema with these properties.
	 *
	 * @param array<string, array> $properties The schema's properties.
	 *
	 * @return array<string, array>
	 */
	private function inversed(array $properties): array {
		$schema = new Schema();
		$schema->setProperties($properties);

		$support = new InverseRenderSupport(
			$this->createMock(MagicMapperInterface::class),
			new NullLogger(),
			new InverseSchemaLookups(static fn ($id): ?Schema => null, static fn (string $ref): string => ''),
			new InverseObjectHooks(
				$this->createMock(InverseRelationCache::class),
				static fn () => null,
				static fn () => null,
				static fn (array $objects): array => $objects
			)
		);
		$preload = new InverseRelationPreload($support);

		return $preload->getInversedProperties($schema);
	}//end inversed()

	/**
	 * A property-level and an items-level inversedBy both count, keyed by name with their whole configuration.
	 *
	 * @return void
	 */
	public function testPropertyAndItemsLevelDeclarationsCount(): void {
		$case  = ['type' => 'string', 'inversedBy' => 'notes'];
		$notes = ['type' => 'array', 'items' => ['$ref' => 'note', 'inversedBy' => 'case']];

		$this->assertSame(
			['case' => $case, 'notes' => $notes],
			$this->inversed(['title' => ['type' => 'string'], 'case' => $case, 'notes' => $notes])
		);
	}//end testPropertyAndItemsLevelDeclarationsCount()

	/**
	 * Empty declarations do not count: an empty string, null, an empty list, or `0`, on either level.
	 *
	 * @return void
	 */
	public function testEmptyDeclarationsDoNotCount(): void {
		$this->assertSame(
			[],
			$this->inversed(
				[
					'a' => ['type' => 'string', 'inversedBy' => ''],
					'b' => ['type' => 'string', 'inversedBy' => null],
					'c' => ['type' => 'array', 'items' => ['inversedBy' => []]],
					'd' => ['type' => 'array', 'items' => ['inversedBy' => '0']],
					'e' => ['type' => 'array', 'items' => ['$ref' => 'note']],
				]
			)
		);
	}//end testEmptyDeclarationsDoNotCount()

	/**
	 * Either level is enough: an empty property-level declaration with a filled items-level one counts, and the other way round.
	 *
	 * @return void
	 */
	public function testEitherLevelIsEnough(): void {
		$itemsOnly = ['type' => 'array', 'inversedBy' => '', 'items' => ['inversedBy' => 'case']];
		$ownOnly   = ['type' => 'array', 'inversedBy' => 'case', 'items' => ['inversedBy' => []]];

		$this->assertSame(['x' => $itemsOnly, 'y' => $ownOnly], $this->inversed(['x' => $itemsOnly, 'y' => $ownOnly]));
	}//end testEitherLevelIsEnough()

	/**
	 * A schema without properties has no inversed properties.
	 *
	 * @return void
	 */
	public function testNoPropertiesNoneInversed(): void {
		$this->assertSame([], $this->inversed([]));
	}//end testNoPropertiesNoneInversed()
}//end class
