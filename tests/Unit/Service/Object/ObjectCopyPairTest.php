<?php

/**
 * ObjectCopyPair: the object copied and the new object it was copied to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ObjectCopyPair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins which object is the source and which the copy.
 */
#[CoversClass(ObjectCopyPair::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ObjectCopyPairTest extends TestCase {

	/**
	 * The pair keeps the very objects it was given, the source as source and the copy as copy.
	 *
	 * @return void
	 */
	public function testKeepsTheSourceAndTheCopyApart(): void {
		$source = new ObjectEntity();
		$source->setUuid('source-uuid');
		$copy = new ObjectEntity();
		$copy->setUuid('copy-uuid');

		$pair = new ObjectCopyPair(source: $source, copy: $copy);

		$this->assertSame($source, $pair->source);
		$this->assertSame($copy, $pair->copy);
		$this->assertSame('source-uuid', $pair->source->getUuid());
		$this->assertSame('copy-uuid', $pair->copy->getUuid());
	}//end testKeepsTheSourceAndTheCopyApart()
}//end class
