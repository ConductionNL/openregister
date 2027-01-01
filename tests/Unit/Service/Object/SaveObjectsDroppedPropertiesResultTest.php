<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\BulkRowChecks;
use OCA\OpenRegister\Service\Object\BulkSaveReporting;
use OCA\OpenRegister\Service\Object\BulkSaveSession;
use OCA\OpenRegister\Service\Object\BulkSaveStores;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkDroppedProperties;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveRun;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveTimings;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A finished bulk save lists the dropped property names per uuid, and leaves the key out when none were dropped.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObjects::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkRowChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveReporting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkDroppedProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveTimings::class)]
final class SaveObjectsDroppedPropertiesResultTest extends TestCase {

	/**
	 * A service whose dropped-property collector is the one given.
	 *
	 * @param BulkDroppedProperties|null $collector The collector of the run.
	 *
	 * @return SaveObjects
	 */
	private function service(?BulkDroppedProperties $collector): SaveObjects {
		$service = new SaveObjects(
			stores: new BulkSaveStores(
				catalog: new SchemaCatalog(
					registers: $this->createMock(RegisterMapper::class),
					schemas: $this->createMock(SchemaMapper::class),
					tables: $this->createMock(MagicMapper::class)
				),
				saveHandler: $this->createMock(SaveObject::class)
			),
			session: new BulkSaveSession(
				userSession: $this->createMock(IUserSession::class),
				organisationService: $this->createMock(OrganisationService::class)
			),
			reporting: new BulkSaveReporting(logger: new NullLogger(), db: null),
			checks: new BulkRowChecks()
		);
		(new ReflectionProperty(SaveObjects::class, 'droppedProperties'))->setValue($service, $collector);

		return $service;
	}//end service()

	/**
	 * The result of a finished run with nothing saved.
	 *
	 * @param SaveObjects $service The service.
	 *
	 * @return array<string, mixed>
	 */
	private function finish(SaveObjects $service): array {
		$run = new BulkSaveRun();
		$run->timings = new BulkSaveTimings();
		$run->result = ['saved' => [], 'updated' => [], 'unchanged' => []];

		return (new ReflectionMethod(SaveObjects::class, 'finishBulkResult'))->invoke($service, $run, 0);
	}//end finish()

	/**
	 * Two objects saved with `bogus` come back with `bogus` listed for both uuids.
	 *
	 * @return void
	 */
	public function testTheResultListsTheDroppedPropertyForBothObjects(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);
		$collector = new BulkDroppedProperties(logger: new NullLogger());
		$collector->record(uuid: 'a', data: ['title' => 'x', 'bogus' => 1], schema: $schema);
		$collector->record(uuid: 'b', data: ['title' => 'y', 'bogus' => 2], schema: $schema);

		$result = $this->finish($this->service($collector));

		$this->assertSame(['a' => ['bogus'], 'b' => ['bogus']], $result['droppedProperties']);
	}//end testTheResultListsTheDroppedPropertyForBothObjects()

	/**
	 * A run that dropped nothing carries no `droppedProperties` key.
	 *
	 * @return void
	 */
	public function testTheResultOmitsTheKeyWhenNothingWasDropped(): void {
		$result = $this->finish($this->service(new BulkDroppedProperties(logger: new NullLogger())));

		$this->assertArrayNotHasKey('droppedProperties', $result);
	}//end testTheResultOmitsTheKeyWhenNothingWasDropped()
}//end class
