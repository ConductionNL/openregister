<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ResourceWrite;
use OCA\OpenRegister\Controller\Support\WriteAttempt;
use OCA\OpenRegister\Controller\Trait\AnswersResourceWrites;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * The answers for a failed resource write, and the messages of a failed archival write.
 *
 * @covers \OCA\OpenRegister\Controller\Support\ResourceWrite
 * @covers \OCA\OpenRegister\Controller\Support\WriteAttempt
 * @covers \OCA\OpenRegister\Controller\Trait\AnswersResourceWrites
 */
final class ResourceWriteTest extends TestCase {

	/**
	 * The resource's messages name it as a noun and lowercase it after the verb.
	 *
	 * @return void
	 */
	public function testTheMessagesNameTheResourceAndTheWrite(): void {
		$write = new ResourceWrite(noun: 'Agent', verb: 'update');

		$this->assertSame('Agent not found', $write->notFound());
		$this->assertSame('Failed to update agent', $write->failed());
	}//end testTheMessagesNameTheResourceAndTheWrite()

	/**
	 * An id that does not exist is a 404 naming the resource, with or without detail.
	 *
	 * @return void
	 */
	public function testAMissingIdIsA404(): void {
		$error = new DoesNotExistException('row 7');
		$write = new ResourceWrite(noun: 'Configuration', verb: 'delete');

		foreach (['writeFailed', 'writeFailedWithoutDetail'] as $method) {
			$answer = $this->answer(method: $method, error: $error, write: $write);
			$this->assertSame(404, $answer->getStatus(), $method);
			$this->assertSame(['error' => 'Configuration not found'], $answer->getData(), $method);
		}
	}//end testAMissingIdIsA404()

	/**
	 * Any other failure is a 400; only writeFailed adds the failure's own message.
	 *
	 * @return void
	 */
	public function testAnotherFailureIsA400AndOnlyTheDetailedAnswerAddsTheMessage(): void {
		$error = new RuntimeException('name is taken');
		$write = new ResourceWrite(noun: 'Application', verb: 'create');

		$detailed = $this->answer(method: 'writeFailed', error: $error, write: $write);
		$this->assertSame(400, $detailed->getStatus());
		$this->assertSame(['error' => 'Failed to create application: name is taken'], $detailed->getData());

		$plain = $this->answer(method: 'writeFailedWithoutDetail', error: $error, write: $write);
		$this->assertSame(['error' => 'Failed to create application'], $plain->getData());
	}//end testAnotherFailureIsA400AndOnlyTheDetailedAnswerAddsTheMessage()

	/**
	 * An archival write attempt names its action and keeps its log context.
	 *
	 * @return void
	 */
	public function testAWriteAttemptNamesItsActionAndKeepsItsContext(): void {
		$attempt = new WriteAttempt(action: 'release legal hold', context: ['id' => 4]);

		$this->assertSame('Failed to release legal hold', $attempt->failure());
		$this->assertSame(['id' => 4], $attempt->context);
		$this->assertSame([], (new WriteAttempt(action: 'create legal hold'))->context);
	}//end testAWriteAttemptNamesItsActionAndKeepsItsContext()

	/**
	 * The trait's answer for a failure.
	 *
	 * @param string        $method The trait method.
	 * @param Throwable     $error  The failure.
	 * @param ResourceWrite $write  The write.
	 *
	 * @return JSONResponse The answer.
	 */
	private function answer(string $method, Throwable $error, ResourceWrite $write): JSONResponse {
		$host = new class {
			use AnswersResourceWrites {
				writeFailed as public;
				writeFailedWithoutDetail as public;
			}
		};

		return $host->{$method}(error: $error, write: $write);
	}//end answer()
}//end class
