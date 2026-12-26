<?php

/**
 * The read predicate is compiled into the query, so the total and every page
 * count only the rows the caller may see (rbac-scopes REQ-PPD-005).
 *
 * The predicate the handler emits is run against real rows on SQLite: 100
 * objects of which 12 belong to the caller under the authenticated self rule.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#scenario-the-total-counts-only-what-the-caller-may-see
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and PDO use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The total and the pages are computed over the permitted set.
 */
class MagicRbacRowPredicatePagingTest extends TestCase {

	/**
	 * The page size the scenario lists with.
	 */
	private const PAGE_SIZE = 10;

	/**
	 * A handler for a signed-in caller in the given groups.
	 *
	 * @param string        $userId The caller.
	 * @param array<string> $groups The caller's groups.
	 *
	 * @return MagicRbacHandler
	 */
	private function handlerFor(string $userId, array $groups): MagicRbacHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$groupManager->method('isAdmin')->willReturn(false);

		$conditionMatcher = $this->createMock(ConditionMatcher::class);
		$conditionMatcher->method('resolveDynamicValue')->willReturnCallback(
			static function (mixed $value) use ($userId): mixed {
				if ($value === '$userId') {
					return $userId;
				}

				return $value;
			}
		);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $userSession,
				groupManager: $groupManager,
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(appConfig: $this->createMock(IAppConfig::class)),
			support: new MagicRbacSupport(
				conditionMatcher: $conditionMatcher,
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger()
			),
			resolvers: new RbacResolvers(
				objectScopeResolver: null,
				objectGrantResolver: null,
				denyResolver: new DenyResolver(new DenyEntryMatcher())
			)
		);
	}//end handlerFor()

	/**
	 * 100 objects: 12 about the caller, the rest about others and owned by someone else.
	 *
	 * @return PDO
	 */
	private function seed(): PDO {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		// The predicate speaks MySQL's JSON functions; SQLite's json_extract
		// already answers unquoted text.
		$unquote = static fn (?string $value): ?string => $value;
		if (method_exists($pdo, 'createFunction') === true) {
			$pdo->createFunction('JSON_UNQUOTE', $unquote, 1);
		} else {
			$pdo->sqliteCreateFunction('JSON_UNQUOTE', $unquote, 1);
		}

		$pdo->exec(
			'CREATE TABLE objects (id INTEGER PRIMARY KEY, _uuid TEXT, _owner TEXT, _authorization TEXT, _status TEXT, learner_id TEXT)'
		);
		$insert = $pdo->prepare('INSERT INTO objects (id, _uuid, _owner, _authorization, _status, learner_id) VALUES (?, ?, ?, ?, ?, ?)');
		for ($id = 1; $id <= 100; $id++) {
			$learner = 'learner-' . $id;
			if ($id % 8 === 0) {
				$learner = 'learner-a';
			}

			$insert->execute([$id, sprintf('obj-%03d', $id), 'teacher', null, 'published', $learner]);
		}

		return $pdo;
	}//end seed()

	/**
	 * The caller's read predicate, as the handler compiles it into the query.
	 *
	 * @return string
	 */
	private function predicate(): string {
		$schema = new Schema();
		$schema->setId(2202);
		$schema->setProperties(['learnerId' => ['type' => 'string']]);
		$schema->setAuthorization(
			['read' => ['instructors', ['group' => 'authenticated', 'match' => ['learnerId' => '$userId']]]]
		);

		$predicate = (new RbacRowPredicate(rbac: $this->handlerFor('learner-a', ['students'])))->forCall(call: new RbacAccessCall(schema: $schema));
		$this->assertNotNull($predicate, 'a caller narrowed by a rule gets a predicate');

		return (string) $predicate;
	}//end predicate()

	/**
	 * GIVEN 100 objects of which the caller may read 12, WHEN listed with a page
	 * size of 10, THEN the total is 12, the first page holds 10 and the second 2.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#scenario-the-total-counts-only-what-the-caller-may-see
	 */
	public function testTheTotalAndThePagesCountOnlyWhatTheCallerMaySee(): void {
		$pdo       = $this->seed();
		$predicate = $this->predicate();

		$this->assertSame(100, (int) $pdo->query('SELECT COUNT(*) FROM objects')->fetchColumn());
		$total = (int) $pdo->query("SELECT COUNT(*) FROM objects WHERE {$predicate}")->fetchColumn();
		$this->assertSame(12, $total);

		$page = static fn (int $offset): array => $pdo->query(
			"SELECT learner_id FROM objects WHERE {$predicate} ORDER BY id LIMIT " . self::PAGE_SIZE . " OFFSET {$offset}"
		)->fetchAll(PDO::FETCH_COLUMN);

		$first  = $page(0);
		$second = $page(self::PAGE_SIZE);
		$this->assertCount(10, $first);
		$this->assertCount(2, $second);
		$this->assertSame([], $page(2 * self::PAGE_SIZE));
		// Every row on every page is one the caller may read.
		$this->assertSame(['learner-a'], array_values(array_unique(array_merge($first, $second))));
	}//end testTheTotalAndThePagesCountOnlyWhatTheCallerMaySee()
}//end class
