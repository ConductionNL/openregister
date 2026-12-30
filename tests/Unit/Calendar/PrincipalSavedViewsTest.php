<?php

/**
 * PrincipalSavedViewsTest
 *
 * A principal's saved views, listed as that principal.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\PrincipalSavedViews;
use OCA\OpenRegister\Kernel\Contracts\NamedUserScopeInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Calendar\PrincipalSavedViews::class)]
final class PrincipalSavedViewsTest extends TestCase {

	/**
	 * The views are listed for the principal's uid, inside the principal's scope.
	 *
	 * @return void
	 */
	public function testListsTheOwnedViewsAsThePrincipal(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');

		$inScope = false;
		$scope   = $this->createMock(originalClassName: NamedUserScopeInterface::class);
		$scope->expects($this->once())->method('run')->with($user)->willReturnCallback(
			static function (IUser $as, callable $work) use (&$inScope): mixed {
				$inScope = true;
				$result  = $work();
				$inScope = false;
				return $result;
			}
		);

		$views = $this->createMock(originalClassName: SavedViewsInterface::class);
		$views->expects($this->once())->method('ownedBy')->with('alice')->willReturnCallback(
			function () use (&$inScope): array {
				$this->assertTrue(condition: $inScope, message: 'the views are listed inside the principal scope');
				return ['view-1'];
			}
		);

		$this->assertSame(expected: ['view-1'], actual: (new PrincipalSavedViews(userScope: $scope, views: $views))->ownedBy(user: $user));
	}//end testListsTheOwnedViewsAsThePrincipal()

	/**
	 * A failing listing is thrown to the caller, which logs it.
	 *
	 * @return void
	 */
	public function testAFailingListingIsThrown(): void {
		$scope = $this->createMock(originalClassName: NamedUserScopeInterface::class);
		$scope->method('run')->willThrowException(new RuntimeException('search down'));

		$this->expectException(exception: RuntimeException::class);
		(new PrincipalSavedViews(userScope: $scope, views: $this->createMock(originalClassName: SavedViewsInterface::class)))
			->ownedBy(user: $this->createMock(originalClassName: IUser::class));
	}//end testAFailingListingIsThrown()
}//end class
