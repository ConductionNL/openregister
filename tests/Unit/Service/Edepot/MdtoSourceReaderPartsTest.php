<?php

/**
 * MdtoSourceReaderPartsTest: the declared parts of a record, malformed entries skipped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-archival-conformance/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation;
use OCA\OpenRegister\Service\Edepot\MdtoSourceReader;
use OCA\OpenRegister\Service\Edepot\MdtoValueReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * MdtoSourceReader::parts().
 */
#[CoversClass(MdtoSourceReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\ArchivalSource::class)]
#[UsesClass(MdtoValueReader::class)]
class MdtoSourceReaderPartsTest extends TestCase {

	/**
	 * Entries without a usable id are skipped; a blank name is no name.
	 *
	 * @return void
	 */
	public function testOnlyPartsWithAnIdAreRead(): void {
		$annotations = $this->createMock(ObjectArchivalAnnotation::class);
		$annotations->method('forObject')->willReturn(
			[
				'containment' => [
					'parts' => [
						'child-0',
						['name' => 'Zonder id'],
						['id' => ''],
						['id' => 7],
						['id' => 'child-1', 'name' => 'Aanvraag'],
						['id' => 'child-2', 'name' => ''],
					],
				],
			]
		);

		$object = new ObjectEntity();
		$object->setUuid('parent');

		$parts = (new MdtoSourceReader(new MdtoValueReader(), $annotations))->parts(object: $object);

		$this->assertSame([['id' => 'child-1', 'name' => 'Aanvraag'], ['id' => 'child-2', 'name' => null]], $parts);
	}//end testOnlyPartsWithAnIdAreRead()
}//end class
