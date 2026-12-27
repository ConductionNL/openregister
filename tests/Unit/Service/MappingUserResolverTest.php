<?php

/**
 * `resolveUser`: account id, then email, then display name, and only a single match.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Listener\MappingUserFunctionsListener;
use OCA\OpenRegister\Service\MappingUserResolver;
use OCA\OpenRegister\Service\RegisterMappingFunctionsEvent;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */
final class MappingUserResolverTest extends TestCase {

	/**
	 * The directory: uid => [display name, email, enabled].
	 *
	 * @var array<string, array{0: string, 1: string, 2: bool}>
	 */
	private const DIRECTORY = [
		'jdoe' => ['Jane Doe', 'jane@example.org', true],
		'jsmith' => ['John Smith', 'john@example.org', true],
		'jsmith2' => ['John Smith', 'john.smith@example.org', true],
		'left' => ['Former Colleague', 'former@example.org', false],
		'noaddress' => ['No Address', '', true],
	];

	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn(self::DIRECTORY[$uid][0]);
		$user->method('isEnabled')->willReturn(self::DIRECTORY[$uid][2]);
		$user->method('getEMailAddress')->willReturn(self::DIRECTORY[$uid][1] === '' ? null : self::DIRECTORY[$uid][1]);

		return $user;
	}

	private function resolver(): MappingUserResolver {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => isset(self::DIRECTORY[$uid]) ? $this->user($uid) : null);
		$users->method('getByEmail')->willReturnCallback(fn (string $email): array => array_values(array_map(
			fn (string $uid): IUser => $this->user($uid),
			array_keys(array_filter(self::DIRECTORY, static fn (array $row): bool => strcasecmp($row[1], $email) === 0))
		)));
		$users->method('searchDisplayName')->willReturnCallback(fn (string $name): array => array_values(array_map(
			fn (string $uid): IUser => $this->user($uid),
			array_keys(array_filter(self::DIRECTORY, static fn (array $row): bool => stripos($row[0], $name) !== false))
		)));

		return new MappingUserResolver($users);
	}

	public function testAnAccountIdResolvesToItself(): void {
		$this->assertSame('jdoe', $this->resolver()->resolve('jdoe'));
	}

	public function testAnEmailAddressResolvesToItsAccount(): void {
		$this->assertSame('jdoe', $this->resolver()->resolve(' jane@example.org '));
	}

	public function testADisplayNameResolvesIgnoringCase(): void {
		$this->assertSame('jdoe', $this->resolver()->resolve('jane doe'));
	}

	public function testANameTwoPeopleShareResolvesToNobody(): void {
		$this->assertNull($this->resolver()->resolve('John Smith'));
	}

	public function testADisabledAccountIsNotAnswered(): void {
		$this->assertNull($this->resolver()->resolve('left'));
		$this->assertNull($this->resolver()->resolve('former@example.org'));
	}

	public function testTheFallbackAnswersWhenNothingMatches(): void {
		$this->assertSame('ex-unknown', $this->resolver()->resolve('nobody@example.org', 'ex-unknown'));
		$this->assertNull($this->resolver()->resolve(''));
		$this->assertNull($this->resolver()->resolve(['not', 'a', 'name']));
	}

	public function testTheListenerRegistersAndAllowlistsResolveUser(): void {
		$event = new RegisterMappingFunctionsEvent();
		(new MappingUserFunctionsListener($this->resolver()))->handle($event);

		$this->assertSame(['resolveUser', 'userEmail'], $event->getAllowedNames());
		$this->assertSame('jdoe', ($event->getFunctions()[0]->getCallable())('jane@example.org'));
	}

	public function testUserEmailGivesTheAccountsAddress(): void {
		$this->assertSame('jane@example.org', $this->resolver()->email(' jdoe '));
	}

	public function testUserEmailIsNullWithoutAnAddressOrAccount(): void {
		$this->assertNull($this->resolver()->email('noaddress'));
		$this->assertNull($this->resolver()->email('nobody'));
		$this->assertNull($this->resolver()->email('left'));
		$this->assertNull($this->resolver()->email(''));
		$this->assertNull($this->resolver()->email(['jdoe']));
	}

	public function testTheListenerRegistersUserEmail(): void {
		$event = new RegisterMappingFunctionsEvent();
		(new MappingUserFunctionsListener($this->resolver()))->handle($event);

		$this->assertSame('john@example.org', ($event->getFunctions()[1]->getCallable())('jsmith'));
	}
}
