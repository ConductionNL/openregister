<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: TokenBucket::tokensFrom (a fresh
 * or unreadable state starts full, a stored state refills by elapsed time
 * and never past the size, no refill without a period or elapsed time),
 * CoalesceRule::startsNewWindow (empty bucket, expired window, the event
 * cap), WebhookRequestOptions::timeouts/redirects (the cap only lowers the
 * webhook's own timeout; every redirect target goes through the guard),
 * ArchiveWalk::exceeds (ratio before total, bytes only counted when
 * admitted), ExportPage::pagesFor, SearchPeriod::bounds/days,
 * DottedParamTree::nest, LapseWindow::horizon and the MappingKeyRewrite
 * pair.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Notifications\Service\Notification\CoalesceRule;
use OCA\OpenRegister\Notifications\Service\Notification\TokenBucket;
use OCA\OpenRegister\Service\Export\ExportPage;
use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCA\OpenRegister\Service\File\ArchiveListing;
use OCA\OpenRegister\Service\File\ArchiveWalk;
use OCA\OpenRegister\Service\MappingKeyRewrite;
use OCA\OpenRegister\Service\Object\DottedParamTree;
use OCA\OpenRegister\Service\Rbac\LapseWindow;
use OCA\OpenRegister\Service\SearchPeriod;
use OCA\OpenRegister\Service\WebhookRequestOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\TokenBucket::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\CoalesceRule::class)]
#[CoversClass(\OCA\OpenRegister\Service\WebhookRequestOptions::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\ArchiveWalk::class)]
#[CoversClass(\OCA\OpenRegister\Service\Export\ExportPage::class)]
#[CoversClass(\OCA\OpenRegister\Service\SearchPeriod::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DottedParamTree::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\LapseWindow::class)]
#[CoversClass(\OCA\OpenRegister\Service\MappingKeyRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ArchiveListing::class)]
final class BucketWindowAndBoundObjectsTest extends TestCase {

	public function testAFreshOrUnreadableBucketStartsFull(): void {
		$bucket = new TokenBucket('k', 5, 60, 1000);

		$this->assertSame(5.0, $bucket->tokensFrom(null));
		$this->assertSame(5.0, $bucket->tokensFrom(false));
		$this->assertSame(5.0, $bucket->tokensFrom('not json'));
		$this->assertSame(5.0, $bucket->tokensFrom('{"tokens":1}'));
		$this->assertSame(5.0, $bucket->tokensFrom(['tokens' => 1, 'lastRefill' => 1000]));

		// A state without its refill stamp is not half-read as stamped at zero.
		$this->assertSame(100.0, (new TokenBucket('k', 100, 60, 1000))->tokensFrom('{"tokens":1}'));
	}

	public function testAStoredBucketRefillsByElapsedTimeUpToItsSize(): void {
		$bucket = new TokenBucket('k', 5, 60, 1000);

		$this->assertSame(1.0, $bucket->tokensFrom('{"tokens":1,"lastRefill":1000}'));
		$this->assertSame(1.5, $bucket->tokensFrom('{"tokens":1,"lastRefill":970}'));
		$this->assertSame(3.0, $bucket->tokensFrom('{"tokens":1,"lastRefill":880}'));
		$this->assertSame(5.0, $bucket->tokensFrom('{"tokens":1,"lastRefill":0}'));
		// A stamp in the future earns nothing.
		$this->assertSame(1.0, $bucket->tokensFrom('{"tokens":1,"lastRefill":2000}'));

		$noRefill = new TokenBucket('k', 5, 0, 1000);
		$this->assertSame(1.0, $noRefill->tokensFrom('{"tokens":1,"lastRefill":0}'));
	}

	public function testACoalesceWindowOpensWhenEmptyOrExpired(): void {
		$rule = new CoalesceRule(['windowSeconds' => 60]);

		$this->assertSame(60, $rule->windowSeconds);
		$this->assertNull($rule->maxEvents);
		$this->assertTrue($rule->startsNewWindow(['count' => 0, 'opened' => 1000], 1001));
		$this->assertFalse($rule->startsNewWindow(['count' => 3, 'opened' => 1000], 1059));
		$this->assertTrue($rule->startsNewWindow(['count' => 3, 'opened' => 1000], 1060));
	}

	public function testTheEventCapClosesAWindowEarly(): void {
		$rule = new CoalesceRule(['windowSeconds' => '600', 'maxEvents' => '3']);

		$this->assertSame(3, $rule->maxEvents);
		$this->assertFalse($rule->startsNewWindow(['count' => 1, 'opened' => 1000], 1001));
		$this->assertTrue($rule->startsNewWindow(['count' => 2, 'opened' => 1000], 1001));
	}

	public function testUnusableCoalesceNumbersFallBack(): void {
		$rule = new CoalesceRule(['windowSeconds' => -5, 'maxEvents' => '2.5']);

		$this->assertSame(0, $rule->windowSeconds);
		$this->assertNull($rule->maxEvents);
		$this->assertTrue($rule->startsNewWindow(['count' => 4, 'opened' => 1000], 1000));
		$this->assertNull((new CoalesceRule(['maxEvents' => 0]))->maxEvents);
	}

