<?php

/**
 * A parent change recomputes its children, through the real save path.
 *
 * openspec/changes/archive/2026-12-05-recompute-and-reindex-on-demand task 2.3 (REQ-RRD-002): a
 * case type is renamed through ObjectService::saveObject(); every case that
 * materialises the type's name through `@ref.caseType.name` reads the new name
 * afterwards, and a filter on that value finds them. Up to the refresher's
 * sync limit that happens inside the parent's save; at the limit the save
 * queues one CalculationRecomputeJob, which this test runs the way cron does.
 *
 * Needs a real, installed Nextcloud with OpenRegister enabled (run from
 * apps/openregister inside the server tree); it fails rather than skips
 * without one.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\BackgroundJob\CalculationRecomputeJob;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher;
use OCA\OpenRegister\Service\ObjectService;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A renamed case type reaches the cases that read its name.
 */
class ParentChangeRecomputesChildrenTest extends TestCase {

	private const OLD_NAME = 'Kapvergunning';

	private const NEW_NAME = 'Omgevingsvergunning kappen';

	/**
	 * Random suffix for this run's slugs and users.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * The signed-in admin the saves run as.
	 *
	 * @var IUser|null
	 */
	private ?IUser $officer = null;

	/**
	 * Rows to delete in tearDown, per table.
	 *
	 * @var array<string, list<int>>
	 */
	private array $created = ['openregister_schemas' => [], 'openregister_registers' => []];

	/**
	 * Magic tables to drop in tearDown.
	 *
	 * @var list<string>
	 */
	private array $tables = [];

	/**
	 * Boot the server and sign in an admin.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$serverRoot = '';
		if (class_exists(\OC::class, false) === true && isset(\OC::$SERVERROOT) === true) {
			$serverRoot = (string)\OC::$SERVERROOT;
		}

		if ($serverRoot === '' || is_file($serverRoot . '/occ') === false) {
			$this->fail('ParentChangeRecomputesChildrenTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();
		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);

		$officer = \OC::$server->get(IUserManager::class)->createUser('recompute-officer-' . $this->suffix, 'Recompute-' . $this->suffix . '-Pass-9!');
		$this->assertInstanceOf(IUser::class, $officer, 'the officer account could not be created');
		$this->officer = $officer;
		\OC::$server->get(\OCP\IGroupManager::class)->get('admin')?->addUser($officer);
		\OC::$server->get(IUserSession::class)->setUser($officer);
	}//end setUp()

	/**
	 * Remove the jobs, tables, schemas, registers and the user this test made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server->get(IUserSession::class)->setUser(null);

		$db = \OC::$server->get(IDBConnection::class);
		foreach ($this->tables as $table) {
			try {
				$db->prepare('DROP TABLE IF EXISTS ' . $table)->execute();
			} catch (\Throwable $e) {
				// Already gone.
			}
		}

		foreach ($this->created as $table => $ids) {
			foreach ($ids as $id) {
				$qb = $db->getQueryBuilder();
				$qb->delete($table)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
				$qb->executeStatement();
			}
		}

		$this->officer?->delete();

		parent::tearDown();
	}//end tearDown()

	/**
	 * Below the sync limit the parent's own save refreshes the child.
	 *
	 * @return void
	 */
	public function testARenamedCaseTypeReachesItsCaseInTheSameSave(): void {
		// GIVEN a case type and one case that materialises the type's name.
		$table    = $this->caseRegister();
		$caseType = $this->save(table: $table, schema: $table['caseType'], data: ['name' => self::OLD_NAME]);
		$case     = $this->save(
			table: $table,
			schema: $table['case'],
			data: ['title' => 'Eik Dorpsstraat 4', 'caseType' => (string)$caseType->getUuid()]
		);
		$this->assertSame(self::OLD_NAME, $this->read(table: $table, uuid: (string)$case->getUuid())['caseTypeName'] ?? null, 'the case did not materialise the type name at save');

		// WHEN the case type is renamed through the object service.
		$this->save(table: $table, schema: $table['caseType'], data: ['name' => self::NEW_NAME], uuid: (string)$caseType->getUuid());

		// THEN the case reads the new name, and a filter on it finds the case.
		$this->assertSame(self::NEW_NAME, $this->read(table: $table, uuid: (string)$case->getUuid())['caseTypeName'] ?? null, 'the case still reads the old name');
		$this->assertSame([(string)$case->getUuid()], $this->hits(table: $table, name: self::NEW_NAME));
		$this->assertSame([], $this->hits(table: $table, name: self::OLD_NAME));
	}//end testARenamedCaseTypeReachesItsCaseInTheSameSave()

