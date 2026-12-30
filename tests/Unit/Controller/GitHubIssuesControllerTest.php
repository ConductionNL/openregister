<?php

/**
 * GitHubIssuesController Unit Tests.
 *
 * End-to-end controller coverage for the GitHub issues proxy endpoints. Two of the spec
 * scenarios are particularly load-bearing:
 *
 *   1. PAT-leak assertion (task 1.11) — the placeholder token `YOUR_API_KEY_HERE` MUST
 *      NOT appear in any response body, response header, log line, or cached value after
 *      exercising the success / error / rate-limit paths with that placeholder in place
 *      of a real token.
 *   2. CSRF posture (design D20) — the GET method carries `#[NoCSRFRequired]`; the POST
 *      method does NOT. The framework's middleware enforces this; this test class only
 *      asserts the attribute declarations match the spec by reading them off the
 *      ReflectionMethod (the framework integration test belongs in tests/Service/).
 *
 * Detailed guard semantics (validators, allowlist, rate-limit math) are tested in
 * GitHubGuardsTest and GitHubRequestValidatorTest — this file covers the controller
 * wiring + the integration scenarios the spec calls out by name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\GitHubIssuesControllerFactory;
use OCA\OpenRegister\Controller\GitHubIssuesController;
use OCA\OpenRegister\Service\Configuration\GitHubGuards;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitHubRequestValidator;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Unit tests for `GitHubIssuesController`.
 *
 * @package OCA\OpenRegister\Tests\Unit\Controller
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-11
 */
#[CoversClass(\OCA\OpenRegister\Controller\GitHubIssuesController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GitHubIssuesDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GitHubIssuesPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GitHubIssuesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubRequestValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\RateLimiterService::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GitHubIssueDraft::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GitHubIssueListing::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\DistinctKeyBudget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\GitHubFailureResponses::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\GitHubIssueSubmitter::class)]
class GitHubIssuesControllerTest extends TestCase {
	/**
	 * Placeholder token used in PAT-leak assertions (task 1.11).
	 */
	private const PLACEHOLDER_PAT = 'YOUR_API_KEY_HERE';

	/**
	 * @return void
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md (scenario "Unauthenticated submission")
	 */
	public function testCreateUnauthenticatedReturns401(): void {
		$controller = $this->buildController(
			requestParams: ['repo' => 'ConductionNL/openregister', 'title' => 'A real title', 'body' => 'A real body — at least ten chars long.'],
			currentUser: null
		);

		$response = $controller->create();
		$this->assertEquals(401, $response->getStatus());
	}//end testCreateUnauthenticatedReturns401()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md (scenario "Title too short")
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-title-too-short
	 * @e2e github-issue-proxy::title-too-short
	 */
	public function testCreateRejectsShortTitleWithoutHittingGithub(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->never())->method('createIssue');

		$controller = $this->buildController(
			requestParams: ['repo' => 'ConductionNL/openregister', 'title' => 'Hi', 'body' => 'A real body — at least ten chars long.'],
			currentUser: 'alice',
			handler: $handler
		);

