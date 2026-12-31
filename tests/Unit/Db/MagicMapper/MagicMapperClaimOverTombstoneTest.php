<?php

/**
 * MagicMapper: a claim on an identifier a soft-deleted object holds is refused with a refusal that says so.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectExistsException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[CoversClass(\OCA\OpenRegister\Exception\ObjectExistsException::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowWrite::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicMapperClaimOverTombstoneTest extends TestCase {

	private const UUID = '22222222-2222-4333-8444-555555555555';

	/**
	 * The refusal a claiming write gets when the table answers with $stored.
	 *
	 * @param array<string, mixed>|null $stored The raw row the table holds under the uuid.
	 *
	 * @return ObjectExistsException
	 */
	private function refusalFor(?array $stored): ObjectExistsException {
		/** @var MagicMapper&MockObject $mapper */
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findObjectInRegisterSchemaTable'])
			->getMock();
		$mapper->method('findObjectInRegisterSchemaTable')->with(self::UUID, 'openregister_table_3_7')->willReturn($stored);

		$write = new MagicRowWrite(objectData: [], register: new Register(), schema: new Schema(), tableName: 'openregister_table_3_7');
		$write->uuid = self::UUID;
		$write->failIfExists = true;

		return (new ReflectionMethod(MagicMapper::class, 'identifierTaken'))->invoke($mapper, $write);
	}//end refusalFor()

	public function testALiveHolderIsReportedAsAnExistingObject(): void {
		$refusal = $this->refusalFor(['_uuid' => self::UUID, '_deleted' => null]);

		$this->assertSame(sprintf('An object with identifier "%s" already exists.', self::UUID), $refusal->getMessage());
		$this->assertFalse($refusal->isHeldByDeletedObject());
		$this->assertSame(409, $refusal->getCode());
	}//end testALiveHolderIsReportedAsAnExistingObject()

	public function testATombstoneHolderIsNamedWithTheWayToFreeTheIdentifier(): void {
		$refusal = $this->refusalFor(['_uuid' => self::UUID, '_deleted' => '{"deletedBy":"admin"}']);

		$this->assertTrue($refusal->isHeldByDeletedObject());
		$this->assertSame(self::UUID, $refusal->getUuid());
		$this->assertSame(409, $refusal->getCode());
		$this->assertStringContainsString('is held by a deleted object', $refusal->getMessage());
		$this->assertStringContainsString('permanent: true', $refusal->getMessage());
	}//end testATombstoneHolderIsNamedWithTheWayToFreeTheIdentifier()

	public function testARowGoneSinceTheLookupStillRefusesAsTaken(): void {
		$refusal = $this->refusalFor(null);

		$this->assertFalse($refusal->isHeldByDeletedObject());
		$this->assertStringContainsString('already exists', $refusal->getMessage());
	}//end testARowGoneSinceTheLookupStillRefusesAsTaken()
}//end class
