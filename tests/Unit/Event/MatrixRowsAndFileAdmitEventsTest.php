<?php

/**
 * Direct tests for MatrixRowsRequestedEvent, FileRestrictionAdmitEvent and ViewUpdatedEvent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\FileRestrictionAdmitEvent;
use OCA\OpenRegister\Event\MatrixRowsRequestedEvent;
use OCA\OpenRegister\Event\ViewUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Event\MatrixRowsRequestedEvent::class)]
#[CoversClass(\OCA\OpenRegister\Event\FileRestrictionAdmitEvent::class)]
#[CoversClass(\OCA\OpenRegister\Event\ViewUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class MatrixRowsAndFileAdmitEventsTest extends TestCase {

	/**
	 * Only array rows are kept, each remembering the trimmed app id that answered it.
	 *
	 * @return void
	 */
	public function testRowsKeepWhoAnsweredThem(): void {
		$schema = new Schema();
		$event  = new MatrixRowsRequestedEvent($schema, 'risico');

		$event->addRows([['id' => 1], 'not a row', ['id' => 2]], ' dossiq ');
		$event->addRows([['id' => 3]]);

		$this->assertSame($schema, $event->getSchema());
		$this->assertSame('risico', $event->getProvider());
		$this->assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $event->getRows());
		$this->assertSame('dossiq', $event->answeredBy(0));
		$this->assertSame('dossiq', $event->answeredBy(1));
		$this->assertSame('', $event->answeredBy(2));
		$this->assertSame('', $event->answeredBy(3));
		$this->assertSame('', $event->answeredBy(-1));
	}//end testRowsKeepWhoAnsweredThem()

	/**
	 * A fresh request has no rows.
	 *
	 * @return void
	 */
	public function testAFreshRequestHasNoRows(): void {
		$event = new MatrixRowsRequestedEvent(new Schema(), 'risico');

		$this->assertSame([], $event->getRows());
		$this->assertSame('', $event->answeredBy(0));
	}//end testAFreshRequestHasNoRows()

	/**
	 * A restricted file starts refused; admit() admits it and stops other listeners.
	 *
	 * @return void
	 */
	public function testAdmitAdmitsAndStopsPropagation(): void {
		$event = new FileRestrictionAdmitEvent(42, 'alice', ['level' => 'vertrouwelijk']);

		$this->assertSame(42, $event->getFileId());
		$this->assertSame('alice', $event->getUserId());
		$this->assertSame(['level' => 'vertrouwelijk'], $event->getRestriction());
		$this->assertFalse($event->isAdmitted());
		$this->assertFalse($event->isPropagationStopped());

		$event->admit();

		$this->assertTrue($event->isAdmitted());
		$this->assertTrue($event->isPropagationStopped());
	}//end testAdmitAdmitsAndStopsPropagation()

	/**
	 * The view of an update is the new one; the old one stays reachable.
	 *
	 * @return void
	 */
	public function testAViewUpdateCarriesBothViews(): void {
		$new   = $this->createMock(ViewInterface::class);
		$old   = $this->createMock(ViewInterface::class);
		$event = new ViewUpdatedEvent($new, $old);

		$this->assertSame($new, $event->getView());
		$this->assertSame($new, $event->getNewView());
		$this->assertSame($old, $event->getOldView());
	}//end testAViewUpdateCarriesBothViews()
}//end class
