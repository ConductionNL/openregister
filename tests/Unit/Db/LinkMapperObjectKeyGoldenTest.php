<?php

/**
 * Golden test for the find and delete of one object link by a second key.
 *
 * Records every query-builder call and the result of each link mapper's
 * findByObjectAnd...() (row found and not found) and deleteByObjectAnd...().
 * Re-record with UPDATE_GOLDEN=1.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AnalyticsLinkMapper;
use OCA\OpenRegister\Db\BookmarkLinkMapper;
use OCA\OpenRegister\Db\CollectiveLinkMapper;
use OCA\OpenRegister\Db\CospendLinkMapper;
use OCA\OpenRegister\Db\DeckLinkMapper;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Db\FlowLinkMapper;
use OCA\OpenRegister\Db\FormLinkMapper;
use OCA\OpenRegister\Db\MapLinkMapper;
use OCA\OpenRegister\Db\OpenProjectLinkMapper;
use OCA\OpenRegister\Db\PhotoLinkMapper;
use OCA\OpenRegister\Db\PollLinkMapper;
use OCA\OpenRegister\Db\TalkLinkMapper;
use OCA\OpenRegister\Db\XwikiLinkMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AnalyticsLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\BookmarkLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CollectiveLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CospendLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\DeckLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\EmailLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FormLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\MapLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\OpenProjectLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\PhotoLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\PollLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TalkLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\XwikiLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AnalyticsLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\BookmarkLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\CollectiveLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\DeckLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\OpenProjectLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\PhotoLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\PollLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\TalkLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\XwikiLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
class LinkMapperObjectKeyGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/link-mapper-object-key-golden.json';

	private static function calls(): array {
		return [
			[AnalyticsLinkMapper::class, 'findByObjectAndReport', 'deleteByObjectAndReport', 5],
			[BookmarkLinkMapper::class, 'findByObjectAndBookmark', 'deleteByObjectAndBookmark', 6],
			[CollectiveLinkMapper::class, 'findByObjectAndPage', 'deleteByObjectAndPage', 7],
			[CospendLinkMapper::class, null, 'deleteByObjectAndId', 8],
			[DeckLinkMapper::class, 'findByObjectAndCard', 'deleteByObjectAndCard', 9],
			[EmailLinkMapper::class, 'findByObjectAndMessage', null, 10],
			[FlowLinkMapper::class, 'findByObjectAndOperation', 'deleteByObjectAndOperation', 11],
			[FormLinkMapper::class, null, 'deleteByObjectAndForm', 12],
			[MapLinkMapper::class, 'findByObjectAndFavorite', 'deleteByObjectAndFavorite', 13],
			[OpenProjectLinkMapper::class, 'findByObjectAndWorkPackage', 'deleteByObjectAndWorkPackage', 14],
			[PhotoLinkMapper::class, 'findByObjectAndAlbum', 'deleteByObjectAndAlbum', 15],
			[PollLinkMapper::class, 'findByObjectAndPoll', 'deleteByObjectAndPoll', 16],
			[TalkLinkMapper::class, 'findByObjectAndRoom', 'deleteByObjectAndRoom', 'room-tok'],
			[XwikiLinkMapper::class, 'findByObjectAndPage', 'deleteByObjectAndPage', 'Main.Page'],
		];
	}//end calls()

	public function testObjectKeyReadsAndDeletesMatchGolden(): void {
		$actual = [];
		foreach (self::calls() as [$class, $find, $delete, $key]) {
			$short = substr($class, strrpos($class, '\\') + 1);
			if ($find !== null) {
				$actual["{$short} {$find} found"] = $this->call(class: $class, call: [$find, $key, [[['id' => 3, 'object_uuid' => 'obj-1']]]]);
				$actual["{$short} {$find} missing"] = $this->call(class: $class, call: [$find, $key, [[]]]);
			}

			if ($delete !== null) {
				$actual["{$short} {$delete}"] = $this->call(class: $class, call: [$delete, $key, []]);
			}
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name] ?? null, $name);
		}

		$this->assertSame(array_keys($expected), array_keys($actual));
	}//end testObjectKeyReadsAndDeletesMatchGolden()

	private function call(string $class, array $call): array {
		[$method, $key, $rows] = $call;
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = $rows;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		$outcome = [];
		try {
			$result = (new $class($db))->$method('obj-1', $key);
			$outcome['result'] = is_object($result) === true ? get_class($result) . '#' . $result->getId() : $result;
		} catch (\Throwable $e) {
			$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
		}

		$outcome['queries'] = $this->queryLog;
		return $outcome;
	}//end call()
}//end class
