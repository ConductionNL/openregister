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
		$trail = $this->createMock(ObjectAuditRecorderInterface::class);
		$trail->expects($this->once())->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $entry) use (&$recorded): void {
				$recorded = $entry;
			}
		);
		$object = new ObjectEntity();
		$service = new NoteVersionService($this->createMock(NoteVersionMapper::class), $trail, $this->createMock(IUserManager::class), $this->createMock(LoggerInterface::class));

		$this->assertTrue($service->auditCreate($object, ['id' => '7', 'message' => 'Call the client back']));
		$this->assertSame($object, $recorded->object);
		$this->assertSame('note.created', $recorded->action);
		$this->assertSame(['noteId' => 7, 'message' => 'Call the client back'], $recorded->context);
		// No explicit actor: the recorder attributes the session user.
		$this->assertNull($recorded->actorId);
	}

	public function testALostCreateEntryIsLoggedAsCreatedAndReportedFalse(): void {
		$trail = $this->createMock(ObjectAuditRecorderInterface::class);
		$trail->method('writeObjectEvent')->willThrowException(new RuntimeException('audit table locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[NoteVersionService] Note 7 was created but the audit entry could not be written', $this->arrayHasKey('exception'));
		$service = new NoteVersionService($this->createMock(NoteVersionMapper::class), $trail, $this->createMock(IUserManager::class), $logger);

		$this->assertFalse($service->auditCreate(new ObjectEntity(), ['id' => 7, 'message' => 'x']));
	}
}
