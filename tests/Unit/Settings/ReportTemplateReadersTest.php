<?php

/**
 * Who reads a report template: its owner, its listed readers and reader
 * groups, administrators, and everyone for a template without an owner.
 *
 * The test loads the authorization block and properties of the real
 * `report-templates` schema from lib/Settings/report_templates_register.json
 * and asks both enforcement paths: the single-object read
 * (PermissionHandler, which the render and the scheduled export go through)
 * and the list (the SQL MagicRbacHandler emits).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-template-owner-readers/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\Rbac\MemberOfResolver;
use OCA\OpenRegister\Service\Rbac\SchemaRegisterLookup;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The `report-templates` read rule, on the read and the list path alike.
 */
class ReportTemplateReadersTest extends TestCase {

	/**
	 * The templates: data per uuid. `_owner` (who saved the row) is the
	 * migration account for every one, so only the template's own fields
	 * decide who reads it.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const TEMPLATES = [
		'olga-private' => ['owner' => 'olga', 'shared' => 'private', 'readers' => ['mia'], 'readerGroups' => ['board']],
		'olga-shared' => ['owner' => 'olga', 'shared' => 'readers', 'readers' => ['mia'], 'readerGroups' => ['board']],
		'woo-bundled' => [],
	];

	/**
	 * Group membership per user. `admin` is Nextcloud's administrator group.
	 *
	 * @var array<string, list<string>>
	 */
	private const GROUPS = [
		'olga' => ['staff'],
		'mia' => ['staff'],
		'bert' => ['staff', 'board'],
		'kees' => ['staff'],
		'root' => ['admin'],
	];

