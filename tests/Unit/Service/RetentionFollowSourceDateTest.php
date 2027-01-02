<?php

/**
 * Direct tests for RetentionService::followSourceDate, which no unit test called by name: the related-retention
 * job's entry point that gives a record its nomination or follows its action date to a moved source date.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCA\OpenRegister\Service\Archival\SelectielijstStorage;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\RetentionRules;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Service\RetentionRuntime;
use OCA\OpenRegister\Service\RetentionStores;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class RetentionFollowSourceDateTest extends TestCase {

	/**
	 * The service under test, over real calculators and resolvers.
	 *
	 * @var RetentionService
	 */
	private RetentionService $service;

	protected function setUp(): void {
		$objectMapper   = $this->createMock(MagicMapper::class);
		$schemaMapper   = $this->createMock(SchemaMapper::class);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$settings       = $this->createMock(ObjectRetentionHandler::class);
		$settings->method('getArchivalSettingsOnly')->willReturn(['selectielijstRegister' => null, 'selectielijstSchema' => null]);
		$logger  = $this->createMock(LoggerInterface::class);
		$catalog = new SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $objectMapper);

		$this->service = new RetentionService(
			new RetentionStores(objectMapper: $catalog->tables(), schemaMapper: $catalog->schemas(), registerMapper: $catalog->registers(), auditMapper: $this->createMock(AuditTrailMapper::class)),
			new RetentionRules(
				$settings,
				$this->createMock(RetentionRowScanner::class),
				new ArchiveActionDateCalculator($objectMapper, $logger),
				new SelectielijstResolver(
					new SelectielijstStorage(settings: $settings, catalog: $catalog, writer: $this->createMock(ObjectWriterInterface::class)),
					$logger
				)
			),
			new RetentionRuntime($this->createMock(IUserSession::class), $logger),
		);
	}

	/**
	 * @param array<string, mixed> $archive The schema's archive block.
	 *
	 * @return Schema
	 */
	private function schema(array $archive): Schema {
		$schema = new Schema();
		$schema->setArchive($archive);

		return $schema;
	}

	/**
	 * @param array<string, mixed> $retention The record's retention block.
	 *
	 * @return ObjectEntity
	 */
	private function record(array $retention): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setCreated(new \DateTime('2026-03-01T00:00:00Z'));
		$object->setRetention($retention);

		return $object;
	}

	public function testAnArchiveThatIsNotEnabledFollowsNothing(): void {
		$object = $this->record(['bewaartermijn' => 'P5Y', 'archiefnominatie' => 'vernietigen', 'archiefactiedatum' => '1999-01-01']);

		$this->assertFalse($this->service->followSourceDate($object, $this->schema([])));
		$this->assertFalse($this->service->followSourceDate($object, $this->schema(['enabled' => false, 'defaultNominatie' => 'vernietigen'])));
		$this->assertSame('1999-01-01', $object->getRetention()['archiefactiedatum']);
	}

	public function testARecordWithoutNominationWaitsForADefaultNomination(): void {
		$object = $this->record([]);

		$this->assertFalse($this->service->followSourceDate($object, $this->schema(['enabled' => true, 'defaultBewaartermijn' => 'P5Y'])));
		$this->assertSame([], $object->getRetention());
	}

	public function testARecordWithoutNominationGetsNominationAndDateTogether(): void {
		$object = $this->record([]);

		$moved = $this->service->followSourceDate(
			$object,
			$this->schema(['enabled' => true, 'defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y'])
		);

		$this->assertTrue($moved);
		$this->assertSame('vernietigen', $object->getRetention()['archiefnominatie']);
		$this->assertNotNull($object->getRetention()['archiefactiedatum']);
	}

	public function testANominatedRecordFollowsItsDateAndAnUnchangedDateIsNoChange(): void {
		$schema = $this->schema(['enabled' => true, 'defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y']);
		$object = $this->record(['archiefnominatie' => 'vernietigen', 'bewaartermijn' => 'P5Y', 'archiefactiedatum' => '1999-01-01']);

		$this->assertTrue($this->service->followSourceDate($object, $schema));
		$followed = $object->getRetention()['archiefactiedatum'];
		$this->assertNotSame('1999-01-01', $followed);
		$this->assertSame('vernietigen', $object->getRetention()['archiefnominatie'], 'the nomination is not given again');

		$this->assertFalse($this->service->followSourceDate($object, $schema), 'followed once, nothing moves the second time');
		$this->assertSame($followed, $object->getRetention()['archiefactiedatum']);
	}

	public function testATransferredRecordKeepsItsDate(): void {
		$object = $this->record(
			['archiefnominatie' => 'bewaren', 'archiefstatus' => 'transferred', 'bewaartermijn' => 'P5Y', 'archiefactiedatum' => '1999-01-01']
		);

		$this->assertFalse($this->service->followSourceDate($object, $this->schema(['enabled' => true, 'defaultNominatie' => 'vernietigen'])));
		$this->assertSame('1999-01-01', $object->getRetention()['archiefactiedatum']);
	}
}
