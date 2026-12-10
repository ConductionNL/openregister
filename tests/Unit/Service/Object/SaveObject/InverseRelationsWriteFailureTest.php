<?php

/**
 * InverseRelations logs a relation it cannot write back and goes on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\InverseRelations;
use OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\InverseRelations
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\RegisterSchema
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
final class InverseRelationsWriteFailureTest extends TestCase {

	/**
	 * A related object whose relations cannot be appended is logged with both uuids.
	 *
	 * @return void
	 */
	public function testAFailedAppendIsLogged(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('person', $this->anything(), false, false)->willReturn(new Schema());

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->once())->method('appendRelation')->willThrowException(new Exception('row locked'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[SaveObject] Failed to update inverse relation', ['savedUuid' => 'saved-1', 'relatedUuid' => 'rel-1', 'error' => 'row locked']);

		$write                   = new InverseRelationWrite(register: new Register(), schema: new Schema());
		$write->savedUuid        = 'saved-1';
		$write->relatedUuid      = 'rel-1';
		$write->propertyPath     = 'owner';
		$write->schemaProperties = ['owner' => ['$ref' => '#/components/schemas/person']];

		(new \ReflectionMethod(InverseRelations::class, 'writeOne'))->invoke(new InverseRelations($objects, $schemas, $logger), $write);
	}//end testAFailedAppendIsLogged()
}//end class
