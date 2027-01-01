<?php

/**
 * Scenario test: one request flushes as one batch (avg-verwerkingsregister OR-PA-5).
 *
 * A request reads a detail object and two related objects on an opted-in
 * schema. The three entries wait in the in-request buffer while the response
 * is rendered, and are written by a single batched insert when it is sent.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ProcessingLogEntry;
use OCA\OpenRegister\Db\ProcessingLogMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Service\ProcessingLogService;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\ProcessingLogService::class)]
#[CoversClass(\OCA\OpenRegister\Service\ProcessingConfigResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\ProcessingAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\ReadCaptureRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\ProcessingAnnotationReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ProcessingLogBatchFlushScenarioTest extends TestCase {

	/**
	 * A detail read and two relation reads buffer three entries and reach the mapper in exactly one insert.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-log-emission-must-be-batched-asynchronous-and-never-block-the-primary-action-or-pa-5
	 */
	public function testADetailReadAndTwoRelationReadsAreFlushedAsOneBatch(): void {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-processing' => [
					'logReads'    => true,
					'attribution' => ['default' => 'behandelen-omgevingsvergunning'],
				],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setConfiguration([]);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$activity = new Verwerkingsactiviteit();
		$activity->setUuid('act-omgevingsvergunning');
		$activity->setStatus('published');
		$activities = $this->createMock(VerwerkingsactiviteitMapper::class);
		$activities->method('resolveReference')->willReturn($activity);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$batches = [];
		$log     = $this->createMock(ProcessingLogMapper::class);
		$log->expects($this->once())
			->method('insertBatch')
			->willReturnCallback(
				static function (array $entries) use (&$batches): int {
					$batches[] = $entries;
					return count($entries);
				}
			);
		$log->expects($this->never())->method('insert');

		$service = new ProcessingLogService(
			logMapper: $log,
			vrwMapper: $activities,
			catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)),
			userSession: $session,
			logger: new NullLogger()
		);

		$wasCli = (class_exists('\OC', false) === true) ? \OC::$CLI : null;
		if ($wasCli !== null) {
			\OC::$CLI = false;
		}

		try {
			foreach (['detail-1', 'relation-1', 'relation-2'] as $uuid) {
				$object = new ObjectEntity();
				$object->setUuid($uuid);
				$object->setRegister('3');
				$object->setSchema('5');
				$object->setOrganisation('gemeente-voorbeeld');
				$object->setObject(['naam' => $uuid]);
				$service->recordRead(object: $object, read: new ProcessingRead(action: 'read'));
			}

			// While the response renders nothing has been written.
			$this->assertSame(3, $service->pendingCount());
			$this->assertSame([], $batches);

			$this->assertSame(3, $service->flush());
		} finally {
			if ($wasCli !== null) {
				\OC::$CLI = $wasCli;
			}
		}

		$this->assertCount(1, $batches);
		$this->assertSame(['detail-1', 'relation-1', 'relation-2'], array_map(static fn (ProcessingLogEntry $entry): ?string => $entry->getObjectUuid(), $batches[0]));
		$this->assertSame(0, $service->pendingCount());
	}//end testADetailReadAndTwoRelationReadsAreFlushedAsOneBatch()
}//end class
