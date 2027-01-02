<?php

/**
 * Unit test of the NOT EXISTS test of a report condition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);
namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * `NOT EXISTS votes(round = id AND participant.user = ME)` counts the rounds the reader has not voted in.
 *
 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
 */
class ReportAbsentRelationTest extends TestCase {

	private const CONDITION = "status = 'open' AND NOT EXISTS votes(round = id AND participant.user = ME)";

	/**
	 * The register of the test objects.
	 *
	 * @var Register
	 */
	private Register $register;

	/**
	 * The row reader that serves them.
	 *
	 * @var ReportRowReader&MockObject
	 */
	private ReportRowReader&MockObject $reader;

	/**
	 * Objects by schema slug.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $objects = [];

	/**
	 * Schema slugs the reader may not read.
	 *
	 * @var list<string>
	 */
	private array $unreadable = [];

	/**
	 * Count of reads by schema slug.
	 *
	 * @var array<string, int>
	 */
	private array $reads = [];

	/**
	 * Rounds, participants and votes, and a row reader over them.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new Register();
		$this->register->setId(4);
		$this->register->setSchemas([1, 2, 3]);
		$this->objects = [
			'rounds'       => [
				['status' => 'open', '@self' => ['uuid' => 'r1']],
				['status' => 'open', '@self' => ['uuid' => 'r2']],
				['status' => 'open', '@self' => ['uuid' => 'r3']],
				['status' => 'closed', '@self' => ['uuid' => 'r4']],
			],
			'participants' => [
				['user' => 'alice', '@self' => ['uuid' => 'pa']],
				['user' => 'bob', '@self' => ['uuid' => 'pb']],
			],
			'votes'        => [
				['round' => 'r1', 'participant' => 'pa', '@self' => ['uuid' => 'v1']],
				['round' => 'r2', 'participant' => 'pb', '@self' => ['uuid' => 'v2']],
				['round' => ['id' => 'r3'], 'participant' => 'pb', '@self' => ['uuid' => 'v3']],
			],
		];

		$this->reader = $this->createMock(ReportRowReader::class);
		$this->reader->method('pair')->willReturnCallback(
			function (string $registerRef, string $schemaRef): array {
				$ids  = ['rounds' => 1, 'votes' => 2, 'participants' => 3];
				$slug = $schemaRef;
				if ($schemaRef === 's') {
					$slug = 'rounds';
				}

				$schema = new Schema();
				$schema->setId($ids[$slug]);
				$schema->setSlug($slug);
				if ($schemaRef === 'votes') {
					$schema->setProperties(
						[
							'round'       => ['type' => 'string'],
							'participant' => ['type' => 'string', '$ref' => 'participants'],
						]
					);
				}

				return [$this->register, $schema];
			}
		);
		$this->reader->method('rows')->willReturnCallback(
			function (Register $register, Schema $schema, array $filter): Generator {
				$slug = (string) $schema->getSlug();
				$this->reads[$slug] = (($this->reads[$slug] ?? 0) + 1);
				if (in_array($slug, $this->unreadable, true) === true) {
					throw new NotAuthorizedException(message: 'no');
				}

				$wanted = ($filter['_ids'] ?? null);
				foreach ($this->objects[$slug] as $object) {
					if ($wanted === null || in_array($object['@self']['uuid'], $wanted, true) === true) {
						yield $object;
					}
				}
			}
		);
	}//end setUp()

	/**
	 * A counter for a signed-in user, or none.
	 *
	 * @param string|null $uid The user id.
	 *
	 * @return ReportConditionCount
	 */
	private function counter(?string $uid): ReportConditionCount {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new ReportConditionCount(reader: $this->reader, config: null, userSession: $session);
	}//end counter()

	/**
	 * The scope of the rounds.
	 *
	 * @return ReportReadScope
	 */
	private static function scope(): ReportReadScope {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);
		$window = new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), new DateTimeImmutable('2026-12-25'));

		return new ReportReadScope($source, $window);
	}//end scope()

	/**
	 * Only the open rounds the reader has not voted in count; a round the reader voted in is left out.
	 *
	 * @return void
	 */
	public function testCountsTheOpenRoundsTheReaderHasNotVotedIn(): void {
		$alice = $this->counter(uid: 'alice')->count(self::scope(), new ReportCondition(self::CONDITION));
		$bob   = $this->counter(uid: 'bob')->count(self::scope(), new ReportCondition(self::CONDITION));

		$this->assertSame(2, $alice, 'r2 and r3 are open and alice did not vote in them');
		$this->assertSame(1, $bob, 'bob voted in r2 and r3, so only r1 is left');
	}//end testCountsTheOpenRoundsTheReaderHasNotVotedIn()

	/**
	 * A reader without a participant object has voted in no round, so every open round counts.
	 *
	 * @return void
	 */
	public function testAReaderWithoutAParticipantCountsEveryOpenRound(): void {
		$this->assertSame(3, $this->counter(uid: 'carol')->count(self::scope(), new ReportCondition(self::CONDITION)));
		$this->assertSame(3, $this->counter(uid: null)->count(self::scope(), new ReportCondition(self::CONDITION)));
	}//end testAReaderWithoutAParticipantCountsEveryOpenRound()

	/**
	 * A vote the reader may not read is a read refusal, never a silent count.
	 *
	 * @return void
	 */
	public function testVotesTheReaderMayNotReadRefuseTheRender(): void {
		$this->unreadable = ['votes'];

		$this->expectException(NotAuthorizedException::class);
		$this->counter(uid: 'alice')->count(self::scope(), new ReportCondition(self::CONDITION));
	}//end testVotesTheReaderMayNotReadRefuseTheRender()

	/**
	 * The votes are read once per section, not once per round.
	 *
	 * @return void
	 */
	public function testTheVotesAreReadOnce(): void {
		$this->counter(uid: 'alice')->count(self::scope(), new ReportCondition(self::CONDITION));

		$this->assertSame(1, $this->reads['votes']);
	}//end testTheVotesAreReadOnce()

	/**
	 * Without other terms the link alone decides, and the condition names its own read needs.
	 *
	 * @return void
	 */
	public function testTheLinkAloneDecides(): void {
		$condition = new ReportCondition('NOT EXISTS votes(round = id)');

		$this->assertSame(['@self.uuid'], $condition->fields());
		$this->assertSame(1, $this->counter(uid: 'alice')->count(self::scope(), $condition), 'only the closed round r4 has no vote');
		$this->assertCount(1, $condition->absentRelations());
	}//end testTheLinkAloneDecides()

	/**
	 * A condition with no link term, a second link, an empty term or a loose NOT EXISTS is refused.
	 *
	 * @return void
	 */
	public function testMalformedTestsAreRefused(): void {
		$malformed = [
			'NOT EXISTS votes(participant.user = ME)',
			'NOT EXISTS votes(round = id AND round = id)',
			'NOT EXISTS votes()',
			'NOT EXISTS votes',
		];
		foreach ($malformed as $text) {
			try {
				new ReportCondition($text);
				$this->fail('Expected a refusal of '.$text);
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}
	}//end testMalformedTestsAreRefused()

	/**
	 * A condition evaluated without its related objects read says so instead of guessing.
	 *
	 * @return void
	 */
	public function testMatchingWithoutReadingTheRelatedObjectsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new ReportCondition('NOT EXISTS votes(round = id)'))->matches(['@self' => ['uuid' => 'r1']], new DateTimeImmutable('2026-12-25'));
	}//end testMatchingWithoutReadingTheRelatedObjectsIsRefused()
}//end class
