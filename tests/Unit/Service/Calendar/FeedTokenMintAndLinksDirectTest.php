<?php

/**
 * Minting a calendar feed token, access-link and form-link builders, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calendar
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

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AccessLinkMapperInterface;
use OCA\OpenRegister\Db\CalendarFeedToken;
use OCA\OpenRegister\Db\CalendarFeedTokenMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkUseRecorderInterface;
use OCA\OpenRegister\Service\Aggregation\NativeAggregationQuery;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenServiceInterface;
use OCA\OpenRegister\Service\Calendar\FeedTokenMint;
use OCA\OpenRegister\Service\FormLinkScope;
use OCA\OpenRegister\Service\Sharing\AccessLinkSecrets;
use OCA\OpenRegister\Service\Sharing\AccessLinkIssuing;
use OCA\OpenRegister\Service\Sharing\AccessLinkLedger;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkUseLog;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * CalendarFeedTokenService::mintToken, AccessLinkService::linkUrl, FormLinkScope::newLink and NativeAggregationQuery::isPostgres.
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
class FeedTokenMintAndLinksDirectTest extends TestCase {
	private const TOKEN = 'tok123';

	private ?CalendarFeedToken $inserted = null;

	private function urls(string $route, string $param): IURLGenerator {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $name, array $params): string => '/'.$name.'/'.$params[$param]);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example.org'.$path);
		return $urls;
	}

	private function tokens(?IAppConfig $config = null): CalendarFeedTokenService {
		$random = $this->createMock(ISecureRandom::class);
		$random->expects($this->once())->method('generate')->with(43, ISecureRandom::CHAR_ALPHANUMERIC)->willReturn(self::TOKEN);
		$mapper = $this->createMock(CalendarFeedTokenMapperInterface::class);
		$mapper->method('insert')->willReturnCallback(function (CalendarFeedToken $token): CalendarFeedToken {
			$this->inserted = $token;
			return $token;
		});
		return new CalendarFeedTokenService($mapper, $random, $this->urls('openregister.calendarFeed.feed', 'token'), $config);
	}

	private function draft(string $scopeType = CalendarFeedToken::SCOPE_SCHEMA, string $scopeId = ' 7 '): CalendarFeedToken {
		$draft = new CalendarFeedToken();
		$draft->setScopeType($scopeType);
		$draft->setScopeId($scopeId);
		return $draft;
	}

	public function testAMintedTokenIsHandedOutOnceAndStoredAsItsHash(): void {
		$draft = $this->draft();
		$draft->setRevokedAt(new \DateTime('2020-01-01'));
		$draft->setLastReadAt(new \DateTime('2020-01-01'));
		$data = $this->tokens()->mintToken(new FeedTokenMint(' anna ', $draft, 3600));

		$this->assertSame(self::TOKEN, $data['token']);
		$this->assertSame('https://cloud.example.org/openregister.calendarFeed.feed/'.self::TOKEN, $data['url']);
		$this->assertNotNull($this->inserted);
		$this->assertSame(hash('sha256', self::TOKEN), $this->inserted->getToken());
		$this->assertSame(['anna', CalendarFeedToken::SCOPE_SCHEMA, '7'], [$this->inserted->getUserId(), $this->inserted->getScopeType(), $this->inserted->getScopeId()]);
		$this->assertSame(3600, $this->inserted->getExpiresAt()->getTimestamp() - $this->inserted->getCreatedAt()->getTimestamp());
		$this->assertNull($this->inserted->getRevokedAt(), 'a minted token starts unrevoked');
		$this->assertNull($this->inserted->getLastReadAt());
	}

	public function testWithoutALifetimeTheInstanceDefaultApplies(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->with('openregister', CalendarFeedTokenServiceInterface::DEFAULT_TTL_KEY, CalendarFeedTokenServiceInterface::DEFAULT_TTL_SECONDS)->willReturn(60);

		$this->tokens($config)->mintToken(new FeedTokenMint('anna', $this->draft(), null));

		$this->assertSame(60, $this->inserted->getExpiresAt()->getTimestamp() - $this->inserted->getCreatedAt()->getTimestamp());
	}

	public function testAnInstanceDefaultOfZeroMintsATokenThatNeverExpires(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturn(0);

		$this->tokens($config)->mintToken(new FeedTokenMint('anna', $this->draft(), 0));

		$this->assertNull($this->inserted->getExpiresAt());
	}

	public function testWithoutConfigTheBuiltInYearApplies(): void {
		$this->tokens()->mintToken(new FeedTokenMint('anna', $this->draft(CalendarFeedToken::SCOPE_VIEW), -5));

		$this->assertSame(CalendarFeedTokenServiceInterface::DEFAULT_TTL_SECONDS, $this->inserted->getExpiresAt()->getTimestamp() - $this->inserted->getCreatedAt()->getTimestamp());
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function refusedMints(): array {
		return [
			'no user'           => ['  ', CalendarFeedToken::SCOPE_SCHEMA, '7', 'A logged-in user is required to mint a calendar feed token.'],
			'unknown scope'     => ['anna', 'register', '7', "'register' is not a feed scope"],
			'no scope id'       => ['anna', CalendarFeedToken::SCOPE_SCHEMA, ' ', 'A feed token must name the schema or view it covers.'],
		];
	}

	#[DataProvider('refusedMints')]
	public function testAMintThatCannotBeScopedIsRefusedAndStoresNothing(string $user, string $scopeType, string $scopeId, string $message): void {
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn(self::TOKEN);
		$mapper = $this->createMock(CalendarFeedTokenMapperInterface::class);
		$mapper->expects($this->never())->method('insert');
		$service = new CalendarFeedTokenService($mapper, $random, $this->createMock(IURLGenerator::class));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$service->mintToken(new FeedTokenMint($user, $this->draft($scopeType, $scopeId), 60));
	}

	public function testAnAccessLinkUrlIsTheAbsoluteOpenRouteForItsAnchor(): void {
		$service = new AccessLinkService(
			ledger: new AccessLinkLedger(mapper: $this->createMock(AccessLinkMapperInterface::class), useLog: new AccessLinkUseLog($this->createMock(AccessLinkUseRecorderInterface::class), new NullLogger())),
			issuing: new AccessLinkIssuing(secrets: new AccessLinkSecrets($this->createMock(ISecureRandom::class), $this->createMock(IHasher::class)), urlGenerator: $this->urls('openregister.accessLink.open', 'anchor'))
		);

		$this->assertSame('https://cloud.example.org/openregister.accessLink.open/a1b2', $service->linkUrl('a1b2'));
	}

	public function testANewFormLinkCarriesTheScopeAndWhoLinkedIt(): void {
		$link = (new FormLinkScope('obj-1', 3))->inSchema(7)->newLink('anna');

		$this->assertSame(['obj-1', 3, 7, 'anna'], [$link->getObjectUuid(), $link->getRegisterId(), $link->getSchemaId(), $link->getLinkedBy()]);
		$this->assertNull((new FormLinkScope('obj-1', 3))->newLink('anna')->getSchemaId());
	}

	public function testOnlyThePostgresPlatformIsPostgres(): void {
		$this->assertTrue((new NativeAggregationQuery('postgres', '"', 't', 'count'))->isPostgres());
		$this->assertFalse((new NativeAggregationQuery('mysql', '`', 't', 'count'))->isPostgres());
		$this->assertFalse((new NativeAggregationQuery('postgresql', '"', 't', 'count'))->isPostgres());
	}
}
