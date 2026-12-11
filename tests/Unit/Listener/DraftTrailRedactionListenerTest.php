<?php

/**
 * A removed draft's audit values are redacted; a soft delete and other events are not.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\DraftDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Archival\DraftTrailRedactionListener;
use OCA\OpenRegister\Service\Archival\DraftTrailRedaction;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Archival\DraftTrailRedactionListener
 * @uses   \OCA\OpenRegister\Event\ObjectDeletedEvent
 * @uses   \OCA\OpenRegister\Event\AbstractObjectEntityEvent
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Event\ObjectUpdatedEvent
 */
class DraftTrailRedactionListenerTest extends TestCase {

	public function testAPermanentDraftDeleteRedactsTheDraft(): void {
		$draft     = new ObjectEntity();
		$redaction = $this->createMock(DraftTrailRedaction::class);
		$redaction->expects($this->once())->method('redact')->with($draft)->willReturn(true);

		(new DraftTrailRedactionListener($redaction))->handle(new DraftDeletedEvent($draft));
	}//end testAPermanentDraftDeleteRedactsTheDraft()

	public function testASoftDeleteKeepsTheTrail(): void {
		$redaction = $this->createMock(DraftTrailRedaction::class);
		$redaction->expects($this->never())->method('redact');

		(new DraftTrailRedactionListener($redaction))->handle((new DraftDeletedEvent(new ObjectEntity()))->asSoft());
	}//end testASoftDeleteKeepsTheTrail()

	public function testAnotherEventIsIgnored(): void {
		$redaction = $this->createMock(DraftTrailRedaction::class);
		$redaction->expects($this->never())->method('redact');

		(new DraftTrailRedactionListener($redaction))->handle(new ObjectUpdatedEvent(new ObjectEntity(), new ObjectEntity()));
	}//end testAnotherEventIsIgnored()
}//end class
