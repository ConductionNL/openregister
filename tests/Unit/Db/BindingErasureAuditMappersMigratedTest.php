<?php

/**
 * Three small mappers against the tables the app's migrations create.
 *
 * The configuration binding, erasure preview and quality audit mappers were
 * only reached through mocked query builders. These tests run their queries as
 * SQL on the migrated `openregister_config_bindings`,
 * `openregister_erasure_previews` and `openregister_quality_audits` tables:
 * lookups by subject, bundle, id and uuid, their order, the status narrowing,
 * the scheduled filter, paging, and the stamps the write paths set.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ConfigurationBinding;
use OCA\OpenRegister\Db\ConfigurationBindingMapper;
use OCA\OpenRegister\Db\ErasurePreview;
use OCA\OpenRegister\Db\ErasurePreviewMapper;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ConfigurationBindingMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\ErasurePreviewMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\QualityAuditMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationBinding::class)]
#[UsesClass(\OCA\OpenRegister\Db\ErasurePreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\QualityAudit::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class BindingErasureAuditMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_config_bindings',
				'openregister_erasure_previews',
				'openregister_quality_audits',
			]
		);
	}//end setUp()

	/**
	 * A binding is found by its subject; bundles list in subject order, all bindings by bundle then subject.
	 *
	 * @return void
	 */
	public function testBindingReads(): void {
		$mapper = new ConfigurationBindingMapper(db: $this->database->idbConnection());
		foreach ([['b', 'zaak'], ['a', 'taak'], ['b', 'besluit'], ['a', 'adres']] as [$bundle, $subject]) {
			$mapper->createFromArray(data: ['bundle' => $bundle, 'subject' => $subject, 'subjectType' => 'schema']);
		}

		$found = $mapper->findBySubject(subject: 'zaak');
		self::assertInstanceOf(ConfigurationBinding::class, $found);
		self::assertSame('b', $found->getBundle());
		self::assertNull($mapper->findBySubject(subject: 'unknown'));

		$subjects = static fn (array $rows): array => array_map(
			static fn (ConfigurationBinding $row): string => $row->getBundle().'/'.$row->getSubject(),
			$rows
		);
		self::assertSame(['b/besluit', 'b/zaak'], $subjects($mapper->findByBundle(bundle: 'b')));
		self::assertSame([], $mapper->findByBundle(bundle: 'c'));
		self::assertSame(['a/adres', 'a/taak', 'b/besluit', 'b/zaak'], $subjects($mapper->findAllBindings()));
	}//end testBindingReads()

	/**
	 * createFromArray fills uuid and stamps and keeps a given created; save restamps; remove deletes.
	 *
	 * @return void
	 */
	public function testBindingWrites(): void {
		$mapper  = new ConfigurationBindingMapper(db: $this->database->idbConnection());
		$created = new DateTime('2026-01-02 03:04:05');
		$binding = $mapper->createFromArray(
			data: ['bundle' => 'a', 'subject' => 'zaak', 'subjectType' => 'schema', 'uuid' => 'given-uuid', 'created' => $created]
		);
		self::assertSame('given-uuid', $binding->getUuid());
		self::assertSame('2026-01-02 03:04:05', $binding->getCreated()->format('Y-m-d H:i:s'));
		self::assertNotNull($binding->getUpdated());

		$fresh = $mapper->createFromArray(data: ['bundle' => 'a', 'subject' => 'taak', 'subjectType' => 'schema']);
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $fresh->getUuid());
		self::assertNotNull($fresh->getCreated());

		$binding->setUpdated(new DateTime('2000-01-01'));
		$binding->setBundle('moved');
		$mapper->save(binding: $binding);
		$saved = $mapper->findBySubject(subject: 'zaak');
		self::assertSame('moved', $saved->getBundle());
		self::assertGreaterThan(2000, (int) $saved->getUpdated()->format('Y'));

		$mapper->remove(binding: $saved);
		self::assertNull($mapper->findBySubject(subject: 'zaak'));
		self::assertCount(1, $mapper->findAllBindings());
	}//end testBindingWrites()

	/**
	 * Previews read by id and uuid; by subject newest first, narrowed by status when given.
	 *
	 * @return void
	 */
	public function testErasurePreviewReads(): void {
		$mapper = new ErasurePreviewMapper(db: $this->database->idbConnection());
		$first  = $mapper->createFromArray(data: ['subject' => 'jan', 'eraseMode' => 'pseudonymise']);
		$mapper->createFromArray(data: ['subject' => 'piet', 'eraseMode' => 'pseudonymise']);
		$third = $mapper->createFromArray(
			data: ['subject' => 'jan', 'eraseMode' => 'pseudonymise', 'status' => ErasurePreview::STATUS_APPROVED]
		);

		self::assertSame(ErasurePreview::STATUS_PENDING, $first->getStatus());
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $first->getUuid());
		self::assertSame($first->getUuid(), $mapper->find(id: $first->getId())->getUuid());
		self::assertSame($third->getId(), $mapper->findByUuid(uuid: (string) $third->getUuid())->getId());

		$ids = static fn (array $rows): array => array_map(static fn (ErasurePreview $row): int => $row->getId(), $rows);
		self::assertSame([$third->getId(), $first->getId()], $ids($mapper->findBySubject(subject: 'jan')));
		self::assertSame([$first->getId()], $ids($mapper->findBySubject(subject: 'jan', status: ErasurePreview::STATUS_PENDING)));
		self::assertSame([], $mapper->findBySubject(subject: 'klaas'));

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid(uuid: 'missing');
	}//end testErasurePreviewReads()

	/**
	 * createFromArray keeps a given uuid, status and created; save restamps updated and writes the change.
	 *
	 * @return void
	 */
	public function testErasurePreviewWrites(): void {
		$mapper  = new ErasurePreviewMapper(db: $this->database->idbConnection());
		$preview = $mapper->createFromArray(
			data: [
				'subject'   => 'jan',
				'eraseMode' => 'pseudonymise',
				'uuid'      => 'given-uuid',
				'status'    => ErasurePreview::STATUS_CONSUMED,
				'created'   => new DateTime('2026-01-02 03:04:05'),
			]
		);
		self::assertSame('given-uuid', $preview->getUuid());
		self::assertSame(ErasurePreview::STATUS_CONSUMED, $preview->getStatus());
		self::assertSame('2026-01-02', $preview->getCreated()->format('Y-m-d'));

		$preview->setUpdated(new DateTime('2000-01-01'));
		$preview->setApprovedBy('admin');
		$mapper->save(preview: $preview);
		$saved = $mapper->find(id: $preview->getId());
		self::assertSame('admin', $saved->getApprovedBy());
		self::assertGreaterThan(2000, (int) $saved->getUpdated()->format('Y'));
	}//end testErasurePreviewWrites()

	/**
	 * A quality audit with the given name and schedule.
	 *
	 * @param QualityAuditMapper $mapper   The mapper.
	 * @param string             $name     The name.
	 * @param string|null        $schedule The schedule.
	 *
	 * @return QualityAudit
	 */
	private static function audit(QualityAuditMapper $mapper, string $name, ?string $schedule): QualityAudit {
		$audit = new QualityAudit();
		$audit->setName($name);
		$audit->setRegisterRef('reg');
		$audit->setSchemaRef('schema');
		$audit->setTolerance(1.0);
		$audit->setSchedule($schedule);

		return $mapper->persist(audit: $audit);
	}//end audit()

	/**
	 * Audits page by name then id; scheduled lists only audits with a schedule, by id.
	 *
	 * @return void
	 */
	public function testQualityAuditReads(): void {
		$mapper = new QualityAuditMapper(db: $this->database->idbConnection());
		$bravo  = self::audit($mapper, 'bravo', 'daily');
		$alpha  = self::audit($mapper, 'alpha', null);
		$alpha2 = self::audit($mapper, 'alpha', 'weekly');
		$charlie = self::audit($mapper, 'charlie', null);

		$ids = static fn (array $rows): array => array_map(static fn (QualityAudit $row): int => $row->getId(), $rows);
		self::assertSame(
			[$alpha->getId(), $alpha2->getId(), $bravo->getId(), $charlie->getId()],
			$ids($mapper->findPage(query: new ListQuery(limit: ListQuery::UNBOUNDED)))
		);
		self::assertSame([$alpha2->getId(), $bravo->getId()], $ids($mapper->findPage(query: new ListQuery(limit: 2, offset: 1))));
		self::assertSame([$bravo->getId(), $alpha2->getId()], $ids($mapper->findScheduled()));
		self::assertSame('bravo', $mapper->find(id: $bravo->getId())->getName());
	}//end testQualityAuditReads()

	/**
	 * Persist inserts a new audit with uuid and stamps, keeps a given uuid, updates a stored one, remove deletes.
	 *
	 * @return void
	 */
	public function testQualityAuditWrites(): void {
		$mapper = new QualityAuditMapper(db: $this->database->idbConnection());
		$audit  = self::audit($mapper, 'alpha', null);
		self::assertNotNull($audit->getId());
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $audit->getUuid());
		self::assertNotNull($audit->getCreated());
		self::assertNotNull($audit->getUpdated());

		$given = new QualityAudit();
		$given->setName('given');
		$given->setRegisterRef('reg');
		$given->setSchemaRef('schema');
		$given->setTolerance(0.5);
		$given->setUuid('given-uuid');
		self::assertSame('given-uuid', $mapper->persist(audit: $given)->getUuid());

		$id = $audit->getId();
		$audit->setSchedule('daily');
		$mapper->persist(audit: $audit);
		self::assertSame($id, $audit->getId());
		self::assertSame('daily', $mapper->find(id: $id)->getSchedule());
		self::assertCount(2, $mapper->findPage(query: new ListQuery(limit: ListQuery::UNBOUNDED)));

		$mapper->remove(audit: $audit);
		self::assertCount(1, $mapper->findPage(query: new ListQuery(limit: ListQuery::UNBOUNDED)));
		$this->expectException(DoesNotExistException::class);
		$mapper->find(id: $id);
	}//end testQualityAuditWrites()
}//end class
