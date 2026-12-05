<?php

/**
 * GrantAcceptance: a new grant is accepted for its recipients by core's own auto-accept rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/platform-share-provider/specs/platform-share-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\GrantAcceptance;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class GrantAcceptanceTest extends TestCase {
	/** @var array<string, bool> */
	private array $system = [];

	/** @var array<string, string> */
	private array $userDefault = [];

	/** @var array<int, string> */
	private array $accepted = [];

	private function acceptance(?IGroupManager $groups = null, bool $acceptFails = false): GrantAcceptance {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueBool')->willReturnCallback(
			fn (string $key, bool $default): bool => $this->system[$key] ?? $default
		);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $user, string $app, string $key, string $default): string => $this->userDefault[$user] ?? $default
		);

		$manager = $this->createMock(IManager::class);
		$manager->method('acceptShare')->willReturnCallback(
			function (IShare $share, string $recipient) use ($acceptFails): IShare {
				if ($acceptFails === true) {
					throw new \RuntimeException('database gone');
				}

				$this->accepted[] = $recipient;
				return $share;
			}
		);

		return new GrantAcceptance(
			shareManager: $manager,
			config: $config,
			groups: $groups ?? $this->createMock(IGroupManager::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	private function share(int $type, string $with): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getShareType')->willReturn($type);
		$share->method('getSharedWith')->willReturn($with);

		return $share;
	}

	public function testAUserGrantIsAcceptedForItsRecipient(): void {
		$this->acceptance()->acceptFor(share: $this->share(type: IShare::TYPE_USER, with: 'colleague'));

		$this->assertSame(['colleague'], $this->accepted);
	}

	public function testAGroupGrantIsAcceptedForEveryMember(): void {
		$members = [];
		foreach (['ann', 'bob'] as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$members[] = $user;
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($members);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with('team')->willReturn($group);

		$this->acceptance(groups: $groups)->acceptFor(share: $this->share(type: IShare::TYPE_GROUP, with: 'team'));

		$this->assertSame(['ann', 'bob'], $this->accepted);
	}

	public function testAnUnknownGroupAcceptsNothing(): void {
		$this->acceptance()->acceptFor(share: $this->share(type: IShare::TYPE_GROUP, with: 'gone'));

		$this->assertSame([], $this->accepted);
	}

	public function testALinkShareIsLeftAlone(): void {
		$this->acceptance()->acceptFor(share: $this->share(type: IShare::TYPE_LINK, with: ''));

		$this->assertSame([], $this->accepted);
	}

	public function testForcedAcceptanceLeavesTheGrantPending(): void {
		$this->system['sharing.force_share_accept'] = true;

		$this->acceptance()->acceptFor(share: $this->share(type: IShare::TYPE_USER, with: 'colleague'));

		$this->assertSame([], $this->accepted);
	}

	public function testARecipientWhoAcceptsByHandIsLeftPending(): void {
		$this->userDefault['colleague'] = 'no';

		$this->acceptance()->acceptFor(share: $this->share(type: IShare::TYPE_USER, with: 'colleague'));

		$this->assertSame([], $this->accepted);
	}

	public function testAnInstanceThatAsksForAcceptanceLeavesTheGrantPending(): void {
		$this->system['sharing.enable_share_accept'] = true;

		$this->acceptance()->acceptFor(share: $this->share(type: IShare::TYPE_USER, with: 'colleague'));

		$this->assertSame([], $this->accepted);
	}

	public function testAFailedAcceptDoesNotUndoTheGrant(): void {
		$this->acceptance(acceptFails: true)->acceptFor(share: $this->share(type: IShare::TYPE_USER, with: 'colleague'));

		$this->assertSame([], $this->accepted);
	}
}
