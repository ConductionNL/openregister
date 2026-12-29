<?php

/**
 * Unit tests for BulkJobOutcomeCsv.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkJobOutcomeCsv;
use OCA\OpenRegister\Controller\Support\BulkJobParams;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The outcome file lists every member, quoted, reading the members a page at a time.
 */
#[CoversClass(BulkJobOutcomeCsv::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\BulkJobMember::class)]
final class BulkJobOutcomeCsvTest extends TestCase {

	/**
	 * A member with the given fields.
	 *
	 * @param string      $uuid    The object uuid.
	 * @param string|null $reason  The skip reason.
	 * @param bool        $atCommit Whether it was added at commit.
	 *
	 * @return BulkJobMember The member.
	 */
	private static function member(string $uuid, ?string $reason = null, bool $atCommit = false): BulkJobMember {
		$member = new BulkJobMember();
		$member->setObjectUuid($uuid);
		$member->setOutcome('skipped');
		$member->setReason($reason);
		$member->setSchemaVersion('1.2.0');
		$member->setAddedAtCommit($atCommit);

		return $member;
	}//end member()

	/**
	 * The file starts with the header and quotes each cell, doubling quotes inside one.
	 *
	 * @return void
	 */
	public function testTheLinesStartWithTheHeaderAndQuoteEveryCell(): void {
		$service = $this->createMock(BulkJobServiceInterface::class);
		$service->method('members')->willReturn(
			[self::member(uuid: 'u-1', reason: 'say "no"'), self::member(uuid: 'u-2', atCommit: true)]
		);

		$lines = (new BulkJobOutcomeCsv(service: $service))->lines(job: new BulkJob());

		self::assertSame(
			[
				'object,outcome,reason,schema version,added at commit',
				'"u-1","skipped","say ""no""","1.2.0","no"',
				'"u-2","skipped","","1.2.0","yes"',
			],
			$lines
		);
	}//end testTheLinesStartWithTheHeaderAndQuoteEveryCell()

	/**
	 * A full page asks for the next one at the next offset; a short page ends the reading.
	 *
	 * @return void
	 */
	public function testAFullPageReadsTheNextPage(): void {
		$full = array_map(static fn (int $i): BulkJobMember => self::member(uuid: 'u-'.$i), range(1, BulkJobParams::MAX_PAGE));
		$offsets = [];

		$service = $this->createMock(BulkJobServiceInterface::class);
		$service->expects(self::exactly(2))->method('members')->willReturnCallback(
			static function (BulkJob $job, OutcomeFilter $filter) use ($full, &$offsets): array {
				// The page and its offset are private: read them as the mapper would see them.
				$page = (new \ReflectionProperty(OutcomeFilter::class, 'page'))->getValue($filter);
				$offsets[] = (new \ReflectionProperty(\OCA\OpenRegister\Db\QueryPage::class, 'offset'))->getValue($page);
				if (count($offsets) === 1) {
					return $full;
				}

				return [self::member(uuid: 'last')];
			}
		);

		$lines = (new BulkJobOutcomeCsv(service: $service))->lines(job: new BulkJob());

		self::assertSame([0, BulkJobParams::MAX_PAGE], $offsets);
		self::assertCount(BulkJobParams::MAX_PAGE + 2, $lines);
		self::assertStringStartsWith('"last"', $lines[BulkJobParams::MAX_PAGE + 1]);
	}//end testAFullPageReadsTheNextPage()
}//end class
