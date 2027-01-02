<?php

/**
 * Unit tests for TimeCapture.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\CapturedTime;
use OCA\OpenRegister\Service\CapturedTimeSpan;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\TimeCapture;
use PHPUnit\Framework\TestCase;

/**
 * What one capture shares: the caller and a stamped link of one kind.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
class TimeCaptureTest extends TestCase {

	/**
	 * A capture for object obj-1 in register 3, schema 4, by alice under commit c-1.
	 *
	 * @return TimeCapture The capture.
	 */
	private function capture(): TimeCapture {
		return new TimeCapture(
			target: (new LinkTarget('obj-1', 3))->inSchema(4),
			time: new CapturedTime(new CapturedTimeSpan(new DateTimeImmutable('2026-11-29 09:15:00', new DateTimeZone('UTC')), 45), 'Notitie', 'Zaak 12'),
			owner: ['alice', 'c-1']
		);
	}//end capture()

	/**
	 * The caller is the first half of the owner pair.
	 *
	 * @return void
	 */
	public function testUidIsTheCaller(): void {
		$capture = $this->capture();

		$this->assertSame('alice', $capture->uid());
		$this->assertSame(['alice', 'c-1'], $capture->owner);
	}//end testUidIsTheCaller()

	/**
	 * A new link carries its kind and name and is stamped for the object and the caller.
	 *
	 * @return void
	 */
	public function testNewLinkIsStampedForTheObjectAndTheCaller(): void {
		$link = $this->capture()->newLink(type: 'task', name: 'Zaak 12');

		$this->assertSame('task', $link->getEntryType());
		$this->assertSame('Zaak 12', $link->getName());
		$this->assertSame('obj-1', $link->getObjectUuid());
		$this->assertSame(3, $link->getRegisterId());
		$this->assertSame(4, $link->getSchemaId());
		$this->assertSame('alice', $link->getLinkedBy());
		$this->assertNotNull($link->getLinkedAt());
		$this->assertNull($link->getId(), 'the link is not saved');
	}//end testNewLinkIsStampedForTheObjectAndTheCaller()
}//end class