	/**
	 * At the sync limit the save queues one recorded run that refreshes every child.
	 *
	 * @return void
	 */
	public function testAtTheSyncLimitTheRenameQueuesOneRunThatReachesEveryCase(): void {
		// GIVEN a case type and as many cases as one save refreshes.
		$table    = $this->caseRegister();
		$caseType = $this->save(table: $table, schema: $table['caseType'], data: ['name' => self::OLD_NAME]);
		$cases    = $this->insertCases(table: $table, caseType: (string)$caseType->getUuid(), count: ReferencedCalculationRefresher::SYNC_LIMIT);

		// WHEN the case type is renamed through the object service.
		$this->save(table: $table, schema: $table['caseType'], data: ['name' => self::NEW_NAME], uuid: (string)$caseType->getUuid());

		// THEN the save left the cases alone and queued exactly one recompute run over them.
		$this->assertSame(self::OLD_NAME, $this->read(table: $table, uuid: $cases[0])['caseTypeName'] ?? null, 'the save refreshed in the request although the set is at the limit');
		$jobs = $this->queuedRunsFor(table: $table);
		$this->assertCount(1, $jobs, 'the rename did not queue exactly one recompute run');

		// WHEN that run executes, as cron runs it.
		$jobList = \OC::$server->get(IJobList::class);
		$jobs[0]->start($jobList);

		// THEN every case reads the new name, a filter on it finds them all, and the run is gone.
		$this->assertSame(self::NEW_NAME, $this->read(table: $table, uuid: $cases[0])['caseTypeName'] ?? null);
		$this->assertSame(self::NEW_NAME, $this->read(table: $table, uuid: $cases[(count($cases) - 1)])['caseTypeName'] ?? null);
		$hits = $this->hits(table: $table, name: self::NEW_NAME);
		sort($hits);
		sort($cases);
		$this->assertSame($cases, $hits, 'not every case is found under the new name');
		$this->assertSame([], $this->queuedRunsFor(table: $table), 'the run stayed queued after it ran');
	}//end testAtTheSyncLimitTheRenameQueuesOneRunThatReachesEveryCase()

	/**
	 * A register with a case type schema and a case schema reading its name.
	 *
	 * @return array{register: Register, caseType: Schema, case: Schema}
	 */
	private function caseRegister(): array {
		$schemas  = \OC::$server->get(SchemaMapper::class);
		$caseType = $schemas->createFromArray(
			[
				'title'      => 'Case type ' . $this->suffix,
				'slug'       => 'casetype-' . $this->suffix,
				'properties' => ['name' => ['type' => 'string', 'title' => 'Name', 'maxLength' => 255]],
			]
		);
		$this->created['openregister_schemas'][] = (int)$caseType->getId();

		$case = $schemas->createFromArray(
			[
				'title'         => 'Case ' . $this->suffix,
				'slug'          => 'case-' . $this->suffix,
				'properties'    => [
					'title'        => ['type' => 'string', 'title' => 'Title', 'maxLength' => 255],
					'caseType'     => ['type' => 'string', 'title' => 'Case type', 'maxLength' => 255],
					'caseTypeName' => ['type' => 'string', 'title' => 'Case type name', 'maxLength' => 255],
				],
				'configuration' => [
					'x-openregister-references'   => [
						'caseType' => ['schema' => 'casetype-' . $this->suffix, 'mode' => 'relatedObject', 'field' => 'caseType'],
					],
					'x-openregister-calculations' => [
						'caseTypeName' => [
							'type'        => 'string',
							'materialise' => true,
							'expression'  => ['prop' => '@ref.caseType.name'],
						],
					],
				],
			]
		);
		$this->created['openregister_schemas'][] = (int)$case->getId();

		$register = \OC::$server->get(RegisterMapper::class)->createFromArray(
			[
				'title'   => 'Recompute register ' . $this->suffix,
				'slug'    => 'recompute-' . $this->suffix,
				'schemas' => [(int)$caseType->getId(), (int)$case->getId()],
			]
		);
		$this->created['openregister_registers'][] = (int)$register->getId();

		$mapper = \OC::$server->get(MagicMapper::class);
		foreach ([$caseType, $case] as $schema) {
			$mapper->ensureTableForRegisterSchema($register, $schema);
			$this->tables[] = 'oc_' . $mapper->getTableNameForRegisterSchema($register, $schema);
		}

		return ['register' => $register, 'caseType' => $caseType, 'case' => $case];
	}//end caseRegister()

