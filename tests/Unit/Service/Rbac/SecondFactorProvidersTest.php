<?php

/**
 * SecondFactorProvidersTest
 *
 * Whether an account has a real second-factor provider enabled.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\SecondFactorProviders;
use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\SecondFactorProviders::class)]
final class SecondFactorProvidersTest extends TestCase {

	/**
	 * An enabled provider other than backup codes counts.
	 *
	 * @return void
	 */
	public function testARealProviderCounts(): void {
		$this->assertTrue(condition: $this->providers(states: ['backup_codes' => true, 'totp' => true])->enabledFor(userId: 'alice'));
	}//end testARealProviderCounts()

	/**
	 * Backup codes alone, or a disabled provider, do not count.
	 *
	 * @return void
	 */
	public function testBackupCodesOrADisabledProviderDoNotCount(): void {
		$this->assertFalse(condition: $this->providers(states: ['backup_codes' => true])->enabledFor(userId: 'alice'));
		$this->assertFalse(condition: $this->providers(states: ['totp' => false])->enabledFor(userId: 'alice'));
		$this->assertFalse(condition: $this->providers(states: [])->enabledFor(userId: 'alice'));
	}//end testBackupCodesOrADisabledProviderDoNotCount()

	/**
	 * An unknown account has no provider, and its providers are never asked for.
	 *
	 * @return void
	 */
	public function testAnUnknownAccountHasNone(): void {
		$registry = $this->createMock(originalClassName: IRegistry::class);
		$registry->expects($this->never())->method('getProviderStates');
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn(null);

		$this->assertFalse(condition: (new SecondFactorProviders(registry: $registry, users: $users))->enabledFor(userId: 'ghost'));
	}//end testAnUnknownAccountHasNone()

	/**
	 * A failing read is thrown to the caller, which decides what it means.
	 *
	 * @return void
	 */
	public function testAFailingReadIsThrown(): void {
		$registry = $this->createMock(originalClassName: IRegistry::class);
		$registry->method('getProviderStates')->willThrowException(new RuntimeException('registry down'));
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn($this->createMock(originalClassName: IUser::class));

		$this->expectException(exception: RuntimeException::class);
		(new SecondFactorProviders(registry: $registry, users: $users))->enabledFor(userId: 'alice');
	}//end testAFailingReadIsThrown()

	/**
	 * Providers over a known account with the given provider states.
	 *
	 * @param array<string, bool> $states The provider states.
	 *
	 * @return SecondFactorProviders The providers.
	 */
	private function providers(array $states): SecondFactorProviders {
		$user     = $this->createMock(originalClassName: IUser::class);
		$registry = $this->createMock(originalClassName: IRegistry::class);
		$registry->method('getProviderStates')->with($user)->willReturn($states);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->with('alice')->willReturn($user);

		return new SecondFactorProviders(registry: $registry, users: $users);
	}//end providers()
}//end class
