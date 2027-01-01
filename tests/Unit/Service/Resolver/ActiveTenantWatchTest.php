<?php

/**
 * ActiveTenantWatch: when a change of the active tenant counts as a switch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resolver
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Resolver\ActiveTenantWatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Resolver\ActiveTenantWatch::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
final class ActiveTenantWatchTest extends TestCase {

	/**
	 * The active-organisation source.
	 *
	 * @var OrganisationService&MockObject
	 */
	private OrganisationService&MockObject $organisations;

	/**
	 * The logger the watch reports a failing lookup to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The watch under test.
	 *
	 * @var ActiveTenantWatch
	 */
	private ActiveTenantWatch $watch;

	protected function setUp(): void {
		$this->organisations = $this->createMock(OrganisationService::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->watch         = new ActiveTenantWatch(organisationService: $this->organisations, logger: $this->logger);
	}//end setUp()

	private static function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);

		return $organisation;
	}//end organisation()

	public function testTheFirstTenantSeenIsNoSwitch(): void {
		$this->organisations->method('getActiveOrganisation')->willReturn(self::organisation('org-a'));

		$this->assertFalse($this->watch->switched());
	}//end testTheFirstTenantSeenIsNoSwitch()

	public function testTheSameTenantAgainIsNoSwitch(): void {
		$this->organisations->method('getActiveOrganisation')->willReturn(self::organisation('org-a'));

		$this->watch->switched();

		$this->assertFalse($this->watch->switched());
	}//end testTheSameTenantAgainIsNoSwitch()

	public function testAnotherTenantIsASwitchOnceAndThenTheNewTenantIsRemembered(): void {
		$this->organisations->method('getActiveOrganisation')->willReturnOnConsecutiveCalls(
			self::organisation('org-a'),
			self::organisation('org-b'),
			self::organisation('org-b')
		);

		$this->assertFalse($this->watch->switched());
		$this->assertTrue($this->watch->switched());
		$this->assertFalse($this->watch->switched());
	}//end testAnotherTenantIsASwitchOnceAndThenTheNewTenantIsRemembered()

	public function testLosingTheActiveTenantIsASwitch(): void {
		$this->organisations->method('getActiveOrganisation')->willReturnOnConsecutiveCalls(self::organisation('org-a'), null);

		$this->watch->switched();

		$this->assertTrue($this->watch->switched());
	}//end testLosingTheActiveTenantIsASwitch()

	public function testNoTenantBeforeIsNeverASwitch(): void {
		$this->organisations->method('getActiveOrganisation')->willReturnOnConsecutiveCalls(null, self::organisation('org-a'));

		$this->assertFalse($this->watch->switched());
		$this->assertFalse($this->watch->switched());
	}//end testNoTenantBeforeIsNeverASwitch()

	public function testAFailingLookupIsLoggedAndIsNoSwitchAndKeepsTheLastTenant(): void {
		$this->organisations->method('getActiveOrganisation')->willReturnOnConsecutiveCalls(
			self::organisation('org-a'),
			$this->throwException(new RuntimeException('session gone')),
			self::organisation('org-b')
		);
		$this->logger->expects($this->once())->method('debug')->with(
			'[RegisterResolverService] getActiveOrganisation threw — skipping switch check',
			$this->callback(static fn (array $context): bool => $context['exception'] === 'session gone')
		);

		$this->assertFalse($this->watch->switched());
		$this->assertFalse($this->watch->switched());
		// The failure did not reset the remembered tenant, so org-b still counts as a switch from org-a.
		$this->assertTrue($this->watch->switched());
	}//end testAFailingLookupIsLoggedAndIsNoSwitchAndKeepsTheLastTenant()
}//end class
