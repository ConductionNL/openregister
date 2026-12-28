<?php

/**
 * Tests for LinkedFormReader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use DateTime;
use OCA\OpenRegister\Db\FormLink;
use OCA\OpenRegister\Db\FormLinkMapperInterface;
use OCA\OpenRegister\Service\Integration\LinkedFormReader;
use PHPUnit\Framework\TestCase;

/**
 * The reader hands out a link's snapshot and nothing for a missing link.
 *
 * @covers \OCA\OpenRegister\Service\Integration\LinkedFormReader
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedForm
 * @uses   \OCA\OpenRegister\Db\FormLink
 */
final class LinkedFormReaderTest extends TestCase {
	/**
	 * A found link row becomes a snapshot with its hash, title, status and expiry.
	 *
	 * @return void
	 */
	public function testALinkRowBecomesItsSnapshot(): void {
		$row = new FormLink();
		$row->setFormHash('abc');
		$row->setTitle('Intake');
		$row->setStatus('open');
		$expires = new DateTime('2031-05-06T07:08:09+00:00');
		$row->setExpiresAt($expires);
		$rows = $this->createMock(originalClassName: FormLinkMapperInterface::class);
		$rows->expects(self::once())->method('findFormLink')->with('obj-1', 9)->willReturn($row);

		$form = (new LinkedFormReader(formLinks: $rows))->findFormLink(objectUuid: 'obj-1', formId: 9);

		self::assertNotNull(actual: $form);
		self::assertSame(expected: 'abc', actual: $form->formHash);
		self::assertSame(expected: 'Intake', actual: $form->title);
		self::assertSame(expected: 'open', actual: $form->status);
		self::assertSame(expected: $expires, actual: $form->expiresAt);
	}//end testALinkRowBecomesItsSnapshot()

	/**
	 * An object without a link to the form gets no snapshot.
	 *
	 * @return void
	 */
	public function testNoLinkRowGivesNoSnapshot(): void {
		$rows = $this->createMock(originalClassName: FormLinkMapperInterface::class);
		$rows->method('findFormLink')->willReturn(null);

		self::assertNull(actual: (new LinkedFormReader(formLinks: $rows))->findFormLink(objectUuid: 'obj-1', formId: 9));
	}//end testNoLinkRowGivesNoSnapshot()
}//end class
