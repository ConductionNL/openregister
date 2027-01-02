<?php

/**
 * MergeObjectStore reads an object for writing and saves it in place.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeObjectStore;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

final class MergeObjectStoreTest extends TestCase {

	private function entity(string $uuid): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('organisations');
		$entity->setSchema('organisation');
		$entity->setObject(['name' => 'Acme']);

		return $entity;
	}//end entity()

	public function testFindForWriteReadsWithRbacAndMultitenancy(): void {
		$found         = $this->entity('a-uuid');
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('find')->willReturnCallback(
			function (int|string $id, $options = null, bool $rbac = false, bool $multitenancy = false) use ($found) {
				$this->assertSame('a-uuid', $id);
				$this->assertTrue($rbac);
				$this->assertTrue($multitenancy);

				return $found;
			}
		);

		$this->assertSame($found, (new MergeObjectStore($objectService))->findForWrite('a-uuid'));
	}//end testFindForWriteReadsWithRbacAndMultitenancy()

	public function testFindForWriteAnswersNullForAMissingObject(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(null);

		$this->assertNull((new MergeObjectStore($objectService))->findForWrite('gone'));
	}//end testFindForWriteAnswersNullForAMissingObject()

	public function testSaveInPlaceSavesUnderTheObjectsOwnRegisterSchemaAndUuid(): void {
		$object        = $this->entity('b-uuid');
		$saved         = $this->entity('b-uuid');
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $given, ObjectSaveOptions $options) use ($object, $saved) {
				$this->assertSame($object, $given);
				$this->assertSame('b-uuid', $options->uuid);
				$this->assertSame('organisations', $options->target->register);
				$this->assertSame('organisation', $options->target->schema);

				return $saved;
			}
		);

		$this->assertSame($saved, (new MergeObjectStore($objectService))->saveInPlace($object));
	}//end testSaveInPlaceSavesUnderTheObjectsOwnRegisterSchemaAndUuid()
}//end class