	/**
	 * Save one object through ObjectService::saveObject().
	 *
	 * @param array{register: Register, caseType: Schema, case: Schema} $table  The register.
	 * @param Schema                                                     $schema The schema to save in.
	 * @param array<string, mixed>                                       $data   The object data.
	 * @param string|null                                                $uuid   The object to update, null to create.
	 *
	 * @return ObjectEntity
	 */
	private function save(array $table, Schema $schema, array $data, ?string $uuid=null): ObjectEntity {
		return \OC::$server->get(ObjectService::class)->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: (string)$table['register']->getId(), schema: (string)$schema->getId()),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * Insert cases straight into the magic table, carrying the type name as it is now.
	 *
	 * @param array{register: Register, caseType: Schema, case: Schema} $table    The register.
	 * @param string                                                     $caseType The case type's uuid.
	 * @param int                                                        $count    How many.
	 *
	 * @return list<string> The case uuids.
	 */
	private function insertCases(array $table, string $caseType, int $count): array {
		$mapper = \OC::$server->get(MagicMapper::class);
		$uuids  = [];
		for ($i = 0; $i < $count; $i++) {
			$entity = new ObjectEntity();
			$entity->setUuid(Uuid::v4()->toRfc4122());
			$entity->setRegister((string)$table['register']->getId());
			$entity->setSchema((string)$table['case']->getId());
			$entity->setObject(['title' => 'Boom ' . $i, 'caseType' => $caseType, 'caseTypeName' => self::OLD_NAME]);
			$entity->setOwner($this->officer?->getUID());
			$mapper->insertObjectIn(new RegisterSchema(register: $table['register'], schema: $table['case']), new MagicObjectInsert(entity: $entity, dispatchEvents: false, failIfExists: false));
			$uuids[] = (string)$entity->getUuid();
		}

		return $uuids;
	}//end insertCases()

	/**
	 * The stored data of one case.
	 *
	 * @param array{register: Register, caseType: Schema, case: Schema} $table The register.
	 * @param string                                                     $uuid  The case.
	 *
	 * @return array<string, mixed>
	 */
	private function read(array $table, string $uuid): array {
		return (\OC::$server->get(MagicMapper::class)->find(
			identifier: $uuid,
			register: $table['register'],
			schema: $table['case'],
			_rbac: false,
			_multitenancy: false
		)->getObject() ?? []);
	}//end read()

	/**
	 * The cases a filter on the materialised name finds.
	 *
	 * @param array{register: Register, caseType: Schema, case: Schema} $table The register.
	 * @param string                                                     $name  The name to filter on.
	 *
	 * @return list<string> The uuids found.
	 */
	private function hits(array $table, string $name): array {
		$rows = \OC::$server->get(MagicMapper::class)->findAllInRegisterSchemaTable(
			table: new RegisterSchema(register: $table['register'], schema: $table['case']),
			listing: new ListQuery(limit: 1000, filters: ['caseTypeName' => $name])
		);

		return array_values(array_map(static fn (ObjectEntity $row): string => (string)$row->getUuid(), $rows));
	}//end hits()

	/**
	 * The queued recompute runs over this register's case table.
	 *
	 * @param array{register: Register, caseType: Schema, case: Schema} $table The register.
	 *
	 * @return list<\OCP\BackgroundJob\IJob>
	 */
	private function queuedRunsFor(array $table): array {
		$found = [];
		foreach (\OC::$server->get(IJobList::class)->getJobsIterator(CalculationRecomputeJob::class, null, 0) as $job) {
			$argument = $job->getArgument();
			if (is_array($argument) === true
				&& (int)($argument['register'] ?? 0) === (int)$table['register']->getId()
				&& (int)($argument['schema'] ?? 0) === (int)$table['case']->getId()
			) {
				$found[] = $job;
			}
		}

		return $found;
	}//end queuedRunsFor()
}//end class
