<?php

/**
 * OwnerGroupWriter: setting and clearing a record's owner group.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the owner group writer.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\AuthorizationAssignment;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\ObjectOwnerWriter;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnerGroupWriter;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OwnershipWriters;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Notification\IManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for OwnerGroupWriter.
 */
class OwnerGroupWriterTest extends TestCase {

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The authorization writer.
	 *
	 * @var ObjectAuthorizationWriter&MockObject
	 */
	private ObjectAuthorizationWriter&MockObject $authorizationWriter;

	/**
	 * The unit under test.
	 *
	 * @var OwnerGroupWriter
	 */
	private OwnerGroupWriter $writer;

	/**
	 * Wire the writer: groups 'finance' and 'legal' exist.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groups = $this->createMock(IGroupManager::class);
		$this->groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => in_array($gid, ['finance', 'legal'], true));
		$this->authorizationWriter = $this->createMock(ObjectAuthorizationWriter::class);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$this->writer = new OwnerGroupWriter(
			sources: new OwnershipSources(
				directory: new PrincipalDirectory(
					userManager: $this->createMock(IUserManager::class),
					groupManager: $this->groups
				),
				lookup: $blank(ObjectLookup::class)
			),
			writers: new OwnershipWriters(
				ownerWriter: $blank(ObjectOwnerWriter::class),
				authorizationWriter: $this->authorizationWriter,
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				notificationManager: $this->createMock(IManager::class)
			)
		);
	}

	/**
	 * A record whose object carries this authorization block.
	 *
	 * @param array|null $authorization The object's authorization block.
	 *
	 * @return OwnedRecord
	 */
	private function record(?array $authorization): OwnedRecord {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setAuthorization($authorization);
		return new OwnedRecord(register: new Register(), schema: new Schema(), object: $object);
	}

	/**
	 * Expect one authorization write of $block for obj-1.
	 *
	 * @param array $block The block expected to be written.
	 *
	 * @return void
	 */
	private function expectWrite(array $block): void {
		$this->authorizationWriter->expects($this->once())->method('writeAuthorizationBlock')->willReturnCallback(
			function (RegisterSchema $table, AuthorizationAssignment $assignment) use ($block): void {
				$this->assertSame('obj-1', $assignment->objectUuid);
				$this->assertSame($block, $assignment->block);
			}
		);
	}

	/**
	 * Setting a known group adds it to the block, keeps the rest, and updates the object.
	 *
	 * @return void
	 */
	public function testSettingAKnownGroup(): void {
		$record   = $this->record(['read' => ['staff']]);
		$expected = ['read' => ['staff'], 'ownerGroup' => 'finance'];
		$this->expectWrite($expected);
		$this->assertSame($expected, $this->writer->write($record, 'finance'));
		$this->assertSame($expected, $record->object->getAuthorization());
	}

	/**
	 * Replacing the group overwrites the old one.
	 *
	 * @return void
	 */
	public function testReplacingTheGroup(): void {
		$this->expectWrite(['ownerGroup' => 'legal']);
		$this->assertSame(['ownerGroup' => 'legal'], $this->writer->write($this->record(['ownerGroup' => 'finance']), 'legal'));
	}

	/**
	 * Null or an empty name clears the owner group.
	 *
	 * @return void
	 */
	public function testClearingTheGroup(): void {
		$this->authorizationWriter->expects($this->exactly(2))->method('writeAuthorizationBlock');
		$this->assertSame(['read' => ['x']], $this->writer->write($this->record(['ownerGroup' => 'finance', 'read' => ['x']]), null));
		$this->assertSame([], $this->writer->write($this->record(null), ''));
	}

	/**
	 * An unknown group is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnUnknownGroupIsRefused(): void {
		$this->authorizationWriter->expects($this->never())->method('writeAuthorizationBlock');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No such group: ghosts');
		$this->writer->write($this->record([]), 'ghosts');
	}

	/**
	 * The current owner group is the trimmed name, or null when absent or blank.
	 *
	 * @return void
	 */
	public function testCurrent(): void {
		$this->assertSame('finance', $this->writer->current($this->record(['ownerGroup' => ' finance '])->object));
		$this->assertNull($this->writer->current($this->record(['ownerGroup' => '  '])->object));
		$this->assertNull($this->writer->current($this->record(['ownerGroup' => 5])->object));
		$this->assertNull($this->writer->current($this->record(null)->object));
	}
}
