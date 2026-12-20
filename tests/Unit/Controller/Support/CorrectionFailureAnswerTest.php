<?php

/**
 * A failed correction answers under the status of its cause.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CorrectionFailureAnswer;
use OCA\OpenRegister\Exception\CorrectionRefusedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * 400 for a refusal, 403 for a missing right, 404 for a missing record, an opaque 500 otherwise.
 *
 * @covers \OCA\OpenRegister\Controller\Support\CorrectionFailureAnswer
 */
final class CorrectionFailureAnswerTest extends TestCase {

	/**
	 * Each cause answers under its own status, and only a 500 hides the message.
	 *
	 * @return void
	 */
	public function testEachCauseAnswersUnderItsStatus(): void {
		$answer = new CorrectionFailureAnswer();

		$refused = $answer->respond(error: new CorrectionRefusedException('A correction needs a reason.'));
		$this->assertSame([400, ['error' => 'A correction needs a reason.']], [$refused->getStatus(), $refused->getData()]);

		$forbidden = $answer->respond(error: new NotAuthorizedException('no right'));
		$this->assertSame([403, ['error' => 'no right']], [$forbidden->getStatus(), $forbidden->getData()]);

		$missing = $answer->respond(error: new DoesNotExistException('row 7'));
		$this->assertSame([404, ['error' => 'Object not found']], [$missing->getStatus(), $missing->getData()]);

		$failed = $answer->respond(error: new RuntimeException('SQLSTATE secret detail'));
		$this->assertSame([500, ['error' => 'Internal server error']], [$failed->getStatus(), $failed->getData()]);
	}//end testEachCauseAnswersUnderItsStatus()
}//end class
