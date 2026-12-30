<?php

/**
 * XwikiLinkService: a container answer that is no provider, a page without space, and a row without provider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\XwikiLink;
use OCA\OpenRegister\Db\XwikiLinkMapperInterface;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\XwikiLinkService;
use OCA\OpenRegister\Service\XwikiPageDraft;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\XwikiLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\XwikiPageDraft::class)]
#[UsesClass(\OCA\OpenRegister\Db\XwikiLink::class)]
final class XwikiLinkServiceEdgesTest extends TestCase {

	/**
	 * The service with a signed-in user and a container answering the given value for the provider.
	 *
	 * @param mixed $provider What the container answers for the provider
	 *
	 * @return XwikiLinkService
	 */
	private function service(mixed $provider): XwikiLinkService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(XwikiProvider::class)->willReturn($provider);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new XwikiLinkService(
			$this->createMock(XwikiLinkMapperInterface::class),
			$container,
			new LinkServiceRuntime($this->createMock(IAppManager::class), $session, $this->createMock(LoggerInterface::class))
		);
	}//end service()

	/**
	 * A container answer that is no XWiki provider means no provider, and so no linked row.
	 *
	 * @return void
	 */
	public function testANonProviderAnswerMeansNoRow(): void {
		$service = $this->service(new \stdClass());

		$this->assertNull((new \ReflectionMethod(XwikiLinkService::class, 'getProvider'))->invoke($service));
		$this->assertNull((new \ReflectionMethod(XwikiLinkService::class, 'fetchLinkedRow'))->invoke($service, new XwikiLink()));
	}//end testANonProviderAnswerMeansNoRow()

	/**
	 * A page with a title but a blank space is refused with 400.
	 *
	 * @return void
	 */
	public function testABlankSpaceIsRefused(): void {
		try {
			$this->service(new \stdClass())->createAndLinkPage(
				new LinkTarget(objectUuid: 'obj-1', registerId: 1),
				new XwikiPageDraft(space: '  ', title: 'Notulen')
			);
			$this->fail('A blank space was accepted.');
		} catch (Exception $e) {
			$this->assertSame('Space is required', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}//end testABlankSpaceIsRefused()
}//end class
