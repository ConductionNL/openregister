<?php

/**
 * DocumentRegisterMove: the register being moved and the outcome its steps report into.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentRegisterMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a DocumentRegisterMove carries.
 */
#[CoversClass(DocumentRegisterMove::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveOutcome::class)]
class DocumentRegisterMoveTest extends TestCase {

	/**
	 * The pair keeps the very register and outcome it was given, so a refusal through it reaches the run's outcome.
	 *
	 * @return void
	 */
	public function testCarriesTheRegisterAndTheSameOutcome(): void {
		$register = new Register();
		$register->setTitle('Woo');
		$outcome = new DocumentMoveOutcome(registerId: 5, name: 'Woo', state: DocumentMoveOutcome::SWITCHED);

		$move = new DocumentRegisterMove(register: $register, outcome: $outcome);
		$move->outcome->refuse(reason: 'the target is full');

		$this->assertSame($register, $move->register);
		$this->assertSame($outcome, $move->outcome);
		$this->assertTrue($outcome->isRefused());
		$this->assertSame(['the target is full'], $outcome->refusals);
	}//end testCarriesTheRegisterAndTheSameOutcome()
}//end class
