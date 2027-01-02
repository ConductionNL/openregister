<?php

/**
 * AccessLinkController: an update by nobody, a password from the header, and capabilities that are no list.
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

use OCA\OpenRegister\Controller\AccessLinkController;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader;
use OCA\OpenRegister\Service\Sharing\AccessLinkActs;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubjectLinks;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AccessLinkControllerFactory;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\AccessLinkController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AccessLinkControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AccessLinkDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AccessLinkPublishing::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AccessLinkPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectShareLinkThrottle::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AccessLinkControllerParamsTest extends TestCase {

	private IRequest&MockObject $request;

	private IUserSession&MockObject $session;

	private AccessLinkService&MockObject $links;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->links   = $this->createMock(AccessLinkService::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return AccessLinkController The controller.
	 */
	private function controller(): AccessLinkController {
		return AccessLinkControllerFactory::create(
			'openregister',
			$this->request,
			$this->links,
			$this->createMock(AccessLinkReader::class),
			$this->createMock(AccessLinkMintGuard::class),
			$this->createMock(AccessLinkActs::class),
			$this->session,
			$this->createMock(IThrottler::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(AccessLinkSubjectLinks::class)
		);
	}//end controller()

	/**
	 * An update by nobody signed in is a 404, and no link is touched.
	 *
	 * @return void
	 */
	public function testAnUpdateByNobodyIsNotFound(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->links->expects($this->never())->method($this->anything());

		$response = $this->controller()->update(7);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Not Found'], $response->getData());
	}//end testAnUpdateByNobodyIsNotFound()

	/**
	 * A password in the header is taken as given, trimmed, before any body parameter.
	 *
	 * @return void
	 */
	public function testAHeaderPasswordWins(): void {
		$this->request->method('getHeader')->with('X-OpenRegister-Link-Password')->willReturn('  geheim ');
		$this->request->expects($this->never())->method('getParam');

		$this->assertSame('geheim', (new ReflectionMethod(AccessLinkController::class, 'password'))->invoke($this->controller()));
	}//end testAHeaderPasswordWins()

	/**
	 * Capabilities that are neither a list nor text are none.
	 *
	 * @return void
	 */
	public function testCapabilitiesThatAreNoListAreNone(): void {
		$this->request->method('getParam')->with('capabilities', [])->willReturn(42);

		$this->assertSame([], (new ReflectionMethod(AccessLinkController::class, 'capabilitiesParam'))->invoke($this->controller()));
	}//end testCapabilitiesThatAreNoListAreNone()
}//end class
