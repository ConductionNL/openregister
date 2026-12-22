<?php

/**
 * GitHubIssuesController: a cache-less instance refuses, and a GitHub error without a response is no rate limit.
 *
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\GitHubIssuesController;
use OCA\OpenRegister\Controller\Support\GitHubFailureResponses;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Service\Configuration\GitHubGuards;
use OCA\OpenRegister\Service\Configuration\GitHubRequestValidator;
use OCA\OpenRegister\Service\Configuration\RateLimiterService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\GitHubIssuesControllerFactory;
use OCP\AppFramework\Http;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Controller\GitHubIssuesController
 * @uses   \OCA\OpenRegister\Controller\Support\GitHubIssuesDomain
 * @uses   \OCA\OpenRegister\Controller\Support\GitHubIssuesPlatform
 * @uses   \OCA\OpenRegister\Controller\Support\GitHubIssuesControllerServices
 * @uses   \OCA\OpenRegister\Controller\Support\ControllerSession
 */
class GitHubIssuesControllerGuardGapsTest extends TestCase {

	private RateLimiterService&MockObject $rateLimiter;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rateLimiter = $this->createMock(RateLimiterService::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return GitHubIssuesController The controller.
	 */
	private function controller(): GitHubIssuesController {
		return GitHubIssuesControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			githubHandler: $this->createMock(GitHubClientInterface::class),
			guards: $this->createMock(GitHubGuards::class),
			validator: $this->createMock(GitHubRequestValidator::class),
			rateLimiter: $this->rateLimiter,
			userSession: $this->createMock(IUserSession::class),
			cacheFactory: $this->createMock(ICacheFactory::class),
			logger: $this->createMock(LoggerInterface::class),
			groupManager: $this->createMock(IGroupManager::class)
		);
	}//end controller()

	/**
	 * Without a cache backend the endpoints answer 503 rather than run unlimited.
	 *
	 * @return void
	 */
	public function testACachelessInstanceIsRefused(): void {
		$this->rateLimiter->method('isOperational')->willReturn(false);

		$response = (new ReflectionMethod(GitHubIssuesController::class, 'enforceRateLimiterOperational'))->invoke($this->controller());

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'rate_limiter_unavailable'], $response->getData());
	}//end testACachelessInstanceIsRefused()

	/**
	 * An error without a response, or with none attached, is no GitHub rate limit.
	 *
	 * @return void
	 */
	public function testAnErrorWithoutResponseIsNoRateLimit(): void {
		$map      = new ReflectionMethod(GitHubFailureResponses::class, 'mapGitHubRateLimit');
		$failures = new GitHubFailureResponses(logger: $this->createMock(LoggerInterface::class));
		$withoutResponse = new class('no response') extends Exception {
			/**
			 * No response arrived.
			 *
			 * @return null
			 */
			public function getResponse() {
				return null;
			}//end getResponse()
		};

		$this->assertNull($map->invoke($failures, new Exception('plain')));
		$this->assertNull($map->invoke($failures, $withoutResponse));
	}//end testAnErrorWithoutResponseIsNoRateLimit()
}//end class
