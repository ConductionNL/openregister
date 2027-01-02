<?php

/**
 * The refusals of a failed task verb unit test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskRefusals;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskMandateRefusedException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every failed verb is translated to the same HTTP refusal, whichever verb failed.
 */
#[CoversClass(TaskRefusals::class)]
#[UsesClass(TaskFormRefusedException::class)]
final class TaskRefusalsTest extends TestCase {

	/**
	 * A form refusal is a 400 that names its fields and its kind beside the message.
	 *
	 * @return void
	 */
	public function testAFormRefusalNamesItsFieldsAndKind(): void {
		$refused  = new TaskFormRefusedException(message: 'Unknown field', kind: 'undeclared', fields: ['note']);
		$response = (new TaskRefusals(logger: null))->refusalFor(failure: $refused, uuid: 't-1', mayRead: static fn (string $uuid): bool => true);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Unknown field', 'fields' => ['note'], 'kind' => 'undeclared'], actual: $response->getData());
	}//end testAFormRefusalNamesItsFieldsAndKind()

	/**
	 * A listed failure answers its own status; a missing task answers the fixed words.
	 *
	 * @return void
	 */
	public function testAListedFailureAnswersItsOwnStatus(): void {
		$refusals = new TaskRefusals(logger: null);
		$mayRead  = static fn (string $uuid): bool => true;

		$conflict = $refusals->refusalFor(failure: new TaskConflictException('Already done'), uuid: 't-1', mayRead: $mayRead);
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $conflict->getStatus());
		$this->assertSame(expected: ['error' => 'Already done'], actual: $conflict->getData());

		$mandate = $refusals->refusalFor(failure: new TaskMandateRefusedException(verb: 'approve', uid: 'anna'), uuid: 't-1', mayRead: $mayRead);
		$this->assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $mandate->getStatus());

		$invalid = $refusals->refusalFor(failure: new TaskValidationException('Bad input'), uuid: null, mayRead: $mayRead);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $invalid->getStatus());

		$missing = $refusals->refusalFor(failure: new DoesNotExistException('row 7 is gone'), uuid: 't-1', mayRead: $mayRead);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
		$this->assertSame(expected: ['error' => 'No such task'], actual: $missing->getData());
	}//end testAListedFailureAnswersItsOwnStatus()

	/**
	 * A denial is a 403 for a caller who may read the task and a 404 for one who may not.
	 *
	 * @return void
	 */
	public function testADenialIsForbiddenForAReaderAndNotFoundForAStranger(): void {
		$refusals = new TaskRefusals(logger: null);
		$denied   = new TaskAccessDeniedException('Not yours');

		$reader = $refusals->refusalFor(failure: $denied, uuid: 't-1', mayRead: static fn (string $uuid): bool => $uuid === 't-1');
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $reader->getStatus());
		$this->assertSame(expected: ['error' => 'Not yours'], actual: $reader->getData());

		$stranger = $refusals->refusalFor(failure: $denied, uuid: 't-2', mayRead: static fn (string $uuid): bool => $uuid === 't-1');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $stranger->getStatus());
		$this->assertSame(expected: ['error' => 'No such task'], actual: $stranger->getData());

		$noTask = $refusals->refusalFor(failure: $denied, uuid: null, mayRead: static fn (string $uuid): bool => false);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $noTask->getStatus());
	}//end testADenialIsForbiddenForAReaderAndNotFoundForAStranger()

	/**
	 * An unlisted failure is logged and answers a 500 that leaves the exception text out.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsLoggedAndAnswersAGeneric500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[TaskController] Task operation failed: SQLSTATE[23000] secret',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 't-1')
		);

		$response = (new TaskRefusals(logger: $logger))->refusalFor(
			failure: new RuntimeException('SQLSTATE[23000] secret'),
			uuid: 't-1',
			mayRead: static fn (string $uuid): bool => true
		);

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The task operation failed. The details are in the server log.'], actual: $response->getData());
	}//end testAnUnexpectedFailureIsLoggedAndAnswersAGeneric500()
}//end class
