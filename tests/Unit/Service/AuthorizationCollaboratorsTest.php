<?php

/**
 * Unit tests for AuthorizationTokens and AuthorizationRequest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Exception\AuthenticationException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TokenAttributionContextInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsumerTokenGrantBinderInterface;
use OCA\OpenRegister\Service\AuthorizationRequest;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\AuthorizationTokens;
use OCA\OpenRegister\Service\UserDirectory;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The token and request collaborators reach AuthorizationService through their value objects.
 */
class AuthorizationCollaboratorsTest extends TestCase {
	/**
	 * Each collaborator lands in its own field, and a left-out one stays null.
	 *
	 * @return void
	 */
	public function testEachCollaboratorKeepsItsOwnField(): void {
		$grants      = $this->createMock(ConsumerTokenGrantBinderInterface::class);
		$attribution = $this->createMock(TokenAttributionContextInterface::class);
		$cache       = $this->createMock(ICacheFactory::class);
		$request     = $this->createMock(IRequest::class);

		$tokens = new AuthorizationTokens(grants: $grants, attribution: $attribution);
		$guard  = new AuthorizationRequest(cacheFactory: $cache, request: $request);

		$this->assertSame([$grants, $attribution], [$tokens->grants, $tokens->attribution]);
		$this->assertSame([$cache, $request], [$guard->cacheFactory, $guard->request]);
		$this->assertSame([null, null], [(new AuthorizationTokens())->grants, (new AuthorizationTokens())->attribution]);
		$this->assertSame([null, null], [(new AuthorizationRequest())->cacheFactory, (new AuthorizationRequest())->request]);
	}//end testEachCollaboratorKeepsItsOwnField()

	/**
	 * The request in the guard decides the OAuth Bearer check: a Bearer request passes.
	 *
	 * @return void
	 */
	public function testTheGuardsRequestCarryingBearerPassesTheOAuthCheck(): void {
		$service = $this->service(request: $this->request(header: 'Bearer abc'));

		$service->authorizeOAuth(header: 'Bearer abc');

		$this->assertNull($service->getResolvedConsumer());
	}//end testTheGuardsRequestCarryingBearerPassesTheOAuthCheck()

	/**
	 * A guard request without a Bearer header is refused, and so is a guard without a request.
	 *
	 * @return void
	 */
	public function testWithoutABearerRequestInTheGuardTheOAuthCheckFailsClosed(): void {
		foreach ([$this->request(header: 'Basic abc'), null] as $request) {
			try {
				$this->service(request: $request)->authorizeOAuth(header: 'Bearer abc');
				$this->fail('The OAuth check passed without a Bearer request.');
			} catch (AuthenticationException $e) {
				$this->assertSame('Not authorized', $e->getMessage());
			}
		}
	}//end testWithoutABearerRequestInTheGuardTheOAuthCheckFailsClosed()

	/**
	 * A request whose Authorization header is the given value.
	 *
	 * @param string $header The Authorization header.
	 *
	 * @return IRequest
	 */
	private function request(string $header): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnMap([['Authorization', $header]]);

		return $request;
	}//end request()

	/**
	 * A service with a signed-in user and the given request in its guard.
	 *
	 * @param IRequest|null $request The current request.
	 *
	 * @return AuthorizationService
	 */
	private function service(?IRequest $request): AuthorizationService {
		$session = $this->createMock(IUserSession::class);
		$session->method('isLoggedIn')->willReturn(true);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		return new AuthorizationService(
			directory: new UserDirectory(session: $session, users: $this->createMock(IUserManager::class), groups: $this->createMock(IGroupManager::class)),
			consumerMapper: $this->createMock(ConsumerMapperInterface::class),
			guard: new AuthorizationRequest(request: $request)
		);
	}//end service()
}//end class
