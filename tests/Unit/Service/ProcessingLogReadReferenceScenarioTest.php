<?php

/**
 * Scenario test: a read of personal data is logged with its processing activity (avg-verwerkingsregister).
 *
 * A schema linked to an activity logs a read under that activity, with the
 * acting user, the action, the object and the schema.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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
class ProcessingLogReadReferenceScenarioTest extends TestCase {

	/**
	 * A read of an object on a linked schema is logged with the activity, user, action, object and schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-activities-must-be-linked-to-schemas-containing-personal-data
	 */
	public function testAReadIsLoggedWithTheActivityTheSchemaIsLinkedTo(): void {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-processing' => [
					'logReads'    => true,
					'attribution' => ['read' => 'uitvoering-wmo-aanvraag'],
				],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setConfiguration([]);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$wmo = new Verwerkingsactiviteit();
		$wmo->setUuid('act-wmo');
		$wmo->setStatus('published');
		$activities = $this->createMock(VerwerkingsactiviteitMapper::class);
		$activities->method('resolveReference')->willReturnCallback(
			static fn (string $reference): ?Verwerkingsactiviteit => ($reference === 'uitvoering-wmo-aanvraag') ? $wmo : null
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('medewerker-1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$entries = [];
		$log     = $this->createMock(ProcessingLogMapper::class);
		$log->method('insertBatch')->willReturnCallback(
			static function (array $batch) use (&$entries): int {
				$entries = array_merge($entries, $batch);
				return count($batch);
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
			$object = new ObjectEntity();
			$object->setUuid('inwoner-123');
			$object->setRegister('3');
			$object->setSchema('5');
			$object->setOrganisation('gemeente-voorbeeld');
			$object->setObject(['naam' => 'x']);
			$service->recordRead(object: $object, read: new ProcessingRead(action: 'read'));

			$this->assertSame(1, $service->flush());
		} finally {
			if ($wasCli !== null) {
				\OC::$CLI = $wasCli;
			}
		}

		$this->assertCount(1, $entries);
		$entry = $entries[0];
		$this->assertInstanceOf(ProcessingLogEntry::class, $entry);
		$this->assertSame('act-wmo', $entry->getActivityId());
		$this->assertSame('medewerker-1', $entry->getActor());
		$this->assertSame('read', $entry->getAction());
		$this->assertSame('inwoner-123', $entry->getObjectUuid());
		$this->assertSame('5', $entry->getSchemaId());
	}//end testAReadIsLoggedWithTheActivityTheSchemaIsLinkedTo()
}//end class
