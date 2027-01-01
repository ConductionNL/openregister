<?php

/**
 * Unit tests for AppPrincipalContext.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Service\AppPrincipalContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * The app principal scope: nesting, restore after a throw, invalid app ids.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\AppPrincipalContext::class)]
class AppPrincipalContextTest extends TestCase {

	public function testOutsideAContextNoAppActs(): void {
		$this->assertFalse(AppPrincipalContext::admits(verb: 'create'));

		$this->assertNull(AppPrincipalContext::current());
		$this->assertNull(AppPrincipalContext::principal());
	}//end testOutsideAContextNoAppActs()

	public function testAScopeAdmitsCreateUnlessItsOpenerNamesMoreVerbs(): void {
		$this->assertSame([true, false], AppPrincipalContext::run('portaliq', static fn (): array => [AppPrincipalContext::admits(verb: 'create'), AppPrincipalContext::admits(verb: 'update')]));
		$this->assertSame(
			[true, true, false],
			AppPrincipalContext::run('portaliq', static fn (): array => [AppPrincipalContext::admits(verb: 'read'), AppPrincipalContext::admits(verb: 'update'), AppPrincipalContext::admits(verb: 'delete')], ['read', 'create', 'update'])
		);
	}

	public function testAScopeCannotAdmitDelete(): void {
		$this->expectException(\InvalidArgumentException::class);
		AppPrincipalContext::run('portaliq', static fn (): bool => true, ['delete']);
	}

	public function testInsideAContextTheAppAndItsPrincipalAreNamed(): void {
		$seen = AppPrincipalContext::run(
			'portaliq',
			static fn (): array => [AppPrincipalContext::current(), AppPrincipalContext::principal()]
		);

		$this->assertSame(['portaliq', 'app:portaliq'], $seen);
		$this->assertNull(AppPrincipalContext::current());
	}//end testInsideAContextTheAppAndItsPrincipalAreNamed()

	public function testNestedContextsApplyTheInnermostApp(): void {
		$seen = AppPrincipalContext::run(
			'portaliq',
			static fn (): array => [
				AppPrincipalContext::run('learniq', static fn (): ?string => AppPrincipalContext::current()),
				AppPrincipalContext::current(),
			]
		);

		$this->assertSame(['learniq', 'portaliq'], $seen);
	}//end testNestedContextsApplyTheInnermostApp()

	public function testAThrowRestoresThePreviousApp(): void {
		$outer = AppPrincipalContext::run(
			'portaliq',
			static function (): ?string {
				try {
					AppPrincipalContext::run(
						'learniq',
						static function (): void {
							throw new RuntimeException('write failed');
						}
					);
				} catch (RuntimeException $e) {
					// Expected.
				}

				return AppPrincipalContext::current();
			}
		);

		$this->assertSame('portaliq', $outer);
		$this->assertNull(AppPrincipalContext::current());
	}//end testAThrowRestoresThePreviousApp()

	public function testThePrincipalIsAlwaysPrefixedSoItNeverNamesAPseudoGroup(): void {
		$this->assertSame('app:public', AppPrincipalContext::run('public', static fn (): ?string => AppPrincipalContext::principal()));
	}//end testThePrincipalIsAlwaysPrefixedSoItNeverNamesAPseudoGroup()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function invalidAppIds(): array {
		return [
			'empty'        => [''],
			'prefixed'     => ['app:portaliq'],
			'upper case'   => ['PortalIQ'],
			'wildcard'     => ['*'],
			'leading digit' => ['1app'],
			'trailing newline' => ["portaliq\n"],
			'a hyphen'     => ['portal-iq'],
			'65 characters' => ['a' . str_repeat(string: 'b', times: 64)],
		];
	}//end invalidAppIds()

	/**
	 * A lower-case letter, then up to 63 letters, digits or underscores.
	 *
	 * @return void
	 */
	public function testTheLongestValidAppIdIsSixtyFourCharacters(): void {
		$this->assertTrue(AppPrincipalContext::isValidAppId(appId: 'a' . str_repeat(string: 'b', times: 63)));
		$this->assertTrue(AppPrincipalContext::isValidAppId(appId: 'open_register2'));
		$this->assertTrue(AppPrincipalContext::isValidAppId(appId: 'a'));
	}//end testTheLongestValidAppIdIsSixtyFourCharacters()

	#[DataProvider('invalidAppIds')]
	public function testAnInvalidAppIdIsRefusedBeforeTheCallableRuns(string $appId): void {
		$ran = false;
		try {
			AppPrincipalContext::run(
				$appId,
				static function () use (&$ran): void {
					$ran = true;
				}
			);
			$this->fail('Expected the app id to be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('"' . $appId . '"', $e->getMessage());
		}

		$this->assertFalse($ran);
		$this->assertNull(AppPrincipalContext::current());
	}//end testAnInvalidAppIdIsRefusedBeforeTheCallableRuns()

	/**
	 * A static scope: its constructor is private, so it cannot be built from
	 * outside, and running it on a bare instance does nothing.
	 *
	 * @return void
	 */
	public function testItIsAStaticScopeThatCannotBeConstructed(): void {
		$reflection = new ReflectionClass(AppPrincipalContext::class);
		$constructor = $reflection->getConstructor();
		$this->assertNotNull($constructor);
		$this->assertTrue($constructor->isPrivate());
		$this->assertNull($constructor->invoke($reflection->newInstanceWithoutConstructor()));

		$this->expectException(\Error::class);
		$this->expectExceptionMessage('private OCA\OpenRegister\Service\AppPrincipalContext::__construct()');
		new AppPrincipalContext();
	}//end testItIsAStaticScopeThatCannotBeConstructed()
}//end class
