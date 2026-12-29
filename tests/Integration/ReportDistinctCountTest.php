<?php

/**
 * A report's distinct count runs on OpenRegister's own stored objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A `count_distinct` report section, total and grouped, over stored objects through the aggregation runner,
 * with the reading user's rights.
 *
 * The reader may read only the completions whose `learner` is their account (`read` matches `learner` on `$userId`); one completion
 * belongs to another user and must not be counted.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
class ReportDistinctCountTest extends TestCase {

	/**
	 * Random suffix for this run's slugs, group and users.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * The users this test created.
	 *
	 * @var array<int, IUser>
	 */
	private array $users = [];

	/**
	 * Rows to delete afterwards, by table.
	 *
	 * @var array<string, array<int, int>>
	 */
	private array $created = ['openregister_schemas' => [], 'openregister_registers' => []];

	/**
	 * Magic tables to drop afterwards.
	 *
	 * @var array<int, string>
	 */
	private array $tables = [];

	/**
	 * Load the apps and create the reading user, the other user and their group.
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
			$this->fail('ReportDistinctCountTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();
		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);

		$groups = \OC::$server->get(IGroupManager::class);
		$group = $groups->createGroup($this->group());
		foreach (['reader', 'other'] as $role) {
			$user = \OC::$server->get(IUserManager::class)->createUser($role . '-' . $this->suffix, 'Distinct-' . $this->suffix . '-Pass-9!');
			$this->assertInstanceOf(IUser::class, $user, 'the ' . $role . ' account could not be created');
			$group?->addUser($user);
			$this->users[$role] = $user;
		}

		// The test runs from the command line, where Nextcloud can run incognito and then
		// answers no user at all; the read gate must see the reader, so leave incognito mode.
		\OC_User::setIncognitoMode(false);
		\OC::$server->get(IUserSession::class)->setUser($this->users['reader']);
	}//end setUp()

	/**
	 * Drop the tables, delete the register and schema, the users and the group.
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

		foreach ($this->users as $user) {
			$user->delete();
		}

		\OC::$server->get(IGroupManager::class)->get($this->group())?->delete();

		parent::tearDown();
	}//end tearDown()

	/**
	 * A person who completed the same lesson twice counts that lesson once.
	 *
	 * @return void
	 */
	public function testAGroupedDistinctCountCountsARepeatedLessonOnce(): void {
		// GIVEN completions where the same person completed lesson-a twice.
		[$register, $schema] = $this->completions();

		// WHEN a grouped section by userId counts distinct lessonSlug, as the reader.
		$groups = $this->section(
			register: $register,
			schema: $schema,
			section: ['groupBy' => 'userId', 'metric' => 'count_distinct', 'field' => 'lessonSlug']
		);

		// THEN anna counts two lessons (a twice, b once), bram one, and nobody the reader cannot read appears.
		$this->assertSame(['anna' => 2, 'bram' => 1], $this->byKey(groups: $groups));
	}//end testAGroupedDistinctCountCountsARepeatedLessonOnce()

	/**
	 * A total distinct count is the number of different people the reader may read.
	 *
	 * @return void
	 */
	public function testATotalDistinctCountCountsDifferentPeopleTheReaderMayRead(): void {
		// GIVEN the same completions, one of them (carla's) owned by another user.
		[$register, $schema] = $this->completions();

		// WHEN a total section counts distinct userId, as the reader.
		$groups = $this->section(
			register: $register,
			schema: $schema,
			section: ['type' => 'total', 'metric' => 'count_distinct', 'field' => 'userId', 'title' => 'People']
		);

		// THEN it is the two people the reader may read; carla, whom only the other user may read, is not counted.
		$this->assertCount(1, $groups);
		$this->assertSame(2, (int)$groups[0]['value']);
	}//end testATotalDistinctCountCountsDifferentPeopleTheReaderMayRead()

	/**
	 * The test group's name.
	 *
	 * @return string
	 */
	private function group(): string {
		return 'distinct-readers-' . $this->suffix;
	}//end group()

	/**
	 * A register with a completions schema whose read rule lets a group member read only the objects whose `learner` is them,
	 * and five stored completions: four of the reader's, one of the other user's.
	 *
	 * @return array{0: Register, 1: Schema}
	 */
	private function completions(): array {
		$schema = \OC::$server->get(SchemaMapper::class)->createFromArray(
			[
				'title' => 'Completion ' . $this->suffix,
				'slug' => 'completion-' . $this->suffix,
				'properties' => [
					'userId' => ['type' => 'string', 'title' => 'User', 'maxLength' => 255],
					'lessonSlug' => ['type' => 'string', 'title' => 'Lesson', 'maxLength' => 255],
					'learner' => ['type' => 'string', 'title' => 'Account that may read it', 'maxLength' => 255],
				],
				'authorization' => [
					'read' => [['group' => $this->group(), 'match' => ['learner' => '$userId']]],
				],
			]
		);
		$this->created['openregister_schemas'][] = (int)$schema->getId();

		$register = \OC::$server->get(RegisterMapper::class)->createFromArray(
			[
				'title' => 'Distinct register ' . $this->suffix,
				'slug' => 'distinct-' . $this->suffix,
				'schemas' => [(int)$schema->getId()],
			]
		);
		$this->created['openregister_registers'][] = (int)$register->getId();

		$mapper = \OC::$server->get(MagicMapper::class);
		$mapper->ensureTableForRegisterSchema($register, $schema);
		$this->tables[] = 'oc_' . $mapper->getTableNameForRegisterSchema($register, $schema);

		// The save pipeline stamps an object with the writer's active organisation, and the aggregation
		// runner scopes every read to the reader's. These rows are inserted straight into the magic table,
		// so they carry the reader's organisation explicitly; the read rule alone then decides who counts.
		\OC::$server->get(IUserSession::class)->setUser($this->users['reader']);
		$organisation = \OC::$server->get(OrganisationService::class)->getActiveOrganisation()?->getUuid();
		$this->assertNotNull($organisation, 'the reader has no active organisation');

		$rows = [
			['anna', 'lesson-a', 'reader'],
			['anna', 'lesson-a', 'reader'],
			['anna', 'lesson-b', 'reader'],
			['bram', 'lesson-a', 'reader'],
			['carla', 'lesson-c', 'other'],
		];
		foreach ($rows as [$userId, $lesson, $owner]) {
			$entity = new ObjectEntity();
			$entity->setUuid(Uuid::v4()->toRfc4122());
			$entity->setRegister((string)$register->getId());
			$entity->setSchema((string)$schema->getId());
			$entity->setObject(['userId' => $userId, 'lessonSlug' => $lesson, 'learner' => $this->users[$owner]->getUID()]);
			$entity->setOwner($this->users[$owner]->getUID());
			$entity->setOrganisation($organisation);
			$mapper->insertObjectIn(
				table: new RegisterSchema(register: $register, schema: $schema),
				insert: new MagicObjectInsert(entity: $entity, dispatchEvents: false)
			);
		}

		return [$register, $schema];
	}//end completions()

	/**
	 * One section's groups, rendered as the reader over this year.
	 *
	 * @param Register $register The register.
	 * @param Schema $schema The schema.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function section(Register $register, Schema $schema, array $section): array {
		\OC::$server->get(IUserSession::class)->setUser($this->users['reader']);

		$template = ['dataSource' => ['register' => (string)$register->getId(), 'schema' => (string)$schema->getId()]];
		$year = date('Y');
		$data = \OC::$server->get(ReportSectionQuery::class)->data(
			new ReportSectionSource(template: $template, section: $section),
			$section,
			new ReportPeriod($year . '-01-01', $year . '-12-31')
		);

		return (array)($data['groups'] ?? []);
	}//end section()

	/**
	 * Groups as key => integer value, sorted by key.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 *
	 * @return array<string, int>
	 */
	private function byKey(array $groups): array {
		$values = [];
		foreach ($groups as $group) {
			$values[(string)$group['key']] = (int)$group['value'];
		}

		ksort($values);
		return $values;
	}//end byKey()
}//end class
