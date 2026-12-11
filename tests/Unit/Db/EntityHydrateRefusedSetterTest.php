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
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\Consumer
 * @covers \OCA\OpenRegister\Db\EndpointLog
 * @covers \OCA\OpenRegister\Db\EmptyJsonHydration
 * @covers \OCA\OpenRegister\Db\HydrateBySettersTrait
 * @covers \OCA\OpenRegister\Db\HydrateEmptyJsonAsNullTrait
 * @uses   \OCA\OpenRegister\Db\ConfigurationDraft
 * @uses   \OCA\OpenRegister\Db\SchemaChangelog
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\HydrationKey
 * @uses   \OCA\OpenRegister\Db\TypedFieldsJson
 */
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
