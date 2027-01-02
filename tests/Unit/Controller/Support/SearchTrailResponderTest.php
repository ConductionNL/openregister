<?php

/**
 * SearchTrailResponder: the JSON response of a search-trail builder.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of a helper split out of SearchTrailController.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SearchTrailResponder;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for SearchTrailResponder.
 */
final class SearchTrailResponderTest extends TestCase {

	private SearchTrailResponder $responder;

	protected function setUp(): void {
		$this->responder = new SearchTrailResponder();
	}

	public function testFailureCarriesMessageAndStatus(): void {
		$response = $this->responder->failure(message: 'Bad', status: 400);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Bad'], $response->getData());
		$this->assertSame(500, $this->responder->failure(message: 'x')->getStatus());
	}

	public function testRespondReturnsTheBuiltData(): void {
		$response = $this->responder->respond(build: fn (): array => ['a' => 1], failure: 'Failed: ');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['a' => 1], $response->getData());
	}

	public function testRespondPrefixesTheErrorWhenTheBuilderThrows(): void {
		$response = $this->responder->respond(build: fn () => throw new RuntimeException('boom'), failure: 'Failed: ');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed: boom'], $response->getData());
	}

	public function testRespondOrNotFoundAnswers404ForAMissingTrail(): void {
		$response = $this->responder->respondOrNotFound(build: fn () => throw new DoesNotExistException('gone'), failure: 'Failed: ');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Search trail not found'], $response->getData());
	}

	public function testRespondOrNotFoundAnswers500ForOtherErrors(): void {
		$response = $this->responder->respondOrNotFound(build: fn () => throw new RuntimeException('db'), failure: 'Failed: ');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed: db'], $response->getData());
	}

	public function testRespondUnsuccessfulMarksTheFailure(): void {
		$ok = $this->responder->respondUnsuccessful(build: fn (): array => ['success' => true], failure: 'Failed: ');
		$bad = $this->responder->respondUnsuccessful(build: fn () => throw new RuntimeException('no'), failure: 'Failed: ');

		$this->assertSame(['success' => true], $ok->getData());
		$this->assertSame(500, $bad->getStatus());
		$this->assertSame(['success' => false, 'error' => 'Failed: no'], $bad->getData());
	}
}
