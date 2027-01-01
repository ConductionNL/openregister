<?php

/**
 * The note-created entry on an object's audit trail: its action, the note's
 * id and text, and a lost entry logged without undoing the note.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\NoteVersionMapper;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Files\Service\NoteVersionService
 * @uses \OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 */
class NoteVersionServiceCreateAuditTest extends TestCase {

	public function testACreatedNoteIsRecordedOnTheObjectWithItsText(): void {
		$recorded = null;
		$trail = $this->createMock(type: ObjectAuditRecorderInterface::class);
		$trail->expects($this->once())->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $entry) use (&$recorded): void {
				$recorded = $entry;
			}
		);
		$object = new ObjectEntity();
		$service = new NoteVersionService(mapper: $this->createMock(type: NoteVersionMapper::class), auditTrail: $trail, userManager: $this->createMock(type: IUserManager::class), logger: $this->createMock(type: LoggerInterface::class));

		$this->assertTrue(condition: $service->auditCreate($object, ['id' => '7', 'message' => 'Call the client back']));
		$this->assertSame(expected: $object, actual: $recorded->object);
		$this->assertSame(expected: 'note.created', actual: $recorded->action);
		$this->assertSame(expected: ['noteId' => 7, 'message' => 'Call the client back'], actual: $recorded->context);
		// No explicit actor: the recorder attributes the session user.
		$this->assertNull(actual: $recorded->actorId);
	}

	public function testALostCreateEntryIsLoggedAsCreatedAndReportedFalse(): void {
		$trail = $this->createMock(type: ObjectAuditRecorderInterface::class);
		$trail->method('writeObjectEvent')->willThrowException(new RuntimeException('audit table locked'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[NoteVersionService] Note 7 was created but the audit entry could not be written', $this->arrayHasKey(key: 'exception'));
		$service = new NoteVersionService(mapper: $this->createMock(type: NoteVersionMapper::class), auditTrail: $trail, userManager: $this->createMock(type: IUserManager::class), logger: $logger);

		$this->assertFalse(condition: $service->auditCreate(new ObjectEntity(), ['id' => 7, 'message' => 'x']));
	}
}
