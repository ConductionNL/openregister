<?php

/**
 * ExtractionTarget: the numeric source id of an object found by id or by uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ExtractionTargetTest extends TestCase {

	/**
	 * A numeric request keeps its own id; a uuid request takes the found object's id.
	 *
	 * @spec openspec/changes/text-extraction-queue-by-uuid/specs/event-driven-architecture/spec.md
	 *
	 * @return void
	 */
	public function testTheSourceIdComesFromTheRequestOrTheFoundObject(): void {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('uuid-in-table-b');

		$byId = new ExtractionTarget(object: $object, requested: 42);
		$this->assertSame(42, $byId->objectId());
		$this->assertSame($object, $byId->object);

		$this->assertSame(7, (new ExtractionTarget(object: $object, requested: 'uuid-in-table-b'))->objectId());
	}//end testTheSourceIdComesFromTheRequestOrTheFoundObject()
}//end class
