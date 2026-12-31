<?php

/**
 * Tests for HardeningBarController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\HardeningBarController;
use OCA\OpenRegister\Controller\Support\HardeningAdministrator;
use OCA\OpenRegister\Controller\Support\HardeningBarServices;
use OCA\OpenRegister\Controller\Support\HardeningBarStore;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredException;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Making and lifting a bar needs an elevated session, an existing account and a reason.
 */
#[CoversClass(\OCA\OpenRegister\Controller\HardeningBarController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\ElevationRequiredException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\PrincipalBars::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\HardeningAdministrator::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\HardeningBarServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\HardeningBarStore::class)]
class HardeningBarControllerTest extends TestCase {

	/**
	 * A controller over a bars double.
	 *
	 * @param PrincipalBars $bars     The bars.
	 * @param bool          $elevated Whether the session is elevated.
	 * @param string|null   $reason   The reason in the body.
	 *
	 * @return HardeningBarController The controller.
	 */
	private function controller(PrincipalBars $bars, bool $elevated = true, ?string $reason = 'r'): HardeningBarController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap([['reason', null, $reason]]);

		$elevation = $this->createMock(ElevationServiceInterface::class);
		if ($elevated === false) {
			$elevation->method('requireElevated')->willThrowException(new ElevationRequiredException(periodSeconds: 900));
		}

		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);

		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid !== 'ghost');

		return new HardeningBarController(
			request: $request,
			services: new HardeningBarServices(
				bars: new HardeningBarStore(
					bars: $bars,
					users: $users
				),
				admin: new HardeningAdministrator(
					userSession: $session,
					elevation: $elevation
				)
			)
		);
	}//end controller()

	/**
	 * A bar is made by the session's administrator with the body's reason.
	 *
	 * @return void
	 */
	public function testABarIsMadeWithTheReason(): void {
		$bars = $this->createMock(PrincipalBars::class);
		$bars->expects($this->once())->method('bar')->with('piet', 'Onredelijke verzoeken', 'admin')
			->willReturn(['reason' => 'Onredelijke verzoeken', 'barredBy' => 'admin', 'barredAt' => 't']);

		$response = $this->controller(bars: $bars, reason: 'Onredelijke verzoeken')->bar(userId: 'piet');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame('piet', $response->getData()['userId']);
	}//end testABarIsMadeWithTheReason()

	/**
	 * A bar is lifted by the session's administrator, and the answer says so.
	 *
	 * @return void
	 */
	public function testABarIsLiftedByTheAdministrator(): void {
		$bars = $this->createMock(PrincipalBars::class);
		$bars->expects($this->once())->method('lift')->with('piet', 'admin')->willReturn(true);

		$response = $this->controller(bars: $bars)->lift(userId: 'piet');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['userId' => 'piet', 'lifted' => true], $response->getData());
	}//end testABarIsLiftedByTheAdministrator()

	/**
	 * Without elevation, for an unknown account, or without a reason the bar is refused.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$bars = new PrincipalBars(
			appConfig: $this->createMock(\OCP\IAppConfig::class),
			audit: $this->createMock(\OCA\OpenRegister\Service\Hardening\HardeningAuditWriter::class)
		);

		$this->assertSame(403, $this->controller(bars: $bars, elevated: false)->bar(userId: 'piet')->getStatus());
		$this->assertSame(403, $this->controller(bars: $bars, elevated: false)->lift(userId: 'piet')->getStatus());
		$this->assertSame(404, $this->controller(bars: $bars)->bar(userId: 'ghost')->getStatus());
		$this->assertSame(400, $this->controller(bars: $bars, reason: null)->bar(userId: 'piet')->getStatus());
		$this->assertSame(404, $this->controller(bars: $bars)->lift(userId: 'piet')->getStatus());
	}//end testRefusals()

	/**
	 * The bars are listed keyed by account, and an empty list is still a JSON object.
	 *
	 * @return void
	 */
	public function testTheBarsAreListedAsAnObject(): void {
		$bars = $this->createMock(PrincipalBars::class);
		$bars->method('all')->willReturn(['piet' => ['reason' => 'Onredelijke verzoeken']]);
		$response = $this->controller(bars: $bars)->index();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame('{"bars":{"piet":{"reason":"Onredelijke verzoeken"}}}', $response->render());

		$none = $this->createMock(PrincipalBars::class);
		$none->method('all')->willReturn([]);
		$this->assertSame('{"bars":{}}', $this->controller(bars: $none)->index()->render());
	}//end testTheBarsAreListedAsAnObject()
}//end class
