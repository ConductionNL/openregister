<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ConsumersController;
use OCA\OpenRegister\Controller\Support\ConsumersControllerServices;
use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Consumer\ConsumerSecretMask;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConsumersControllerTest extends TestCase {
	private ConsumersController $controller;
	private IRequest&MockObject $request;
	private ConsumerMapper&MockObject $consumerMapper;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->consumerMapper = $this->createMock(ConsumerMapper::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(function (string $text) {
			return $text;
		});

		$catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$catalogue->method('verbs')->willReturn(['read', 'update']);

		// The controller reaches the catalogue and the validator through Core's ObjectGrants port.
		$validator = new TokenGrantValidator($catalogue);
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->method('verbs')->willReturnCallback(static fn (): array => $catalogue->verbs());
		$grants->method('tokenGrantRefusal')->willReturnCallback(
			static fn (TokenGrantIssue $issue): ?string => $validator->refusalFor(issue: $issue)
		);

		$this->controller = new ConsumersController(
			$this->request,
			new ConsumersControllerServices(
				$this->consumerMapper,
				$l10n,
				$grants,
				$this->userSession()
			)
		);
	}

	public function testIndexSuccess(): void {
		$consumers = [new Consumer(), new Consumer()];
		$this->consumerMapper->method('findAll')->willReturn($consumers);
		$this->consumerMapper->method('getTotalCallCount')->willReturn(100);

		$result = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('results', $data);
		$this->assertCount(2, $data['results']);
		$this->assertEquals(100, $data['total']);
	}

	public function testShowSuccess(): void {
		$consumer = new Consumer();
		$this->consumerMapper->method('find')->willReturn($consumer);

		$result = $this->controller->show(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testShowNotFound(): void {
		$this->consumerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->show(999);

		$this->assertEquals(404, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('Consumer not found', $data['error']);
	}

	public function testCreateSuccess(): void {
		$this->request->method('getParams')->willReturn([
			'name' => 'Test Consumer',
			'_route' => 'some.route',
		]);

		$consumer = new Consumer();
		$this->consumerMapper->method('createFromArray')->willReturn($consumer);

		$result = $this->controller->create();

		$this->assertEquals(201, $result->getStatus());
	}

	public function testUpdateSuccess(): void {
		$this->request->method('getParams')->willReturn([
			'name' => 'Updated',
			'_route' => 'some.route',
			'id' => 1,
		]);

		$consumer = new Consumer();
		$this->consumerMapper->method('updateFromArray')->willReturn($consumer);

		$result = $this->controller->update(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testUpdateNotFound(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->consumerMapper->method('updateFromArray')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->update(999);

		$this->assertEquals(404, $result->getStatus());
	}

	public function testDestroySuccess(): void {
		$consumer = new Consumer();
		$this->consumerMapper->method('find')->willReturn($consumer);

		$result = $this->controller->destroy(1);

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals([], $result->getData());
	}

	public function testDestroyNotFound(): void {
		$this->consumerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->destroy(999);

		$this->assertEquals(404, $result->getStatus());
	}

	public function testPatchDelegatesToUpdate(): void {
		$this->request->method('getParams')->willReturn([]);
		$consumer = new Consumer();
		$this->consumerMapper->method('updateFromArray')->willReturn($consumer);

		$result = $this->controller->patch(1);

		$this->assertEquals(200, $result->getStatus());
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function refusedGrants(): array {
		return [
			'not an object'  => ['read'],
			'no verbs'       => [['verbs' => [], 'expiresAt' => '2999-01-01T00:00:00+00:00']],
			'unknown verb'   => [['verbs' => ['fly'], 'expiresAt' => '2999-01-01T00:00:00+00:00']],
			'no end date'    => [['verbs' => ['read']]],
			'lapsed'         => [['verbs' => ['read'], 'expiresAt' => '2000-01-01T00:00:00+00:00']],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedGrants')]
	public function testCreateRefusesAGrantThatCannotBeIssued(mixed $grant): void {
		$this->request->method('getParams')->willReturn(['name' => 'c', 'configuration' => ['grant' => $grant]]);
		$this->consumerMapper->expects($this->never())->method('createFromArray');

		$this->assertSame(400, $this->controller->create()->getStatus());
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedGrants')]
	public function testUpdateRefusesAGrantThatCannotBeIssued(mixed $grant): void {
		$this->request->method('getParams')->willReturn(['configuration' => ['grant' => $grant]]);
		$this->consumerMapper->expects($this->never())->method('updateFromArray');

		$this->assertSame(400, $this->controller->update(1)->getStatus());
	}

	/**
	 * The validator's reason for each refusal, as the caller must receive it.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function refusalReasons(): array {
		return [
			'no verbs'      => [['verbs' => [], 'expiresAt' => '2999-01-01T00:00:00+00:00'], 'a grant must name at least one verb'],
			'manage'        => [['verbs' => ['manage'], 'expiresAt' => '2999-01-01T00:00:00+00:00'], '"manage" cannot be granted to a token'],
			'unknown verb'  => [['verbs' => ['read', 'fly'], 'expiresAt' => '2999-01-01T00:00:00+00:00'], '"fly" is not a permission verb this instance knows'],
		];
	}

	/**
	 * @spec openspec/specs/object-access-contract/spec.md#requirement-a-grant-is-validated-before-it-is-issued
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('refusalReasons')]
	public function testTheValidatorsReasonReachesTheCallerOnCreateAndUpdate(array $grant, string $reason): void {
		$this->request->method('getParams')->willReturn(['name' => 'c', 'configuration' => ['grant' => $grant]]);
		$this->consumerMapper->expects($this->never())->method('createFromArray');
		$this->consumerMapper->expects($this->never())->method('updateFromArray');

		foreach ([$this->controller->create(), $this->controller->update(1)] as $response) {
			$this->assertSame(400, $response->getStatus());
			$this->assertStringStartsWith($reason, $response->getData()['error']);
		}
	}

	public function testCreateSavesAGrantThatCanBeIssued(): void {
		$grant = ['verbs' => ['read'], 'expiresAt' => '2999-01-01T00:00:00+00:00'];
		$this->request->method('getParams')->willReturn(['name' => 'c', 'configuration' => ['grant' => $grant]]);
		$this->consumerMapper->expects($this->once())->method('createFromArray')->willReturn(new Consumer());

		$this->assertSame(201, $this->controller->create()->getStatus());
	}

	private function userSession(): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedGrants')]
	public function testUpdateRefusesAGrantUnderTheEnforcedKey(mixed $grant): void {
		$this->request->method('getParams')->willReturn(['authorizationConfiguration' => ['grant' => $grant]]);
		$this->consumerMapper->expects($this->never())->method('updateFromArray');

		$this->assertSame(400, $this->controller->update(1)->getStatus());
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedGrants')]
	public function testCreateRefusesAGrantUnderTheEnforcedKey(mixed $grant): void {
		$this->request->method('getParams')->willReturn(['name' => 'c', 'authorizationConfiguration' => ['grant' => $grant]]);
		$this->consumerMapper->expects($this->never())->method('createFromArray');

		$this->assertSame(400, $this->controller->create()->getStatus());
	}

	public function testUpdateRecordsTheRenewalOfAChangedEndDate(): void {
		$stored = new Consumer();
		$stored->setAuthorizationConfiguration(['grant' => ['verbs' => ['read'], 'expiresAt' => '2998-01-01T00:00:00+00:00'], 'publicKey' => 'k']);
		$this->consumerMapper->method('find')->with(4)->willReturn($stored);

		$grant = ['verbs' => ['read'], 'expiresAt' => '2999-01-01T00:00:00+00:00'];
		$this->request->method('getParams')->willReturn(['authorizationConfiguration' => ['grant' => $grant, 'publicKey' => 'k']]);

		$this->consumerMapper->expects($this->once())->method('updateFromArray')
			->with(4, $this->callback(function (array $data) use ($grant): bool {
				$configuration = $data['authorizationConfiguration'];
				$renewal = $configuration['grantRenewals'][0];

				return $configuration['grant'] === $grant
					&& $configuration['publicKey'] === 'k'
					&& count($configuration['grantRenewals']) === 1
					&& $renewal['by'] === 'admin'
					&& $renewal['from'] === '2998-01-01T00:00:00+00:00'
					&& $renewal['expiresAt'] === '2999-01-01T00:00:00+00:00';
			}))
			->willReturn(new Consumer());

		$this->assertSame(200, $this->controller->update(4)->getStatus());
	}

	public function testUpdateWithoutAGrantDoesNotReadTheStoredConsumer(): void {
		$this->request->method('getParams')->willReturn(['name' => 'renamed']);
		$this->consumerMapper->expects($this->never())->method('find');
		$this->consumerMapper->expects($this->once())->method('updateFromArray')
			->with(4, $this->callback(fn (array $data): bool => array_key_exists('authorizationConfiguration', $data) === false))
			->willReturn(new Consumer());

		$this->assertSame(200, $this->controller->update(4)->getStatus());
	}

	private function hmacConsumer(string $secret): Consumer {
		$consumer = new Consumer();
		$consumer->setAuthorizationType('jwt');
		$consumer->setAuthorizationConfiguration(['algorithm' => 'HS256', 'publicKey' => $secret]);
		return $consumer;
	}

	public function testCreateReturnsTheSecretOnce(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Issuer']);
		$this->consumerMapper->method('createFromArray')->willReturn($this->hmacConsumer('shared-secret'));

		$data = json_decode(json_encode($this->controller->create()->getData()), true);

		$this->assertSame('shared-secret', $data['authorizationConfiguration']['publicKey']);
	}

	public function testShowMasksTheSecret(): void {
		$this->consumerMapper->method('find')->willReturn($this->hmacConsumer('shared-secret'));

		$data = $this->controller->show(1)->getData();

		$this->assertSame(ConsumerSecretMask::MASK, $data['authorizationConfiguration']['publicKey']);
	}

	public function testIndexMasksEverySecret(): void {
		$this->consumerMapper->method('findAll')->willReturn([$this->hmacConsumer('a'), $this->hmacConsumer('b')]);
		$this->consumerMapper->method('getTotalCallCount')->willReturn(2);

		$data = $this->controller->index()->getData();

		$this->assertCount(2, $data['results']);
		foreach ($data['results'] as $consumer) {
			$this->assertSame(ConsumerSecretMask::MASK, $consumer['authorizationConfiguration']['publicKey']);
		}
	}

	public function testUpdateMasksTheSecretInItsResponse(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Renamed']);
		$this->consumerMapper->method('updateFromArray')->willReturn($this->hmacConsumer('shared-secret'));

		$data = $this->controller->update(3)->getData();

		$this->assertSame(ConsumerSecretMask::MASK, $data['authorizationConfiguration']['publicKey']);
	}

	public function testUpdateWithTheMaskKeepsTheStoredSecret(): void {
		$this->request->method('getParams')->willReturn([
			'authorizationConfiguration' => ['algorithm' => 'HS256', 'publicKey' => ConsumerSecretMask::MASK],
		]);
		$this->consumerMapper->method('find')->with(3)->willReturn($this->hmacConsumer('stored-secret'));
		$this->consumerMapper->expects($this->once())
			->method('updateFromArray')
			->with(3, $this->callback(static fn (array $data): bool => $data['authorizationConfiguration']['publicKey'] === 'stored-secret'))
			->willReturn($this->hmacConsumer('stored-secret'));

		$this->assertSame(200, $this->controller->patch(3)->getStatus());
	}

	public function testUpdateWithANewSecretStoresIt(): void {
		$this->request->method('getParams')->willReturn([
			'authorizationConfiguration' => ['algorithm' => 'HS256', 'publicKey' => 'rotated-secret'],
		]);
		$this->consumerMapper->expects($this->never())->method('find');
		$this->consumerMapper->expects($this->once())
			->method('updateFromArray')
			->with(3, $this->callback(static fn (array $data): bool => $data['authorizationConfiguration']['publicKey'] === 'rotated-secret'))
			->willReturn($this->hmacConsumer('rotated-secret'));

		$this->assertSame(200, $this->controller->update(3)->getStatus());
	}

	public function testUpdateWithTheMaskOfAMissingConsumerIsNotFound(): void {
		$this->request->method('getParams')->willReturn([
			'authorizationConfiguration' => ['publicKey' => ConsumerSecretMask::MASK],
		]);
		$this->consumerMapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->consumerMapper->expects($this->never())->method('updateFromArray');

		$this->assertSame(404, $this->controller->update(9)->getStatus());
	}
}
