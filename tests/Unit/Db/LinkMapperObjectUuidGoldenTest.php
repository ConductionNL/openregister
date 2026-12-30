<?php

/**
 * Golden test for the object-uuid queries of the integration link mappers.
 *
 * Records the query and the result of findByObjectUuid(), deleteByObjectUuid()
 * and countByObjectUuid() on every link mapper that has them.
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

use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AnalyticsLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\BookmarkLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CalendarLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CollectiveLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\ContactLinkMapper::class)]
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
#[CoversClass(\OCA\OpenRegister\Db\TimeTrackerLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\XwikiLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AnalyticsLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\BookmarkLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\CalendarLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\CollectiveLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\CospendLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\DeckLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\FormLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\OpenProjectLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\PhotoLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\PollLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\TalkLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\TimeTrackerLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\XwikiLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class LinkMapperObjectUuidGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/link-mapper-object-uuid-golden.json';

	private const MAPPERS = [
		'AnalyticsLink', 'BookmarkLink', 'CalendarLink', 'CollectiveLink', 'ContactLink', 'CospendLink',
		'DeckLink', 'EmailLink', 'FlowLink', 'FormLink', 'MapLink', 'OpenProjectLink', 'PhotoLink',
		'PollLink', 'TalkLink', 'TimeTrackerLink', 'XwikiLink',
	];

	public function testQueriesMatchGolden(): void {
		$actual = [];
		foreach (self::MAPPERS as $short) {
			$class = 'OCA\\OpenRegister\\Db\\' . $short . 'Mapper';
			foreach (['findByObjectUuid', 'deleteByObjectUuid', 'countByObjectUuid'] as $method) {
				if (method_exists($class, $method) === false) {
					continue;
				}

				foreach (['rows' => [['id' => 4], ['id' => 9]], 'empty' => []] as $rowName => $rows) {
					$actual["$short $method $rowName"] = $this->record(new $class($this->connection()), $method, $rows);
				}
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
	}//end testQueriesMatchGolden()

	private function record(object $mapper, string $method, array $rows): array {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = [$rows];
		$result = $mapper->$method('obj-uuid-1');
		if (is_array($result) === true) {
			$result = array_map(static fn ($e) => [get_class($e), $e->getId()], $result);
		}

		return ['result' => $result, 'queries' => $this->queryLog];
	}//end record()

	private function connection(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return $db;
	}//end connection()
}//end class
