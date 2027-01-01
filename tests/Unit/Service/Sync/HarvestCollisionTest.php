<?php

/**
 * HarvestCollision: the source and the local object a harvested item collided with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Sync\HarvestCollision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a HarvestCollision carries.
 */
#[CoversClass(HarvestCollision::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
class HarvestCollisionTest extends TestCase {

	/**
	 * The collision keeps the very source and the local object it was given.
	 *
	 * @return void
	 */
	public function testCarriesTheSourceAndTheLocalObject(): void {
		$source = new Source();
		$source->setUuid('src-uuid');

		$collision = new HarvestCollision(source: $source, objectUuid: 'obj-1');

		$this->assertSame($source, $collision->source);
		$this->assertSame('obj-1', $collision->objectUuid);
	}//end testCarriesTheSourceAndTheLocalObject()

	/**
	 * A collision without a local object (a first sight) carries null.
	 *
	 * @return void
	 */
	public function testALocalObjectIsOptional(): void {
		$collision = new HarvestCollision(source: new Source(), objectUuid: null);

		$this->assertNull($collision->objectUuid);
	}//end testALocalObjectIsOptional()
}//end class
