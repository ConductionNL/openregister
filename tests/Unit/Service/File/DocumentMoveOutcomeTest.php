<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use PHPUnit\Framework\TestCase;

/**
 * A refusal marks a real move refused, but leaves a dry run a dry run.
 */
final class DocumentMoveOutcomeTest extends TestCase {

	/**
	 * A dry run collects refusals and stays a dry run.
	 *
	 * @return void
	 */
	public function testDryRunKeepsItsState(): void {
		$outcome = new DocumentMoveOutcome(registerId: 3, name: 'Zaken');

		$this->assertFalse($outcome->isRefused());
		$outcome->refuse(reason: 'a share points into the folder');
		$outcome->refuse(reason: 'a file is locked');

		$this->assertTrue($outcome->isRefused());
		$this->assertSame(DocumentMoveOutcome::DRY_RUN, $outcome->state);
		$this->assertSame(['a share points into the folder', 'a file is locked'], $outcome->refusals);
	}//end testDryRunKeepsItsState()

	/**
	 * A refusal of a real move turns it refused.
	 *
	 * @return void
	 */
	public function testARealMoveBecomesRefused(): void {
		$outcome = new DocumentMoveOutcome(registerId: 3, name: 'Zaken', state: DocumentMoveOutcome::SWITCHED);

		$outcome->refuse(reason: 'the target root is not writable');

		$this->assertSame(DocumentMoveOutcome::REFUSED, $outcome->state);
		$this->assertTrue($outcome->isRefused());
	}//end testARealMoveBecomesRefused()
}//end class
