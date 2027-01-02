<?php

/**
 * Unit test for ViewResponses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\InvalidViewAlertException;
use OCA\OpenRegister\Search\Controller\Support\ViewResponses;
use OCA\OpenRegister\Search\Controller\Support\ViewResponsesInterface;
use OCA\OpenRegister\Search\Controller\Support\ViewWriteChecks;
use OCA\OpenRegister\Search\Controller\Support\ViewWrites;
use OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices;
use OCA\OpenRegister\Search\Controller\ViewsController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The saved-views API answers, reached through ViewResponsesInterface.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
#[CoversClass(ViewResponses::class)]
#[UsesClass(InvalidViewAlertException::class)]
class ViewResponsesTest extends TestCase {
	private function responses(?LoggerInterface $logger = null): ViewResponsesInterface {
		return new ViewResponses(logger: $logger ?? $this->createMock(LoggerInterface::class));
	}

	public function testInvalidSharesJoinsEveryFindingIntoOne400(): void {
		$findings = [['message' => 'Group x does not exist.'], ['message' => 'User y does not exist.']];
		$response = $this->responses()->invalidShares(findings: $findings);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			[
				'error' => 'The view cannot be shared this way: Group x does not exist. User y does not exist.',
				'findings' => $findings,
			],
			$response->getData()
		);
	}

	public function testAnAlertRefusalKeepsItsOwnStatusAndField(): void {
		$response = $this->responses()->refusalFor(e: new InvalidViewAlertException(field: 'alert.recipients', message: 'No recipients.'));

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'No recipients.', 'field' => 'alert.recipients'], $response->getData());
	}

	public function testAnyOtherRefusalIsA400WithItsMessage(): void {
		$response = $this->responses()->refusalFor(e: new InvalidArgumentException('Name is required.'));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Name is required.'], $response->getData());
	}

	public function testForbiddenFieldsAreNamedInA403(): void {
		$response = $this->responses()->forbiddenFields(refused: ['query', 'isPublic']);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(
			['error' => 'You may not change these fields on this view: query, isPublic', 'fields' => ['query', 'isPublic']],
			$response->getData()
		);
	}

	public function testTheFixedAnswersCarryTheirStatus(): void {
		$responses = $this->responses();

		$this->assertSame(401, $responses->unauthenticated()->getStatus());
		$this->assertSame(['error' => 'User not authenticated'], $responses->unauthenticated()->getData());
		$this->assertSame(400, $responses->rangeRequired()->getStatus());
		$this->assertSame(['error' => 'Both start and end (the visible date range) are required'], $responses->rangeRequired()->getData());
		$this->assertSame([404, ['error' => 'View not found']], [$responses->viewNotFound()->getStatus(), $responses->viewNotFound()->getData()]);
	}

	public function testAFailureIsLoggedWithTheViewIdAndAnsweredWith500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[ViewsController] Error updating view',
			$this->callback(static fn (array $context): bool => $context['id'] === 'v-1' && $context['exception'] === 'database gone')
		);

		$response = $this->responses(logger: $logger)->failed(
			what: ['action' => 'updating view', 'error' => 'Failed to update view', 'id' => 'v-1'],
			e: new Exception('database gone')
		);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to update view', 'message' => 'database gone'], $response->getData());
	}

	public function testTheViewsControllerAndItsHelpersHoldTheAnswersThroughTheInterface(): void {
		$holders = [ViewsController::class, ViewWriteChecks::class, ViewWrites::class];
		$this->assertSame(ViewResponsesInterface::class, (string) (new \ReflectionMethod(ViewsControllerServices::class, 'responses'))->getReturnType());
		foreach ($holders as $class) {
			$type = (string) (new \ReflectionProperty($class, 'responses'))->getType();
			$this->assertSame(ViewResponsesInterface::class, $type, $class.'::$responses is typed against the interface');
		}
	}
}
