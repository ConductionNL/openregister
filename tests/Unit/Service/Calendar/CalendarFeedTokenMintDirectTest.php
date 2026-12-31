<?php

/**
 * Direct tests for CalendarFeedTokenService::mintToken and ::feedUrl.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\CalendarFeedToken;
use OCA\OpenRegister\Db\CalendarFeedTokenMapperInterface;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService;
use OCA\OpenRegister\Service\Calendar\FeedTokenMint;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calendar\FeedTokenMint::class)]
#[UsesClass(\OCA\OpenRegister\Db\CalendarFeedToken::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CalendarFeedTokenMintDirectTest extends TestCase {

	/**
	 * The token store.
	 *
	 * @var CalendarFeedTokenMapperInterface&MockObject
	 */
	private CalendarFeedTokenMapperInterface&MockObject $mapper;

	/**
	 * The URL generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(CalendarFeedTokenMapperInterface::class);
		$this->urls   = $this->createMock(IURLGenerator::class);
		$this->urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $args): string => '/'.$route.'/'.$args['token']
		);
		$this->urls->method('getAbsoluteURL')->willReturnCallback(
			static fn (string $path): string => 'https://nc.example.org'.$path
		);
	}

	/**
	 * Minting draws a 43-character alphanumeric token, stores only its hash with the caller, trimmed scope and
	 * a fresh lifetime, and hands the raw token and its feed URL back once.
	 *
	 * @return void
	 */
	public function testMintTokenStoresTheHashAndReturnsTheTokenOnce(): void {
		$random = $this->createMock(ISecureRandom::class);
		$random->expects($this->once())->method('generate')->with(43, ISecureRandom::CHAR_ALPHANUMERIC)->willReturn('geheim');
		$stored = null;
		$this->mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (CalendarFeedToken $row) use (&$stored): CalendarFeedToken {
				$stored = $row;
				return $row;
			}
		);

		$draft = new CalendarFeedToken();
		$draft->setScopeType(' view ');
		$draft->setScopeId(' 12 ');
		$draft->setRevokedAt(new DateTime('2026-01-01'));
		$draft->setLastReadAt(new DateTime('2026-01-01'));

		$data = (new CalendarFeedTokenService($this->mapper, $random, $this->urls))
			->mintToken(new FeedTokenMint(' jan ', $draft, 3600));

		$this->assertSame(hash('sha256', 'geheim'), $stored->getToken());
		$this->assertSame('jan', $stored->getUserId());
		$this->assertSame('view', $stored->getScopeType());
		$this->assertSame('12', $stored->getScopeId());
		$this->assertNull($stored->getRevokedAt());
		$this->assertNull($stored->getLastReadAt());
		$this->assertSame(3600, $stored->getExpiresAt()->getTimestamp() - $stored->getCreatedAt()->getTimestamp());
		$this->assertSame('geheim', $data['token']);
		$this->assertSame('https://nc.example.org/openregister.calendarFeed.feed/geheim', $data['url']);
	}

	/**
	 * The feed URL is the absolute URL of the public feed route for the token.
	 *
	 * @return void
	 */
	public function testFeedUrl(): void {
		$service = new CalendarFeedTokenService($this->mapper, $this->createMock(ISecureRandom::class), $this->urls);

		$this->assertSame('https://nc.example.org/openregister.calendarFeed.feed/abc', $service->feedUrl('abc'));
	}
}
