<?php

/**
 * HarvestWriteTarget: the source and the local object a harvested item is written to.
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
use OCA\OpenRegister\Service\Sync\HarvestWriteTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a HarvestWriteTarget carries.
 */
#[CoversClass(HarvestWriteTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Source::class)]
class HarvestWriteTargetTest extends TestCase {

	/**
	 * The target keeps the very source and the local object it was given.
	 *
	 * @return void
	 */
	public function testCarriesTheSourceAndTheLocalObject(): void {
		$source = new Source();
		$source->setUuid('src-uuid');

		$target = new HarvestWriteTarget(source: $source, objectUuid: 'obj-1');

		$this->assertSame($source, $target->source);
		$this->assertSame('obj-1', $target->objectUuid);
	}//end testCarriesTheSourceAndTheLocalObject()

	/**
	 * A target without a local object (a new object) carries null.
	 *
	 * @return void
	 */
	public function testALocalObjectIsOptional(): void {
		$target = new HarvestWriteTarget(source: new Source(), objectUuid: null);

		$this->assertNull($target->objectUuid);
	}//end testALocalObjectIsOptional()
}//end class
