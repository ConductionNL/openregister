<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\AccessLinkController;
use OCA\OpenRegister\Controller\CalendarFeedController;
use OCA\OpenRegister\Controller\CaseTokenController;
use OCA\OpenRegister\Controller\CredentialOauth2Controller;
use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Controller\FormsController;
use OCA\OpenRegister\Controller\ObjectShareLinkController;
use OCA\OpenRegister\Service\Hardening\ThrottledSurfacesInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each throttled controller writes its throttler action as a literal, so it no
 * longer names the Compliance surface list; this pins every literal to the
 * entry of ThrottledSurfacesInterface it must equal, so the list and the
 * controllers cannot drift apart.
 */
final class ThrottleActionLiteralsTest extends TestCase {

	/**
	 * Controller class => the ThrottledSurfacesInterface::ALL name it throttles under.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function controllers(): array {
		return [
			'access link' => [AccessLinkController::class, 'accessLink'],
			'calendar feed' => [CalendarFeedController::class, 'calendarFeed'],
			'case token' => [CaseTokenController::class, 'caseToken'],
			'oauth2 callback' => [CredentialOauth2Controller::class, 'oauth2Callback'],
			'federation share' => [FederationController::class, 'federationShareToken'],
			'form submit' => [FormsController::class, 'formSubmit'],
			'object share link' => [ObjectShareLinkController::class, 'objectShareLink'],
		];
	}//end controllers()

	/**
	 * The controller's THROTTLE_ACTION is the action the surface list names.
	 *
	 * @param class-string $controller The controller.
	 * @param string       $surface    Its name in ThrottledSurfacesInterface::ALL.
	 *
	 * @return void
	 */
	#[DataProvider('controllers')]
	public function testThrottleActionIsTheListedSurface(string $controller, string $surface): void {
		$this->assertArrayHasKey(key: $surface, array: ThrottledSurfacesInterface::ALL);
		$this->assertSame(expected: ThrottledSurfacesInterface::ALL[$surface], actual: constant(name: $controller.'::THROTTLE_ACTION'));
	}//end testThrottleActionIsTheListedSurface()

	/**
	 * The literals keep the values the controllers carried before (the throttler's stored attempts are keyed on them).
	 *
	 * @return void
	 */
	public function testLiteralsKeepTheirValues(): void {
		$this->assertSame(expected: ThrottledSurfacesInterface::ACCESS_LINK, actual: \OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface::THROTTLE_ACTION);
		$this->assertSame(expected: ThrottledSurfacesInterface::CALENDAR_FEED, actual: CalendarFeedController::THROTTLE_ACTION);
		$this->assertSame(expected: ThrottledSurfacesInterface::CASE_LINK_SURFACE, actual: CaseTokenController::THROTTLE_ACTION);
		$this->assertSame(expected: ThrottledSurfacesInterface::OAUTH2_CALLBACK, actual: CredentialOauth2Controller::THROTTLE_ACTION);
		$this->assertSame(expected: ThrottledSurfacesInterface::FEDERATION_SHARE_SURFACE, actual: FederationController::THROTTLE_ACTION);
		$this->assertSame(expected: ThrottledSurfacesInterface::FORM_SUBMIT, actual: FormsController::THROTTLE_ACTION);
		$this->assertSame(expected: ThrottledSurfacesInterface::OBJECT_SHARE_LINK, actual: ObjectShareLinkController::THROTTLE_ACTION);
	}//end testLiteralsKeepTheirValues()
}//end class
