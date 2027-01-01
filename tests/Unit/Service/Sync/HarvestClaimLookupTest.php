<?php

/**
 * Unit tests for HarvestClaimLookup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Sync\HarvestClaimLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The lookup finds the local object that already claims a harvested external id.
 */
#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestClaimLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
class HarvestClaimLookupTest extends TestCase {

	/**
	 * A source pointing at a register and schema, with the given identity property.
	 *
	 * @param string|null $identityProperty The property that holds the external id.
	 * @param string|null $register         The target register reference.
	 * @param string|null $schema           The target schema reference.
	 *
	 * @return Source The source.
	 */
	private function source(?string $identityProperty, ?string $register='5', ?string $schema='zaken'): Source {
		$source = new Source();
		$source->setIdentityProperty($identityProperty);
		$source->setTargetRegister($register);
		$source->setTargetSchema($schema);

		return $source;
	}

	public function testANumericRegisterIdAndASchemaSlugAreSearchedWithTheIdentityPropertyAndALimitOfOne(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())
			->method('searchObjects')
			->with(
				[
					'@self'      => ['register' => 5, 'schema' => 'zaken'],
					'externalId' => 'ext-42',
					'_limit'     => 1,
				]
			)
			->willReturn([$entity]);

		$uuid = (new HarvestClaimLookup(objectService: $objects))->claimingObject(source: $this->source('externalId'), externalId: 'ext-42');

		$this->assertSame('uuid-1', $uuid);
	}

	public function testANumericSchemaIsSearchedAsAnIntAndASlugRegisterAsAString(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())
			->method('searchObjects')
			->with($this->callback(static fn (array $query): bool => $query['@self'] === ['register' => 'publications', 'schema' => 12]))
			->willReturn([]);

		$lookup = new HarvestClaimLookup(objectService: $objects);

		$this->assertNull($lookup->claimingObject(source: $this->source('id', 'publications', '12'), externalId: 'x'));
	}

	public function testARenderedHitGivesItsSelfId(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjects')->willReturn([['@self' => ['id' => 'uuid-rendered'], 'title' => 'A']]);

		$uuid = (new HarvestClaimLookup(objectService: $objects))->claimingObject(source: $this->source('externalId'), externalId: 'ext-1');

		$this->assertSame('uuid-rendered', $uuid);
	}

	public function testAHitWithoutAUuidOrSelfIdGivesNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjects')->willReturn([['title' => 'no self']]);

		$uuid = (new HarvestClaimLookup(objectService: $objects))->claimingObject(source: $this->source('externalId'), externalId: 'ext-1');

		$this->assertNull($uuid);
	}

	public function testNoHitGivesNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjects')->willReturn([]);

		$uuid = (new HarvestClaimLookup(objectService: $objects))->claimingObject(source: $this->source('externalId'), externalId: 'ext-1');

		$this->assertNull($uuid);
	}

	public function testACountResultGivesNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjects')->willReturn(3);

		$uuid = (new HarvestClaimLookup(objectService: $objects))->claimingObject(source: $this->source('externalId'), externalId: 'ext-1');

		$this->assertNull($uuid);
	}

	public function testASourceWithoutAnIdentityPropertyNeverSearches(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjects');

		$lookup = new HarvestClaimLookup(objectService: $objects);

		$this->assertNull($lookup->claimingObject(source: $this->source(null), externalId: 'ext-1'));
		$this->assertNull($lookup->claimingObject(source: $this->source(''), externalId: 'ext-1'));
	}

	public function testOnlyTheFirstHitCounts(): void {
		$first = new ObjectEntity();
		$first->setUuid('uuid-first');
		$second = new ObjectEntity();
		$second->setUuid('uuid-second');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjects')->willReturn([$first, $second]);

		$uuid = (new HarvestClaimLookup(objectService: $objects))->claimingObject(source: $this->source('externalId'), externalId: 'ext-1');

		$this->assertSame('uuid-first', $uuid);
	}
}//end class
