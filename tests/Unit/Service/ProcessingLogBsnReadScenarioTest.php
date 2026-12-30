<?php

/**
 * Scenario test: reading a BSN-bearing object is logged (avg-verwerkingsregister OR-PA-3).
 *
 * A handler opens an object of a schema that opts in with `logReads: true`,
 * attributes its processing to "Behandelen omgevingsvergunning" and names a
 * BSN subject-identifier field. The read must leave one processing-log entry
 * with action read, the handler as actor, channel ui, the object reference
 * and the BSN subject; and the entry's activity must be the attributed one,
 * so its doelbinding (purpose) and rechtsgrond (legal basis) resolve from it.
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
use OCA\OpenRegister\Service\ProcessingLogLookups;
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
#[UsesClass(\OCA\OpenRegister\Service\ProcessingLogLookups::class)]
class ProcessingLogBsnReadScenarioTest extends TestCase {

	/**
	 * Handler jan opens an opted-in BSN object: one read entry, channel ui, resolving to the activity's purpose and basis.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-objects-on-opted-in-schemas-must-produce-processing-log-entries-or-pa-3
	 */
	public function testReadingABsnBearingObjectIsLoggedAgainstTheAttributedActivity(): void {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-processing' => [
					'logReads'        => true,
					'attribution'     => ['default' => 'behandelen-omgevingsvergunning'],
					'subjectIdFields' => ['BSN' => 'bsn'],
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
		$activity->setName('Behandelen omgevingsvergunning');
		$activity->setPurpose('Beoordelen van een aanvraag omgevingsvergunning');
		$activity->setLegalBasis('Wettelijke verplichting (art. 6 lid 1 sub c AVG)');
		$activity->setStatus('published');

		$activities = $this->createMock(VerwerkingsactiviteitMapper::class);
		$activities->expects($this->atLeastOnce())
			->method('resolveReference')
			->with('behandelen-omgevingsvergunning')
			->willReturn($activity);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$written = [];
		$log     = $this->createMock(ProcessingLogMapper::class);
		$log->expects($this->once())
			->method('insertBatch')
			->willReturnCallback(
				static function (array $entries) use (&$written): int {
					$written = $entries;
					return count($entries);
				}
			);

		$service = new ProcessingLogService(
			logMapper: $log,
			lookups: new ProcessingLogLookups(catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)), activities: $activities),
			userSession: $session,
			logger: new NullLogger()
		);

		$object = new ObjectEntity();
		$object->setUuid('vergunning-42');
		$object->setRegister('3');
		$object->setSchema('5');
		$object->setOrganisation('gemeente-voorbeeld');
		$object->setObject(['bsn' => '123456782', 'naam' => 'Aanvraag dakkapel']);

		// The UI detail read: no channel or actor given, so both come from the request.
		// Under a booted Nextcloud (the CI unit run) \OC::$CLI is true and the service would call it a
		// background read; this scenario is a web request, so the runtime says so for its duration.
		$wasCli = (class_exists('\OC', false) === true) ? \OC::$CLI : null;
		if ($wasCli !== null) {
			\OC::$CLI = false;
		}

		try {
			$service->recordRead(object: $object, read: new ProcessingRead(action: 'read'));
			$this->assertSame(1, $service->flush());
		} finally {
			if ($wasCli !== null) {
				\OC::$CLI = $wasCli;
			}
		}

		$this->assertCount(1, $written);
		/** @var ProcessingLogEntry $entry */
		$entry = $written[0];
		$this->assertSame('read', $entry->getAction());
		$this->assertSame('jan', $entry->getActor());
		$this->assertSame('ui', $entry->getChannel());
		$this->assertSame('vergunning-42', $entry->getObjectUuid());
		$this->assertSame('3', $entry->getRegisterId());
		$this->assertSame('5', $entry->getSchemaId());
		$this->assertSame('BSN', $entry->getSubjectIdType());
		$this->assertSame('123456782', $entry->getSubjectIdValue());

		// The entry names the attributed activity, through which doelbinding and rechtsgrond resolve.
		$this->assertSame($activity->getUuid(), $entry->getActivityId());
		$this->assertSame('Beoordelen van een aanvraag omgevingsvergunning', $activity->getPurpose());
		$this->assertSame('Wettelijke verplichting (art. 6 lid 1 sub c AVG)', $activity->getLegalBasis());

	}//end testReadingABsnBearingObjectIsLoggedAgainstTheAttributedActivity()
}//end class
