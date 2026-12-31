<?php

/**
 * OrganisationActiveSelection: a user's active organisation, its request memo, and the default fallback.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationActiveSelection;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\OrganisationActiveSelection::class)]
final class OrganisationActiveSelectionTest extends TestCase {

	/** @var IConfig&MockObject */
	private IConfig $config;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Fresh config and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The selection, with the given default organisation.
	 *
	 * @param string|null $default The default organisation's uuid.
	 *
	 * @return OrganisationActiveSelection
	 */
	private function selection(?string $default = null): OrganisationActiveSelection {
		return new OrganisationActiveSelection($this->logger, $this->config, static fn (): ?string => $default);
	}//end selection()

	/**
	 * The stored preference is read once per user and then served from the memo, a stored nothing included.
	 *
	 * @return void
	 */
	public function testThePreferenceIsReadOncePerUser(): void {
		$this->config->expects($this->exactly(2))->method('getUserValue')
			->willReturnCallback(static fn (string $uid, string $app, string $key, string $default): string => $uid === 'alice' && $app === 'openregister' && $key === 'active_organisation' && $default === '' ? 'org-a' : '');
		$selection = $this->selection();

		$this->assertSame('org-a', $selection->forUser('alice'));
		$this->assertSame('org-a', $selection->forUser('alice'));
		$this->assertNull($selection->forUser('bob'));
		$this->assertNull($selection->forUser('bob'));
	}//end testThePreferenceIsReadOncePerUser()

	/**
	 * A failing read is logged and not memoised, so the next call reads again.
	 *
	 * @return void
	 */
	public function testAFailingReadIsRetried(): void {
		$calls = 0;
		$this->config->method('getUserValue')->willReturnCallback(
			static function () use (&$calls): string {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('db down');
				}

				return 'org-a';
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'[OrganisationMapper] Failed to get active organisation for user: db down',
			$this->callback(static fn (array $context): bool => $context['userId'] === 'alice')
		);
		$selection = $this->selection();

		$this->assertNull($selection->forUser('alice'));
		$this->assertSame('org-a', $selection->forUser('alice'));
	}//end testAFailingReadIsRetried()

	/**
	 * Setting stores the preference through IConfig and updates the memo.
	 *
	 * @return void
	 */
	public function testSetStoresAndMemoises(): void {
		$this->config->expects($this->once())->method('setUserValue')->with('alice', 'openregister', 'active_organisation', 'org-b');
		$this->config->expects($this->never())->method('getUserValue');
		$selection = $this->selection();

		$selection->set('alice', 'org-b');

		$this->assertSame('org-b', $selection->forUser('alice'));
	}//end testSetStoresAndMemoises()

	/**
	 * With an active organisation the fallback is not consulted.
	 *
	 * @return void
	 */
	public function testWithFallbackPrefersTheActiveOrganisation(): void {
		$this->config->method('getUserValue')->willReturn('org-a');
		$this->config->expects($this->never())->method('setUserValue');

		$this->assertSame('org-a', $this->selection('org-default')->withFallback('alice'));
	}//end testWithFallbackPrefersTheActiveOrganisation()

	/**
	 * Without one, the default organisation is adopted as active and returned.
	 *
	 * @return void
	 */
	public function testWithFallbackAdoptsTheDefault(): void {
		$this->config->method('getUserValue')->willReturn('');
		$this->config->expects($this->once())->method('setUserValue')->with('alice', 'openregister', 'active_organisation', 'org-default');
		$this->logger->expects($this->once())->method('info')->with('[OrganisationMapper] Set default organisation as active for user');
		$selection = $this->selection('org-default');

		$this->assertSame('org-default', $selection->withFallback('alice'));
		$this->assertSame('org-default', $selection->forUser('alice'));
	}//end testWithFallbackAdoptsTheDefault()

	/**
	 * A default that cannot be stored is still returned, and the failure logged.
	 *
	 * @return void
	 */
	public function testAFailedAdoptionStillReturnsTheDefault(): void {
		$this->config->method('getUserValue')->willReturn('');
		$this->config->method('setUserValue')->willThrowException(new RuntimeException('read-only'));
		$this->logger->expects($this->once())->method('warning')->with('[OrganisationMapper] Failed to set active organisation in preferences: read-only');

		$this->assertSame('org-default', $this->selection('org-default')->withFallback('alice'));
	}//end testAFailedAdoptionStillReturnsTheDefault()

	/**
	 * Without an active or a default organisation there is none, and that is logged.
	 *
	 * @return void
	 */
	public function testNoActiveAndNoDefaultIsNull(): void {
		$this->config->method('getUserValue')->willReturn('');
		$this->config->expects($this->never())->method('setUserValue');
		$this->logger->expects($this->once())->method('warning')->with('[OrganisationMapper] No active or default organisation found for user');

		$this->assertNull($this->selection()->withFallback('alice'));
	}//end testNoActiveAndNoDefaultIsNull()
}//end class
