<?php

/**
 * Scenario "the catch-all still asks for an account" of apphost-public-pages.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Controller\GenericDashboardController;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Only the public-page action opens without a session; the page and the catch-all keep the login.
 *
 * Nextcloud's security middleware sends a caller without a session to the login for every
 * controller method that does not carry #[PublicPage], so the attribute is what decides
 * whether an anonymous caller gets the shell.
 *
 * @spec openspec/specs/apphost-public-pages/spec.md#scenario-the-catch-all-still-asks-for-an-account
 */
#[CoversClass(GenericDashboardController::class)]
final class CatchAllNeedsASessionTest extends TestCase {

	/**
	 * The actions that serve an app page outside /public/.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function sessionActions(): array {
		return [
			'the page'      => ['page'],
			'the catch-all' => ['catchAll'],
		];
	}//end sessionActions()

	/**
	 * An app page outside /public/ is not opened to a caller with no session.
	 *
	 * @param string $action The controller method.
	 *
	 * @return void
	 */
	#[DataProvider('sessionActions')]
	public function testAPageOutsidePublicKeepsItsLogin(string $action): void {
		$method = new ReflectionMethod(GenericDashboardController::class, $action);

		$this->assertSame(expected: [], actual: $method->getAttributes(name: PublicPage::class));
	}//end testAPageOutsidePublicKeepsItsLogin()

	/**
	 * The public-page action is the one action that opens without a session.
	 *
	 * @return void
	 */
	public function testOnlyThePublicPageActionOpensWithoutASession(): void {
		$method = new ReflectionMethod(GenericDashboardController::class, 'publicPage');

		$this->assertCount(expectedCount: 1, haystack: $method->getAttributes(name: PublicPage::class));
	}//end testOnlyThePublicPageActionOpensWithoutASession()
}//end class