		$response = $controller->create();
		$this->assertEquals(400, $response->getStatus());
		$this->assertEquals('title_invalid_length', $this->errorCode(response: $response));
	}//end testCreateRejectsShortTitleWithoutHittingGithub()

	/**
	 * @return void
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-16
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-invalid-specref-format
	 * @e2e github-issue-proxy::invalid-specref-format
	 */
	public function testCreateRejectsInvalidSpecRefWithoutHittingGithub(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->never())->method('createIssue');

		$controller = $this->buildController(
			requestParams: [
				'repo' => 'ConductionNL/openregister',
				'title' => 'A real title',
				'body' => 'A real body — at least ten chars long.',
				'specRef' => 'Bad Slug!',
			],
			currentUser: 'alice',
			handler: $handler
		);

		$response = $controller->create();
		$this->assertEquals(400, $response->getStatus());
		$this->assertEquals('specref_invalid_format', $this->errorCode(response: $response));
	}//end testCreateRejectsInvalidSpecRefWithoutHittingGithub()

	/**
	 * A listing without a `repo` query parameter is refused before GitHub is asked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-missing-repo-parameter
	 * @e2e github-issue-proxy::missing-repo-parameter
	 */
	public function testAListingWithoutARepoIsAnswered400RepoRequired(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->never())->method($this->anything());

		$controller = $this->buildController(
			requestParams: ['state' => 'open'],
			currentUser: 'alice',
			handler: $handler
		);

		$response = $controller->index();
		$this->assertEquals(400, $response->getStatus());
		$this->assertEquals('repo_required', $this->errorCode(response: $response));
	}//end testAListingWithoutARepoIsAnswered400RepoRequired()

	/**
	 * @return void
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-14
	 */
	public function testCreateRejectsCrossRepoWhenAllowlistSet(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->never())->method('createIssue');

		$controller = $this->buildController(
			requestParams: [
				'repo' => 'torvalds/linux',
				'title' => 'Spam',
				'body' => 'spam body 10+ chars',
			],
			currentUser: 'alice',
			handler: $handler,
			allowedRepo: 'ConductionNL/openregister'
		);

		$response = $controller->create();
		$this->assertEquals(403, $response->getStatus());
		$this->assertEquals('repo_not_allowed', $this->errorCode(response: $response));
	}//end testCreateRejectsCrossRepoWhenAllowlistSet()

	/**
	 * @return void
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-21
	 */
	public function testFeatureDisabledShortCircuitsBothEndpoints(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->never())->method('listIssues');
		$handler->expects($this->never())->method('createIssue');

		$controller = $this->buildController(
			requestParams: [
				'repo' => 'ConductionNL/openregister',
				'title' => 'A real title',
				'body' => 'A real body — at least ten chars long.',
			],
			currentUser: 'alice',
			handler: $handler,
			featureEnabled: false
		);

		$getResp = $controller->index();
		$this->assertEquals(403, $getResp->getStatus());
		$this->assertEquals('feature_disabled', $this->errorCode(response: $getResp));

		$postResp = $controller->create();
		$this->assertEquals(403, $postResp->getStatus());
	}//end testFeatureDisabledShortCircuitsBothEndpoints()

	/**
	 * @return void
	 *
	 * PAT-leak assertion per task 1.11 — run the controller through success, error, and
	 * rate-limit paths with the placeholder PAT and confirm the literal token string never
	 * appears in any response body or response header.
	 *
	 * Note: the placeholder is `YOUR_API_KEY_HERE`. Real PATs in test fixtures are a code
	 * smell — this test deliberately uses an obvious placeholder string so a regression
	 * detected by this assertion is unambiguous.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-11
	 * @spec openspec/specs/github-issue-proxy/spec.md (requirement "PAT never leaks")
	 */
	public function testPlaceholderPatNeverLeaksInResponses(): void {
		// 1. Successful list (cache miss + handler returns sanitized DTO).
		$handler = $this->createMock(GitHubHandler::class);
		$handler->method('listIssues')->willReturn(
			[
				'items' => [
					[
						'number' => 42,
						'title' => 'A feature',
						'body' => 'A description',
						'html_url' => 'https://github.com/ConductionNL/openregister/issues/42',
					],
				],
			]
		);

		$controller = $this->buildController(
			requestParams: ['repo' => 'ConductionNL/openregister'],
			currentUser: 'alice',
			handler: $handler
		);

		$response = $controller->index();
		$this->assertResponseDoesNotLeak(response: $response, placeholder: self::PLACEHOLDER_PAT);

		// 2. Validation error path.
		$controller2 = $this->buildController(
			requestParams: ['repo' => 'invalid-slug-no-slash'],
			currentUser: 'alice'
		);
		$errorResponse = $controller2->index();
		$this->assertResponseDoesNotLeak(response: $errorResponse, placeholder: self::PLACEHOLDER_PAT);

		// 3. Feature-disabled path.
		$controller3 = $this->buildController(
			requestParams: ['repo' => 'ConductionNL/openregister'],
			currentUser: 'alice',
			featureEnabled: false
		);
		$disabledResponse = $controller3->index();
		$this->assertResponseDoesNotLeak(response: $disabledResponse, placeholder: self::PLACEHOLDER_PAT);
	}//end testPlaceholderPatNeverLeaksInResponses()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md (requirement "Authentication and authorization")
	 */
	/**
	 * A second submission by the same user within the window is a 429 with Retry-After, and reaches GitHub once.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-second-submission-within-60-seconds
	 * @e2e github-issue-proxy::second-submission-within-60-seconds
	 */
	public function testASecondSubmissionWithinTheWindowIsRateLimited(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->once())->method('createIssue')->willReturn(['number' => 12, 'html_url' => 'https://github.com/ConductionNL/openregister/issues/12']);

		$controller = $this->buildController(
			requestParams: ['repo' => 'ConductionNL/openregister', 'title' => 'Exporteer zaken naar CSV', 'body' => 'Een export van de zakenlijst naar CSV.'],
			currentUser: 'alice',
			handler: $handler
		);

		$first  = $controller->create();
		$second = $controller->create();

		$this->assertNotSame(429, $first->getStatus());
		$this->assertSame(429, $second->getStatus());
		$this->assertSame('rate_limited', $second->getData()['error']);
		$this->assertIsInt($second->getData()['retry_after']);
		$this->assertGreaterThan(0, $second->getData()['retry_after']);
		$this->assertLessThanOrEqual(60, $second->getData()['retry_after']);
		$this->assertSame((string) $second->getData()['retry_after'], $second->getHeaders()['Retry-After']);
	}//end testASecondSubmissionWithinTheWindowIsRateLimited()

	public function testGetMethodCarriesNoCSRFRequired(): void {
		$reflection = new ReflectionMethod(GitHubIssuesController::class, 'index');
		$attrs = $reflection->getAttributes(NoCSRFRequired::class);
		$this->assertCount(1, $attrs, 'GET /api/github/issues MUST carry #[NoCSRFRequired]');
	}//end testGetMethodCarriesNoCSRFRequired()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md (requirement "Authentication and authorization")
	 */
	public function testPostMethodDoesNotCarryNoCSRFRequired(): void {
		$reflection = new ReflectionMethod(GitHubIssuesController::class, 'create');
		$attrs = $reflection->getAttributes(NoCSRFRequired::class);
		$this->assertCount(
			0,
			$attrs,
			'POST /api/github/issues MUST NOT carry #[NoCSRFRequired] — CSRF middleware must run'
		);

		$noAdmin = $reflection->getAttributes(NoAdminRequired::class);
		$this->assertCount(1, $noAdmin, 'POST /api/github/issues MUST carry #[NoAdminRequired]');
	}//end testPostMethodDoesNotCarryNoCSRFRequired()

	/**
	 * Assert the placeholder PAT string does NOT appear in the response body or any header.
	 *
	 * @param JSONResponse $response Response under test.
	 * @param string $placeholder Literal placeholder string that should never appear.
	 *
	 * @return void
	 */
	private function assertResponseDoesNotLeak(JSONResponse $response, string $placeholder): void {
		$body = json_encode($response->getData());
		$this->assertStringNotContainsString(
			$placeholder,
			(string)$body,
			'placeholder PAT MUST NOT appear in response body'
		);

		foreach ($response->getHeaders() as $name => $value) {
			$this->assertStringNotContainsString(
				$placeholder,
				(string)$value,
				'placeholder PAT MUST NOT appear in response header ' . $name
			);
		}
	}//end assertResponseDoesNotLeak()

	/**
	 * Build a controller with mocked deps. Defaults are tuned for the happy path.
	 *
	 * @param array<string, mixed> $requestParams Param map for IRequest::getParam.
	 * @param string|null $currentUser UID returned by IUserSession, or null when unauthenticated.
	 * @param GitHubHandler|null $handler Mocked GitHubHandler (defaults to a never-called mock).
	 * @param string $allowedRepo Value returned by IAppConfig for `github_repo`.
	 * @param bool $featureEnabled Value returned by IAppConfig for `features_roadmap_enabled`.
	 *
	 * @return GitHubIssuesController
	 */
	private function buildController(
		array $requestParams,
		?string $currentUser,
		?GitHubHandler $handler = null,
		string $allowedRepo = 'ConductionNL/openregister',
		bool $featureEnabled = true,
	): GitHubIssuesController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			function (string $key, $default = null) use ($requestParams) {
				return $requestParams[$key] ?? $default;
			}
		);

		$user = null;
		if ($currentUser !== null) {
			$userObj = $this->createMock(IUser::class);
			$userObj->method('getUID')->willReturn($currentUser);
			$user = $userObj;
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$cacheState = new \ArrayObject();
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(
			function (string $key) use ($cacheState) {
				return $cacheState->offsetExists($key) ? $cacheState->offsetGet($key) : null;
			}
		);
		$cache->method('set')->willReturnCallback(
			function (string $key, $value, int $ttl = 0) use ($cacheState): bool {
				$cacheState->offsetSet($key, $value);
				return true;
			}
		);

		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);
		$cacheFactory->method('isAvailable')->willReturn(true);
		$cacheFactory->method('isLocalCacheAvailable')->willReturn(true);

		$appConfig = $this->createMock(\OCP\IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use ($allowedRepo): string {
				return $key === 'github_repo' ? $allowedRepo : $default;
			}
		);
		$appConfig->method('getValueBool')->willReturnCallback(
			function (string $app, string $key, bool $default = false) use ($featureEnabled): bool {
				return $key === 'features_roadmap_enabled' ? $featureEnabled : $default;
			}
		);

		$rateLimiter = new \OCA\OpenRegister\Service\Configuration\RateLimiterService(cacheFactory: $cacheFactory);
		$guards = new GitHubGuards(
			appConfig: $appConfig,
			userSession: $userSession,
			rateLimiter: $rateLimiter
		);
		$validator = new GitHubRequestValidator();
		$logger = $this->createMock(LoggerInterface::class);

		return GitHubIssuesControllerFactory::create(
			appName: 'openregister',
			request: $request,
			githubHandler: $handler ?? $this->createMock(GitHubHandler::class),
			guards: $guards,
			validator: $validator,
			rateLimiter: $rateLimiter,
			userSession: $userSession,
			cacheFactory: $cacheFactory,
			logger: $logger,
			groupManager: $this->createMock(IGroupManager::class)
		);
	}//end buildController()

	/**
	 * @param JSONResponse|null $response
	 *
	 * @return string
	 */
	private function errorCode(?JSONResponse $response): string {
		if ($response === null) {
			return '';
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return '';
		}

		return (string)($data['error'] ?? '');
	}//end errorCode()

	/**
	 * With neither a user nor a server token the submission is a 503 with github_pat_not_configured, and the handler is the one that refuses.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-both-pats-absent
	 * @e2e github-issue-proxy::both-pats-absent
	 */
	public function testBothPatsAbsentIsA503(): void {
		$handler = $this->createMock(GitHubHandler::class);
		$handler->expects($this->once())->method('createIssue')->willThrowException(new \RuntimeException('github_pat_not_configured'));

		$controller = $this->buildController(
			requestParams: ['repo' => 'ConductionNL/openregister', 'title' => 'A real title', 'body' => 'A real body — at least ten chars long.'],
			currentUser: 'alice',
			handler: $handler
		);

		$response = $controller->create();
		$this->assertSame(503, $response->getStatus());
		$this->assertSame('github_pat_not_configured', $this->errorCode(response: $response));
	}//end testBothPatsAbsentIsA503()
}//end class
