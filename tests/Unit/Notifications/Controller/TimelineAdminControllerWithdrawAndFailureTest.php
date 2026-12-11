<?php

/**
 * TimelineAdminControllerWithdrawAndFailureTest
 *
 * The paths of `TimelineAdminController` no other test entered: every
 * withdraw endpoint refusing a handler before it asks the service, every
 * declare and withdraw endpoint answering an unexpected failure with the one
 * 500 that names nothing of the instance (and logging it), a pattern declared
 * by an administrator, a text block that does not fit, and a withdrawn
 * pattern or text block saying so.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Notifications\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Notifications\Controller\Support\TimelineAdminControllerServices;
use OCA\OpenRegister\Notifications\Controller\TimelineAdminController;
use OCA\OpenRegister\Notifications\Db\ReferencePattern;
use OCA\OpenRegister\Notifications\Service\Timeline\ReferenceService;
use OCA\OpenRegister\Notifications\Service\Timeline\TextBlockService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * TimelineAdminControllerWithdrawAndFailureTest.
 */
class TimelineAdminControllerWithdrawAndFailureTest extends TestCase {
	private TimelineAdminController $controller;
	private IRequest&MockObject $request;
	private TimelineKindService&MockObject $kinds;
	private ReferenceService&MockObject $references;
	private TextBlockService&MockObject $blocks;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->kinds = $this->createMock(TimelineKindService::class);
		$this->references = $this->createMock(ReferenceService::class);
		$this->blocks = $this->createMock(TextBlockService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->controller = new TimelineAdminController(
			$this->request,
			new TimelineAdminControllerServices(
				kinds: $this->kinds,
				references: $this->references,
				blocks: $this->blocks,
				session: new ControllerSession(
					userSession: $this->userSession,
					groupManager: $this->groupManager,
					logger: $this->logger
				)
			)
		);
	}

	private function signIn(bool $isAdmin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($isAdmin === true ? 'admin' : 'handler');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($isAdmin);
	}

	/**
	 * Each withdraw endpoint with the service method it must not reach for a handler.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function withdrawEndpoints(): array {
		return [
			'kind'       => ['withdrawKind', 'kinds', 'withdraw'],
			'pattern'    => ['withdrawPattern', 'references', 'withdrawPattern'],
			'text block' => ['withdrawTextBlock', 'blocks', 'withdrawBlock'],
		];
	}

	#[DataProvider('withdrawEndpoints')]
	public function testAHandlerMayNotWithdrawAndTheServiceIsNotAsked(string $endpoint, string $service, string $method): void {
		$this->signIn(false);
		$this->{$service}->expects($this->never())->method($method);

		$response = $this->controller->{$endpoint}('x');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('Only an administrator declares what the timeline can carry', $response->getData()['message']);
	}

	#[DataProvider('withdrawEndpoints')]
	public function testAnAnonymousCallerMayNotWithdraw(string $endpoint, string $service, string $method): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->groupManager->expects($this->never())->method('isAdmin');
		$this->{$service}->expects($this->never())->method($method);

		$this->assertSame(401, $this->controller->{$endpoint}('x')->getStatus());
	}

	#[DataProvider('withdrawEndpoints')]
	public function testAFailingWithdrawalAnswersFiveHundredAndIsLogged(string $endpoint, string $service, string $method): void {
		$this->signIn(true);
		$this->{$service}->method($method)->willThrowException(new RuntimeException('table oc_openregister_x is gone'));
		$this->logger->expects($this->once())->method('error')
			->with('[TimelineAdminController] '.$endpoint.' failed', $this->callback(
				static fn (array $context): bool => $context['exception'] instanceof RuntimeException
			));

		$response = $this->controller->{$endpoint}('x');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['message' => 'The declaration could not be written'], $response->getData());
	}

	/**
	 * Each withdraw endpoint that answers success, with the service that withdraws.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function withdrawnEndpoints(): array {
		return [
			'pattern'    => ['withdrawPattern', 'references', 'withdrawPattern'],
			'text block' => ['withdrawTextBlock', 'blocks', 'withdrawBlock'],
		];
	}

	#[DataProvider('withdrawnEndpoints')]
	public function testWithdrawingWhatIsThereSaysSo(string $endpoint, string $service, string $method): void {
		$this->signIn(true);
		$this->{$service}->expects($this->once())->method($method)->with('zaaknummer')->willReturn(true);

		$response = $this->controller->{$endpoint}('zaaknummer');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['withdrawn' => true], $response->getData());
	}

	/**
	 * Each declare endpoint with the service that declares.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function declareEndpoints(): array {
		return [
			'pattern'    => ['declarePattern', 'references', 'declarePattern'],
			'text block' => ['declareTextBlock', 'blocks', 'declareBlock'],
		];
	}

	#[DataProvider('declareEndpoints')]
	public function testAFailingDeclarationAnswersFiveHundredAndIsLogged(string $endpoint, string $service, string $method): void {
		$this->signIn(true);
		$this->request->method('getParams')->willReturn(['slug' => 'x']);
		$this->{$service}->method($method)->willThrowException(new RuntimeException('SQLSTATE[42S02] secret_table'));
		$this->logger->expects($this->once())->method('error')
			->with('[TimelineAdminController] '.$endpoint.' failed', $this->anything());

		$response = $this->controller->{$endpoint}();

		$this->assertSame(500, $response->getStatus());
		$this->assertStringNotContainsString('secret_table', json_encode($response->getData()));
	}

	public function testATextBlockThatDoesNotFitIsABadRequestNamingTheField(): void {
		$this->signIn(true);
		$this->request->method('getParams')->willReturn(['slug' => 'ontvangst']);
		$this->blocks->method('declareBlock')
			->willThrowException(new TimelineValidationException(['body' => 'A text block needs a body']));
		$this->logger->expects($this->never())->method('error');

		$response = $this->controller->declareTextBlock();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			['message' => 'A text block needs a body', 'errors' => ['body' => 'A text block needs a body']],
			$response->getData()
		);
	}

	public function testAnAdministratorDeclaresAPatternFromTheRequest(): void {
		$this->signIn(true);
		$params = ['slug' => 'zaaknummer', 'pattern' => 'Z-\d{4}'];
		$this->request->method('getParams')->willReturn($params);

		$pattern = new ReferencePattern();
		$pattern->setSlug('zaaknummer');
		$pattern->setPattern('Z-\d{4}');
		$this->references->expects($this->once())->method('declarePattern')->with($params)->willReturn($pattern);

		$response = $this->controller->declarePattern();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('zaaknummer', $response->getData()['slug']);
		$this->assertSame('Z-\d{4}', $response->getData()['pattern']);
	}
}
