<?php

/**
 * Tests for LinkedFormRefusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedForm;
use OCA\OpenRegister\Service\Task\LinkedFormRefusal;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * A linked form is refused for its status or its expiry, and usable otherwise.
 *
 * @covers \OCA\OpenRegister\Service\Task\LinkedFormRefusal
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedForm
 */
final class LinkedFormRefusalTest extends TestCase {
	/**
	 * The refusal under test, with a translator that fills in its parameters.
	 *
	 * @return LinkedFormRefusal
	 */
	private function refusal(): LinkedFormRefusal {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new LinkedFormRefusal(l10n: $l10n);
	}//end refusal()

	/**
	 * An archived, closed or draft form is refused and names its status.
	 *
	 * @return void
	 */
	public function testAClosedStatusIsRefused(): void {
		foreach (['archived', 'closed', 'draft'] as $status) {
			$reason = $this->refusal()->reasonFor(link: new LinkedForm(formHash: null, title: null, status: $status, expiresAt: null));
			self::assertSame(expected: 'The form is ' . $status . ' and cannot be filled in.', actual: $reason);
		}
	}//end testAClosedStatusIsRefused()

	/**
	 * An open form past its expiry is refused and names the date.
	 *
	 * @return void
	 */
	public function testAnExpiredFormIsRefused(): void {
		$link = new LinkedForm(formHash: null, title: null, status: 'open', expiresAt: new DateTime('2020-01-02'));

		self::assertSame(expected: 'The form expired on 2020-01-02 and cannot be filled in.', actual: $this->refusal()->reasonFor(link: $link));
	}//end testAnExpiredFormIsRefused()

	/**
	 * An open form, or one without a status, that has not expired is usable.
	 *
	 * @return void
	 */
	public function testAnOpenFormIsUsable(): void {
		$future = new DateTime('+1 year');

		self::assertNull(actual: $this->refusal()->reasonFor(link: new LinkedForm(formHash: null, title: null, status: 'open', expiresAt: $future)));
		self::assertNull(actual: $this->refusal()->reasonFor(link: new LinkedForm(formHash: null, title: null, status: null, expiresAt: null)));
	}//end testAnOpenFormIsUsable()
}//end class
