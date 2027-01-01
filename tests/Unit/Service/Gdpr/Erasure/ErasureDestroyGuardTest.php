<?php

/**
 * Whether destruction refuses an object an erasure would destroy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestroyGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The guard passes the object and schema to destruction and returns its answer.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestroyGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ErasureDestroyGuardTest extends TestCase {

	/**
	 * A refusal from destruction comes back as it is.
	 *
	 * @return void
	 */
	public function testARefusalIsPassedOn(): void {
		$object  = new ObjectEntity();
		$schema  = new Schema();
		$refusal = $this->createMock(DestructionRefusedException::class);

		$destruction = $this->createMock(ObjectDestructionInterface::class);
		$destruction->expects($this->once())->method('destructionRefusal')
			->with($object, $schema)
			->willReturn($refusal);

		$this->assertSame($refusal, (new ErasureDestroyGuard(destruction: $destruction))->refusalFor(object: $object, schema: $schema));
	}//end testARefusalIsPassedOn()

	/**
	 * No refusal, also without a schema, is no refusal.
	 *
	 * @return void
	 */
	public function testNoRefusalIsNull(): void {
		$object = new ObjectEntity();

		$destruction = $this->createMock(ObjectDestructionInterface::class);
		$destruction->expects($this->once())->method('destructionRefusal')->with($object, null)->willReturn(null);

		$this->assertNull((new ErasureDestroyGuard(destruction: $destruction))->refusalFor(object: $object, schema: null));
	}//end testNoRefusalIsNull()
}//end class
