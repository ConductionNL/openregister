<?php

/**
 * MdtoInformatieobjectSupplementEvent: the record it carries and the supplements it refuses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\MdtoInformatieobjectSupplementEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MdtoInformatieobjectSupplementEvent::class)]
#[UsesClass(ObjectEntity::class)]
final class MdtoInformatieobjectSupplementEventTest extends TestCase {

	public function testTheEventCarriesTheRecordItDescribes(): void {
		$record = new ObjectEntity();
		$record->setUuid('u-1');

		$this->assertSame($record, (new MdtoInformatieobjectSupplementEvent($record))->getObject());
	}

	public function testAnEmptySupplementIsRefused(): void {
		$event = new MdtoInformatieobjectSupplementEvent(new ObjectEntity());

		foreach (['', []] as $empty) {
			try {
				$event->addElement('trefwoord', $empty);
				$this->fail('An empty supplement was accepted.');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('An MDTO "trefwoord" supplement needs a value; MDTO never carries an empty element', $e->getMessage());
			}
		}
	}
}
