<?php

/**
 * AuditTrailMapper ships what it writes to a configured audit sink, and records what did not arrive.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Audit\AuditSinkShipperInterface;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * The sink path of the audit write, on the migrated audit table.
 *
 * The database row is the record; the sink is a copy. A sink that loses an entry gets a gap row
 * on the trail (written straight, so the gap is not shipped into the same broken sink), and a sink
 * that fails outright is logged while the row stays.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class AuditTrailMapperSinkShippingTest extends TestCase {

	/**
	 * The migrated audit table.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * What the sink was handed, one list per call.
	 *
	 * @var array<int, array<int, AuditTrail>>
	 */
	private array $shipped = [];

	/**
	 * Errors the mapper logged.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * Builds the migrated audit table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
	}//end setUp()

	/**
	 * A sink that records what it is handed and behaves as the test says.
	 *
	 * @param bool        $configured Whether the sink is set up.
	 * @param string|null $loses      An error to report for every entry, as a sink that lost them.
	 * @param bool        $throws     Whether shipping fails outright.
	 *
	 * @return AuditSinkShipperInterface The sink.
	 */
	private function sink(bool $configured, ?string $loses = null, bool $throws = false): AuditSinkShipperInterface {
		$sink = $this->createMock(AuditSinkShipperInterface::class);
		$sink->method('isConfigured')->willReturn($configured);
		$recorder = null;
		$sink->method('setFailureRecorder')->willReturnCallback(
			static function (callable $given) use (&$recorder): void {
				$recorder = $given;
			}
		);
		$sink->method('shipMany')->willReturnCallback(
			function (array $entries) use (&$recorder, $loses, $throws): int {
				$this->shipped[] = $entries;
				if ($throws === true) {
					throw new RuntimeException('syslog socket closed');
				}

				if ($loses !== null) {
					foreach ($entries as $entry) {
						$recorder($entry, $loses);
					}

					return 0;
				}

				return count($entries);
			}
		);

		return $sink;
	}//end sink()

	/**
	 * The mapper, with the sink registered in its container.
	 *
	 * @param AuditSinkShipperInterface|null $sink The sink, or none registered.
	 *
	 * @return AuditTrailMapper The mapper.
	 */
	private function mapper(?AuditSinkShipperInterface $sink): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($sink): mixed {
				if ($id === AuditSinkShipperInterface::class && $sink !== null) {
					return $sink;
				}

				throw new RuntimeException('not registered: ' . $id);
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$user->method('getDisplayName')->willReturn('Beheerder');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		$logger = new class($this->errors) extends AbstractLogger {
			/**
			 * @param array<int, string> $errors Where errors go.
			 */
			public function __construct(private array &$errors) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				if ($level === 'error') {
					$this->errors[] = (string) $message;
				}
			}
		};

		return new AuditTrailMapper($this->database->idbConnection(), new AuditTrailMapperServices($container, $logger, $session, $request));
	}//end mapper()

	/**
	 * An object at a status.
	 *
	 * @param string $status The status.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function zaak(string $status): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('a1b2c3d4-0000-4000-8000-000000000007');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['status' => $status]);

		return $object;
	}//end zaak()

	/**
	 * The audit rows in id order.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(): array {
		return $this->database->connection()->fetchAllAssociative('SELECT * FROM openregister_audit_trails ORDER BY id');
	}//end rows()

	/**
	 * A configured sink receives the row as written.
	 *
	 * @return void
	 */
	public function testAConfiguredSinkReceivesTheWrittenRow(): void {
		$this->mapper($this->sink(configured: true))->createAuditTrail(old: self::zaak('nieuw'), new: self::zaak('in behandeling'));

		$rows = $this->rows();
		$this->assertCount(1, $rows);
		$this->assertCount(1, $this->shipped);
		$this->assertCount(1, $this->shipped[0]);
		$this->assertSame($rows[0]['uuid'], $this->shipped[0][0]->getUuid());
		$this->assertSame((int) $rows[0]['id'], (int) $this->shipped[0][0]->getId(), 'the row ships with its id');
		$this->assertSame([], $this->errors);
	}//end testAConfiguredSinkReceivesTheWrittenRow()

	/**
	 * A bulk write ships each chunk once, after its ids are read back.
	 *
	 * @return void
	 */
	public function testABulkWriteShipsEachChunkWithItsIds(): void {
		$entries = [];
		foreach (['nieuw', 'in behandeling', 'afgerond'] as $status) {
			$entries[] = ['old' => null, 'new' => self::zaak($status), 'action' => 'create'];
		}

		$this->mapper($this->sink(configured: true))->insertAuditTrails(entries: $entries, chunkSize: 2);

		$rows = $this->rows();
		$this->assertCount(3, $rows);
		$this->assertSame([2, 1], array_map('count', $this->shipped));
		$shipped = array_merge(...$this->shipped);
		$this->assertSame(array_column($rows, 'uuid'), array_map(static fn (AuditTrail $entry): string => $entry->getUuid(), $shipped));
		$this->assertSame(array_map('intval', array_column($rows, 'id')), array_map(static fn (AuditTrail $entry): int => (int) $entry->getId(), $shipped), 'no line ships with a null id');
	}//end testABulkWriteShipsEachChunkWithItsIds()

	/**
	 * A sink that is not set up is never handed anything.
	 *
	 * @return void
	 */
	public function testASinkThatIsNotSetUpIsNotUsed(): void {
		$this->mapper($this->sink(configured: false))->createAuditTrail(old: self::zaak('nieuw'), new: self::zaak('in behandeling'));
		$this->mapper(null)->createAuditTrail(old: self::zaak('in behandeling'), new: self::zaak('afgerond'));

		$this->assertCount(2, $this->rows());
		$this->assertSame([], $this->shipped);
	}//end testASinkThatIsNotSetUpIsNotUsed()

	/**
	 * An entry the sink lost leaves a gap row naming it, and the gap row is not shipped.
	 *
	 * @return void
	 */
	public function testALostEntryLeavesAGapRowThatIsNotShipped(): void {
		$this->mapper($this->sink(configured: true, loses: 'collector refused: 503'))->createAuditTrail(old: self::zaak('nieuw'), new: self::zaak('in behandeling'));

		$rows = $this->rows();
		$this->assertCount(2, $rows);
		$this->assertSame(AuditSinkShipperInterface::ACTION_SINK_FAILED, $rows[1]['action']);
		$this->assertSame('system', $rows[1]['user']);
		$this->assertSame('System', $rows[1]['user_name']);
		$summary = json_decode((string) $rows[1]['result_summary'], true);
		$this->assertSame('collector refused: 503', $summary['error']);
		$this->assertSame($rows[0]['uuid'], $summary['firstUnshippedUuid']);
		$this->assertSame((int) $rows[0]['id'], (int) $summary['firstUnshippedId']);
		$this->assertNotSame($rows[0]['uuid'], $rows[1]['uuid']);
		$this->assertCount(1, $this->shipped, 'the gap row is not shipped into the sink that lost the entry');
	}//end testALostEntryLeavesAGapRowThatIsNotShipped()

	/**
	 * A sink that fails outright is logged; the row stays.
	 *
	 * @return void
	 */
	public function testASinkThatFailsOutrightIsLoggedAndTheRowStays(): void {
		$this->mapper($this->sink(configured: true, throws: true))->createAuditTrail(old: self::zaak('nieuw'), new: self::zaak('in behandeling'));

		$this->assertCount(1, $this->rows());
		$this->assertSame(['[AuditSink] Shipping failed outright; the database entries are unaffected.'], $this->errors);
	}//end testASinkThatFailsOutrightIsLoggedAndTheRowStays()
}//end class