	public function testTheTimeoutCapOnlyLowersTheWebhookTimeout(): void {
		$webhook = new Webhook();
		$webhook->setTimeout(10);

		$this->assertSame(['timeout' => 10], (new WebhookRequestOptions($webhook))->timeouts());
		$this->assertSame(['timeout' => 10, 'connect_timeout' => 20], (new WebhookRequestOptions($webhook, 20))->timeouts());
		$this->assertSame(['timeout' => 5, 'connect_timeout' => 5], (new WebhookRequestOptions($webhook, 5))->timeouts());
		$this->assertSame(['timeout' => 10, 'connect_timeout' => 10], (new WebhookRequestOptions($webhook, 10))->timeouts());

		$webhook->setTimeout(0);
		$this->assertSame(['timeout' => 20, 'connect_timeout' => 20], (new WebhookRequestOptions($webhook, 20))->timeouts());
	}

	public function testEveryRedirectTargetGoesThroughTheGuard(): void {
		$seen = [];
		$options = (new WebhookRequestOptions(new Webhook()))->redirects(static function (string $url) use (&$seen): void {
			$seen[] = $url;
		});

		$this->assertSame(5, $options['max']);
		$this->assertTrue($options['strict']);
		$this->assertFalse($options['referer']);
		$this->assertSame(['http', 'https'], $options['protocols']);
		$this->assertTrue($options['track_redirects']);

		($options['on_redirect'])(new Request('POST', 'https://a.example/hook'), new Response(302), new Uri('https://b.example/next'));
		$this->assertSame(['https://b.example/next'], $seen);
	}

	public function testAnArchiveMemberOverTheRatioIsRefusedFirst(): void {
		$walk = new ArchiveWalk(new ArchiveBounds(maxTotalBytes: 1000, maxRatio: 10), new ArchiveListing());

		$this->assertSame('maxRatio', $walk->exceeds(101, 10));
		$this->assertSame('maxRatio', $walk->exceeds(5, 0));
		$this->assertSame('maxRatio', $walk->exceeds(5000, 0));
		$this->assertSame(0, $walk->bytes);
		$this->assertNull($walk->exceeds(100, 10));
		$this->assertNull($walk->exceeds(0, 0));
		$this->assertSame(100, $walk->bytes);
	}

	public function testArchiveBytesAreCountedOnlyWhenAdmitted(): void {
		$walk = new ArchiveWalk(new ArchiveBounds(maxTotalBytes: 1000, maxRatio: 100), new ArchiveListing());

		$this->assertNull($walk->exceeds(600, 600));
		$this->assertSame('maxTotalBytes', $walk->exceeds(401, 401));
		$this->assertSame(600, $walk->bytes);
		$this->assertNull($walk->exceeds(400, 400));
		$this->assertSame(1000, $walk->bytes);
	}

	public function testExportPagesRoundUpAndNeverDropBelowOne(): void {
		$page = new ExportPage(1, 100);

		$this->assertSame(1, $page->pagesFor(0));
		$this->assertSame(1, $page->pagesFor(100));
		$this->assertSame(2, $page->pagesFor(101));
		$this->assertSame(1, (new ExportPage())->pagesFor(10000));
		$this->assertSame(7, (new ExportPage(1, 0))->pagesFor(7));
	}

	public function testASearchPeriodGivesItsBoundsAndInclusiveDays(): void {
		$open = new SearchPeriod();
		$this->assertSame(['from' => null, 'to' => null], $open->bounds());
		$this->assertNull($open->days());
		$this->assertNull((new SearchPeriod(new DateTime('2026-01-01')))->days());

		$period = new SearchPeriod(new DateTime('2026-01-01 08:00:00'), new DateTime('2026-01-31 17:30:00'));
		$this->assertSame(['from' => '2026-01-01 08:00:00', 'to' => '2026-01-31 17:30:00'], $period->bounds());
		$this->assertSame(31, $period->days());
		$this->assertSame(1, (new SearchPeriod(new DateTime('2026-01-01'), new DateTime('2026-01-01')))->days());
	}

	public function testUnderscoredKeysNestIntoATree(): void {
		$tree = new DottedParamTree();
		$tree->set('plain_key', 1);
		$tree->nest('a_b_c', 2);
		$tree->nest('a_b_d', 3);
		$tree->nest('a_x', 4);
		$tree->nest('single', 5);

		$this->assertSame(
			['plain_key' => 1, 'a' => ['b' => ['c' => 2, 'd' => 3], 'x' => 4], 'single' => 5],
			$tree->params
		);

		// A scalar in the way is replaced by a branch.
		$tree->nest('single_child', 6);
		$this->assertSame(['child' => 6], $tree->params['single']);
	}

	public function testTheLapseHorizonIsDaysAfterNow(): void {
		$now = new DateTimeImmutable('@1700000000');

		$this->assertSame(1700000000, (new LapseWindow($now, 0))->horizon());
		$this->assertSame(1700000000 + (14 * 86400), (new LapseWindow($now, 14))->horizon());
	}

	public function testTheDotRewritesAreEachOthersInverse(): void {
		$encode = MappingKeyRewrite::encodeDots();
		$decode = MappingKeyRewrite::decodeDots();

		$this->assertSame(['.', '&#46;'], [$encode->search, $encode->replacement]);
		$this->assertSame(['&#46;', '.'], [$decode->search, $decode->replacement]);
		$key = 'address.street.name';
		$encoded = str_replace($encode->search, $encode->replacement, $key);
		$this->assertSame('address&#46;street&#46;name', $encoded);
		$this->assertSame($key, str_replace($decode->search, $decode->replacement, $encoded));
	}
}
