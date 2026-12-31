<?php

/**
 * A hydrator skips a field whose setter refuses the value and keeps hydrating the rest.
 *
 * Every entity hydrator wraps the setter call in a catch: a malformed value for
 * one field (here a datetime that does not parse, which the OCP Entity setter
 * turns into an \Exception) must not abort the hydration of the other fields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ConfigurationDraft;
use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\EndpointLog;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaChangelog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Consumer::class)]
#[CoversClass(\OCA\OpenRegister\Db\EndpointLog::class)]
#[CoversClass(\OCA\OpenRegister\Db\EmptyJsonHydration::class)]
#[CoversTrait(\OCA\OpenRegister\Db\HydrateBySettersTrait::class)]
#[CoversTrait(\OCA\OpenRegister\Db\HydrateEmptyJsonAsNullTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationDraft::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaChangelog::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
class EntityHydrateRefusedSetterTest extends TestCase {

	private const BAD_DATE = 'definitely not a date';

	/**
	 * @return void
	 */
	public function testConsumerSkipsAnUnparsableDateAndHydratesTheRest(): void {
		$entity = new Consumer();
		$entity->hydrate(['created' => self::BAD_DATE, 'name' => 'after']);

		$this->assertNull($entity->getCreated());
		$this->assertSame('after', $entity->getName());
	}//end testConsumerSkipsAnUnparsableDateAndHydratesTheRest()

	/**
	 * @return void
	 */
	public function testEndpointLogSkipsAnUnparsableDateAndHydratesTheRest(): void {
		$entity = new EndpointLog();
		$entity->hydrate(['created' => self::BAD_DATE, 'uuid' => 'after']);

		$this->assertNull($entity->getCreated());
		$this->assertSame('after', $entity->getUuid());
	}//end testEndpointLogSkipsAnUnparsableDateAndHydratesTheRest()

	/**
	 * @return void
	 */
	public function testSettersTraitSkipsAnUnparsableDateAndHydratesTheRest(): void {
		$entity = new ConfigurationDraft();
		$entity->hydrate(['created' => self::BAD_DATE, 'uuid' => 'after']);

		$this->assertNull($entity->getCreated());
		$this->assertSame('after', $entity->getUuid());
	}//end testSettersTraitSkipsAnUnparsableDateAndHydratesTheRest()

	/**
	 * @return void
	 */
	public function testEmptyJsonAsNullTraitSkipsAnUnparsableDateAndHydratesTheRest(): void {
		$entity = new SchemaChangelog();
		$entity->hydrate(['created' => self::BAD_DATE, 'version' => 'after']);

		$this->assertNull($entity->getCreated());
		$this->assertSame('after', $entity->getVersion());
	}//end testEmptyJsonAsNullTraitSkipsAnUnparsableDateAndHydratesTheRest()

	/**
	 * @return void
	 */
	public function testEmptyJsonHydrationSkipsAnUnparsableDateAndHydratesTheRest(): void {
		$entity = new ObjectEntity();
		$entity->hydrate(['created' => self::BAD_DATE, 'uuid' => 'after']);

		$this->assertNull($entity->getCreated());
		$this->assertSame('after', $entity->getUuid());
	}//end testEmptyJsonHydrationSkipsAnUnparsableDateAndHydratesTheRest()
}//end class
