<?php

/**
 * Scenario test: a schema linked to several processing activities (avg-verwerkingsregister).
 *
 * A schema whose attribution names a different activity per action logs each
 * access under the activity that justified that specific action.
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
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCA\OpenRegister\Service\ProcessingLogService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\ProcessingLogService::class)]
#[CoversClass(\OCA\OpenRegister\Service\ProcessingAttribution::class)]
class ProcessingLogMultipleActivitiesScenarioTest extends TestCase {

	/**
	 * Two actions on one schema are logged under the two different activities that justify them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-activities-must-be-linked-to-schemas-containing-personal-data
	 */
	public function testEachActionIsLoggedUnderTheActivityTheSchemaNamesForIt(): void {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-processing' => [
					'logReads'    => true,
					'attribution' => ['read' => 'klachtenafhandeling', 'update' => 'dienstverlening-front-office'],
				],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setConfiguration([]);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$complaints = new Verwerkingsactiviteit();
		$complaints->setUuid('act-klachten');
		$complaints->setStatus('published');
		$frontOffice = new Verwerkingsactiviteit();
		$frontOffice->setUuid('act-front-office');
		$frontOffice->setStatus('published');
		$activities = $this->createMock(VerwerkingsactiviteitMapper::class);
		$activities->method('resolveReference')->willReturnCallback(
			static fn (string $reference): ?Verwerkingsactiviteit => match ($reference) {
				'klachtenafhandeling'          => $complaints,
				'dienstverlening-front-office' => $frontOffice,
				default                        => null,
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$batches = [];
		$log     = $this->createMock(ProcessingLogMapper::class);
		$log->method('insertBatch')->willReturnCallback(
			static function (array $entries) use (&$batches): int {
				$batches[] = $entries;
				return count($entries);
			}
		);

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
			foreach (['read', 'update'] as $action) {
				$object = new ObjectEntity();
				$object->setUuid('klantcontact-'.$action);
				$object->setRegister('3');
				$object->setSchema('5');
				$object->setOrganisation('gemeente-voorbeeld');
				$object->setObject(['naam' => 'x']);
				$service->recordRead(object: $object, read: new ProcessingRead(action: $action));
			}

			$this->assertSame(2, $service->flush());
		} finally {
			if ($wasCli !== null) {
				\OC::$CLI = $wasCli;
			}
		}

		$this->assertCount(1, $batches);
		$activityByObject = [];
		foreach ($batches[0] as $entry) {
			$this->assertInstanceOf(ProcessingLogEntry::class, $entry);
			$activityByObject[(string) $entry->getObjectUuid()] = $entry->getActivityId();
		}

		$this->assertSame(
			['klantcontact-read' => 'act-klachten', 'klantcontact-update' => 'act-front-office'],
			$activityByObject
		);
	}//end testEachActionIsLoggedUnderTheActivityTheSchemaNamesForIt()
}//end class
