<?php

/**
 * Small public service helpers that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Service\Consumer\EndpointAudience;
use OCA\OpenRegister\Service\DsarSubjectQuery;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface;
use OCA\OpenRegister\Service\Federation\ShareLifetime;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue;
use OCA\OpenRegister\Service\Party\PartyHolding;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * ShareLifetime::newExpiry/hasExpired/expiresWithin, EndpointAudience::isOpen, DsarSubjectQuery::trimmed,
 * PartyHolding::matches and ObjectSlugClientValue::normalise.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
class SmallServiceHelpersDirectTest extends TestCase {
	private const NOW = '2027-03-10 12:00:00';

	private function lifetime(): ShareLifetime {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime(self::NOW));
		return new ShareLifetime($time);
	}

	private function share(?string $expiresAt): FederatedShare {
		$share = new FederatedShare();
		$share->setExpiresAt($expiresAt === null ? null : new DateTime($expiresAt));
		return $share;
	}

	public function testANewShareExpiresNinetyDaysFromNow(): void {
		$this->assertSame('2027-06-08 12:00:00', $this->lifetime()->newExpiry()->format('Y-m-d H:i:s'));
		$this->assertSame(90, ShareLifetime::DAYS);
		$this->assertSame(ShareLifetime::DAYS, FederationShareLifetimeInterface::DAYS, 'The repair step reads the lifetime from the Kernel port.');
	}

	/**
	 * @return array<string, array{0: string|null, 1: bool}>
	 */
	public static function expiries(): array {
		return [
			'no expiry counts as expired' => [null, true],
			'a second ago'                => ['2027-03-10 11:59:59', true],
			'exactly now'                 => [self::NOW, true],
			'a second from now'           => ['2027-03-10 12:00:01', false],
			'next year'                   => ['2028-01-01 00:00:00', false],
		];
	}

	#[DataProvider('expiries')]
	public function testHasExpired(?string $expiresAt, bool $expired): void {
		$this->assertSame($expired, $this->lifetime()->hasExpired($this->share($expiresAt)));
	}

	/**
	 * @return array<string, array{0: string|null, 1: int, 2: bool}>
	 */
	public static function windows(): array {
		return [
			'no expiry'                     => [null, 30, true],
			'on the last day of the window' => ['2027-04-09 12:00:00', 30, true],
			'a second past the window'      => ['2027-04-09 12:00:01', 30, false],
			'already expired, no window'    => ['2027-03-01 00:00:00', 0, true],
			'later today, no window'        => ['2027-03-10 13:00:00', 0, false],
			'a negative window reads as 0'  => ['2027-03-10 13:00:00', -5, false],
			'a negative window, expired'    => ['2027-03-10 12:00:00', -5, true],
		];
	}

	#[DataProvider('windows')]
	public function testExpiresWithin(?string $expiresAt, int $days, bool $within): void {
		$this->assertSame($within, $this->lifetime()->expiresWithin($this->share($expiresAt), $days));
	}

	public function testAnAudienceIsOpenOnlyWithoutUsersAndGroups(): void {
		$this->assertTrue((new EndpointAudience([], []))->isOpen());
		$this->assertFalse((new EndpointAudience(['anna'], []))->isOpen());
		$this->assertFalse((new EndpointAudience([], ['staff']))->isOpen());
		$this->assertFalse((new EndpointAudience(['anna'], ['staff']))->isOpen());
	}

	public function testTrimmedTrimsTheSubjectOnlyAndLeavesTheOriginal(): void {
		$query = new DsarSubjectQuery("  anna@example.org \n", ' email ', 'exact');

		$trimmed = $query->trimmed();

		$this->assertSame(['anna@example.org', ' email ', 'exact'], [$trimmed->subject, $trimmed->type, $trimmed->mode]);
		$this->assertNotSame($query, $trimmed);
		$this->assertSame("  anna@example.org \n", $query->subject);
		$this->assertNull((new DsarSubjectQuery(' x ', null, 'fuzzy'))->trimmed()->type);
	}

	private function link(?string $party, ?string $role): ContactLink {
		$link = new ContactLink();
		$link->setPartyUuid($party);
		$link->setRole($role);
		return $link;
	}

	public function testAHoldingMatchesItsPartyInAnyRoleWithoutARole(): void {
		$holding = new PartyHolding('p-1');

		$this->assertTrue($holding->matches($this->link('p-1', 'aanvrager')));
		$this->assertTrue($holding->matches($this->link('p-1', null)));
		$this->assertFalse($holding->matches($this->link('p-2', 'aanvrager')));
		$this->assertFalse($holding->matches($this->link(null, null)));
	}

	public function testAHoldingWithARoleMatchesOnlyThatRole(): void {
		$holding = new PartyHolding('p-1', 'aanvrager');

		$this->assertTrue($holding->matches($this->link('p-1', 'aanvrager')));
		$this->assertFalse($holding->matches($this->link('p-1', 'gemachtigde')));
		$this->assertFalse($holding->matches($this->link('p-1', null)));
		$this->assertFalse($holding->matches($this->link('p-2', 'aanvrager')));
	}

	/**
	 * @return array<string, array{0: string|null, 1: string|null}>
	 */
	public static function clientSlugs(): array {
		return [
			'null'                      => [null, null],
			'empty'                     => ['', null],
			'only spaces'               => ['   ', null],
			'nothing left after slugify' => ['!!! ???', null],
			'plain'                     => ['zaak-1', 'zaak-1'],
			'spaces and case'           => ['  Mijn Eerste_Zaak  ', 'mijn-eerste-zaak'],
			'runs and edges collapse'   => ['--a  --  b--', 'a-b'],
		];
	}

	#[DataProvider('clientSlugs')]
	public function testNormaliseTurnsAClientSlugIntoAStoredSlug(?string $client, ?string $stored): void {
		$this->assertSame($stored, $this->slugs()->normalise($client));
	}

	public function testANormalisedSlugIsCutToTheColumnLength(): void {
		$slug = $this->slugs()->normalise(str_repeat('a', 300));

		$this->assertSame(ObjectSlugClientValue::MAX_LENGTH, strlen((string)$slug));
		$this->assertSame(255, ObjectSlugClientValue::MAX_LENGTH);
	}

	private function slugs(): ObjectSlugClientValue {
		return new ObjectSlugClientValue(new MetadataHydrationHandler(new NullLogger(), $this->createMock(CacheHandlerInterface::class)));
	}
}