	/**
	 * The `report-templates` schema as the register file declares it.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/report_templates_register.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);
		$declared = $register['components']['schemas']['report-templates'];

		$schema = new Schema();
		$schema->setId(91);
		$schema->setSlug('report-templates');
		$schema->setProperties($declared['properties']);
		$schema->setAuthorization($declared['authorization']);
		return $schema;
	}//end schema()

	/**
	 * The real permission handler and list handler for one user.
	 *
	 * @param string $uid The user.
	 *
	 * @return array{0: PermissionHandler, 1: MagicRbacHandler}
	 */
	private function handlers(string $uid): array {
		$groupIds = (self::GROUPS[$uid] ?? []);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn($groupIds);
		$groups->method('isAdmin')->willReturn(in_array('admin', $groupIds, true));
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $who, string $group): bool => in_array($group, $groupIds, true)
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => $default
		);

		$schemas = $this->createMock(SchemaMapper::class);
		$registers = $this->createMock(RegisterMapper::class);
		$objects = $this->createMock(MagicMapper::class);
		$evaluator = new OperatorEvaluator(new NullLogger());
		$container = $this->createMock(ContainerInterface::class);
		$matcher = new ConditionMatcher(
			new ConditionUserResolvers($session, $groups, new MemberOfResolver(new SchemaRegisterLookup($schemas, $registers), $container, $evaluator, new NullLogger())),
			$container,
			$evaluator,
			new NullLogger()
		);

		$permissions = PermissionHandlerFactory::create($session, $users, $groups, $schemas, $objects, $matcher, $appConfig, new NullLogger(), $container);

		$container->method('get')->willReturnCallback(
			static function (string $id) use ($permissions, $registers, $objects) {
				if ($id === PermissionHandlerInterface::class) {
					return $permissions;
				}

				if ($id === RegisterMapper::class) {
					return $registers;
				}

				if ($id === MagicMapper::class) {
					return $objects;
				}

				throw new \RuntimeException('Not in this test: ' . $id);
			}
		);

		$rbac = new MagicRbacHandler(
			identity: new MagicMapperIdentity(userSession: $session, groupManager: $groups, userManager: $users),
			settings: new MagicRbacSettings(appConfig: $appConfig),
			support: new MagicRbacSupport(conditionMatcher: $matcher, container: $container, logger: new NullLogger())
		);

		return [$permissions, $rbac];
	}//end handlers()

	/**
	 * The templates the single-object read admits for a user and action.
	 *
	 * @param string $uid    The caller.
	 * @param string $action The action.
	 *
	 * @return list<string> The uuids.
	 */
	private function admitted(string $uid, string $action = 'read'): array {
		[$permissions] = $this->handlers(uid: $uid);
		$schema = self::schema();

		$admitted = [];
		foreach (self::TEMPLATES as $uuid => $data) {
			$object = new ObjectEntity();
			$object->setUuid($uuid);
			$object->setOwner('migration');
			$object->setObject($data);
			$ask = (new PermissionAsk(schema: $schema, action: $action))->askedBy(userId: $uid, objectOwner: 'migration')->about(object: $object, register: null);
			if ($permissions->hasPermission(ask: $ask) === true) {
				$admitted[] = $uuid;
			}
		}

		sort($admitted);
		return $admitted;
	}//end admitted()

	/**
	 * The templates the list returns for a user, through the emitted SQL.
	 *
	 * @param string $uid The caller.
	 *
	 * @return list<string> The uuids.
	 */
	private function listed(string $uid): array {
		[, $rbac] = $this->handlers(uid: $uid);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(
			static fn ($value): string => "'" . str_replace("'", "''", (string)$value) . "'"
		);
		$queryBuilder = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$queryBuilder->method('getConnection')->willReturn($connection);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());

		$organisation = $this->createMock(MagicOrganizationHandler::class);
		$organisation->method('resolveOrganizationScope')->willReturn(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-home']]);
		$organisation->method('isAdminOverrideEnabled')->willReturn(false);

		$search = new MagicSearchHandler(
			$db,
			new NullLogger(),
			$rbac,
			$organisation,
			$this->createMock(SchemaTypeConverter::class),
			$this->createMock(DateTimeNormalizer::class),
			relatedRows: $this->createMock(RelatedRowQueryApplier::class)
		);
		$conditions = $search->buildWhereClause(request: new WhereClauseRequest(query: [], table: new MagicReadTable(schema: self::schema())));

		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->sqliteCreateFunction('JSON_UNQUOTE', static fn ($value) => $value, 1);
		$pdo->sqliteCreateFunction('JSON_QUOTE', static fn ($value): string => json_encode($value), 1);
		$pdo->sqliteCreateFunction(
			'JSON_CONTAINS',
			static fn ($list, $value): int => (int)in_array(json_decode((string)$value, true), (array)json_decode((string)$list, true), true),
			2
		);
		$pdo->exec(
			'CREATE TABLE t (_uuid TEXT, _owner TEXT, _organisation TEXT, _authorization TEXT,'
			. ' _deleted TEXT, _archived TEXT, _status TEXT, _expires TEXT, _published TEXT, _depublished TEXT,'
			. ' owner TEXT, shared TEXT, readers TEXT, reader_groups TEXT)'
		);
		$insert = $pdo->prepare("INSERT INTO t (_uuid, _owner, _organisation, owner, shared, readers, reader_groups) VALUES (?, 'migration', 'org-home', ?, ?, ?, ?)");
		foreach (self::TEMPLATES as $uuid => $data) {
			$readers = isset($data['readers']) === true ? json_encode($data['readers']) : null;
			$groups = isset($data['readerGroups']) === true ? json_encode($data['readerGroups']) : null;
			$insert->execute([$uuid, ($data['owner'] ?? null), ($data['shared'] ?? null), $readers, $groups]);
		}

		$where = '';
		if ($conditions !== []) {
			$where = ' WHERE ' . implode(' AND ', $conditions);
		}

		return $pdo->query('SELECT _uuid FROM t' . $where . ' ORDER BY _uuid')->fetchAll(PDO::FETCH_COLUMN);
	}//end listed()

	/**
	 * A private template is read only by its owner (and an administrator):
	 * `mia` is in its readers list, but it is not shared, so she does not see it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-template-owner-readers/specs/rapportage-bi-export/spec.md#scenario-a-private-template-is-read-only-by-its-owner
	 */
	public function testAPrivateTemplateIsReadOnlyByItsOwner(): void {
		$this->assertSame(['olga-private', 'olga-shared', 'woo-bundled'], $this->admitted(uid: 'olga'), 'olga reads');
		$this->assertSame(['olga-private', 'olga-shared', 'woo-bundled'], $this->listed(uid: 'olga'), 'olga lists');

		$this->assertNotContains('olga-private', $this->admitted(uid: 'mia'), 'mia read a private template');
		$this->assertNotContains('olga-private', $this->listed(uid: 'mia'), 'mia listed a private template');
	}//end testAPrivateTemplateIsReadOnlyByItsOwner()

	/**
	 * An administrator reads every template.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-template-owner-readers/specs/rapportage-bi-export/spec.md#scenario-a-private-template-is-read-only-by-its-owner
	 */
	public function testAnAdministratorReadsEveryTemplate(): void {
		$this->assertSame(['olga-private', 'olga-shared', 'woo-bundled'], $this->admitted(uid: 'root'));
		$this->assertSame(['olga-private', 'olga-shared', 'woo-bundled'], $this->listed(uid: 'root'));
	}//end testAnAdministratorReadsEveryTemplate()

	/**
	 * A shared template is read by a listed reader and by a member of a
	 * listed group, and by nobody else apart from its owner and administrators.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-template-owner-readers/specs/rapportage-bi-export/spec.md#scenario-a-shared-template-is-read-by-its-readers
	 */
	public function testASharedTemplateIsReadByItsReaders(): void {
		foreach (['mia', 'bert'] as $uid) {
			$this->assertSame(['olga-shared', 'woo-bundled'], $this->admitted(uid: $uid), $uid . ' reads');
			$this->assertSame(['olga-shared', 'woo-bundled'], $this->listed(uid: $uid), $uid . ' lists');
		}

		$this->assertSame(['woo-bundled'], $this->admitted(uid: 'kees'), 'kees is neither reader nor in a reader group');
		$this->assertSame(['woo-bundled'], $this->listed(uid: 'kees'), 'kees is neither reader nor in a reader group');
	}//end testASharedTemplateIsReadByItsReaders()

	/**
	 * A template without an owner stays readable to every signed-in user, and
	 * stays editable as before; an owned template is edited by its owner only.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-template-owner-readers/specs/rapportage-bi-export/spec.md#scenario-templates-without-an-owner-keep-working
	 */
	public function testTemplatesWithoutAnOwnerKeepWorking(): void {
		$this->assertContains('woo-bundled', $this->admitted(uid: 'kees'));
		$this->assertContains('woo-bundled', $this->listed(uid: 'kees'));

		$this->assertSame(['woo-bundled'], $this->admitted(uid: 'mia', action: 'update'), 'a reader may not edit');
		$this->assertSame(['olga-private', 'olga-shared', 'woo-bundled'], $this->admitted(uid: 'olga', action: 'update'));
	}//end testTemplatesWithoutAnOwnerKeepWorking()

	/**
	 * The four sharing properties are declared, and the schema does not close
	 * itself to properties it does not name (a section's `x-planninq-display`,
	 * a list under `dataSource.filters`).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-template-owner-readers/specs/rapportage-bi-export/spec.md#scenario-unnamed-properties-survive-a-save
	 */
	public function testTheSharingPropertiesAreDeclaredAndUnnamedOnesAllowed(): void {
		$properties = self::schema()->getProperties();
		foreach (['owner', 'shared', 'readers', 'readerGroups'] as $name) {
			$this->assertArrayHasKey($name, $properties);
			$this->assertNotEmpty($properties[$name]['title'] ?? null, $name . ' has a title');
			$this->assertNotEmpty($properties[$name]['description'] ?? null, $name . ' has a description');
		}

		$this->assertSame(['private', 'readers'], $properties['shared']['enum']);
		$this->assertNotSame(false, ($properties['sections']['items']['additionalProperties'] ?? true));
		$this->assertNotSame(false, ($properties['dataSource']['additionalProperties'] ?? true));
		$this->assertNotSame(false, ($properties['dataSource']['properties']['filters']['additionalProperties'] ?? true));
		$this->assertArrayNotHasKey('properties', $properties['dataSource']['properties']['filters'], 'filters names no property, so project may hold a list');
	}//end testTheSharingPropertiesAreDeclaredAndUnnamedOnesAllowed()
}//end class
