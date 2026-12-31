<?php

/**
 * Golden test for PropertyRbacHandler's object-level filters.
 *
 * Pins, for every user, what filterReadableProperties, stripWriteOnlyProperties,
 * getUnauthorizedProperties, collectOmittedWriteOnlyPaths,
 * collectOmittedProtectedProperties and restoreWriteOnlyValues return over a fixed
 * schema and object, together with the reveals recorded and the warnings logged.
 * Both what is let through and what is refused are pinned. The expected outcomes
 * live in fixtures/property-rbac-filter-golden.json; set UPDATE_GOLDEN=1 to rewrite it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCA\OpenRegister\Service\ProtectedCarryForward;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyWriteCheck;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCA\OpenRegister\Service\Lifecycle\StateFieldLists;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Rbac\PropertyReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\PropertyWriteRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedCarryForward::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedPropertyRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OmittedWriteOnly::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PropertyReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
final class PropertyRbacHandlerFilterGoldenTest extends TestCase {
	use AdminFollowsGroups;


	/**
	 * Property authorization blocks by property name.
	 *
	 * @var array<string, array>
	 */
	private const AUTH = [
		'secretNote' => ['read' => ['g1'], 'update' => ['g1']],
		'openNote' => ['read' => [['group' => 'g2', 'match' => ['status' => 'open']]], 'update' => ['g2']],
		'audited' => ['read' => ['authenticated'], 'audit' => true],
		'publicOnly' => ['read' => ['public']],
		'missing' => ['read' => ['g1'], 'update' => ['g1']],
	];

	/**
	 * Users: null for none, else [uid, groups].
	 *
	 * @var array<string, array|null>
	 */
	private const USERS = [
		'anonymous' => null,
		'admin' => ['root', ['admin']],
		'g1' => ['ann', ['g1']],
		'g2' => ['bob', ['g2']],
		'nobody' => ['cid', []],
	];

	/**
	 * One scenario per user, object state and whether a reveal collector is wired.
	 *
	 * @return array<string, array>
	 */
	public static function scenarios(): array {
		$out = [];
		foreach (array_keys(self::USERS) as $user) {
			foreach (['open', 'closed'] as $status) {
				$out[$user . ' ' . $status] = [$user, $status];
			}
		}

		return $out;
	}

	/**
	 * The handler's outcomes for one user and object state equal the pinned ones.
	 *
	 * @param string $userKey The user.
	 * @param string $status  The object's status.
	 *
	 * @return void
	 */
	#[DataProvider('scenarios')]
	public function testFiltersGolden(string $userKey, string $status): void {
		$log = [];
		$handler = $this->handler(userKey: $userKey, log: $log);
		$schema = $this->schema();
		$object = [
			'id' => 'obj-1',
			'status' => $status,
			'secretNote' => 's',
			'openNote' => 'o',
			'audited' => 'a',
			'publicOnly' => 'p',
			'plain' => 'x',
			'token' => 't',
			'cfg' => ['auth' => ['secret' => 'k', 'keep' => 1], 'endpoint' => 'e'],
			'cfg.auth.secret' => 'mirror',
			'cfg.auth.secret.deep' => 'mirror2',
			'hiddenByState' => 'h',
		];
		$incoming = [
			'status' => $status,
			'secretNote' => 'changed',
			'openNote' => 'o',
			'audited' => 'changed',
			'hiddenByState' => 'changed',
			'cfg' => ['endpoint' => 'new'],
		];

		$actual = [];
		$actual['filter'] = [$handler->filterReadableProperties(schema: $schema, object: $object), $log];
		$log = [];
		$actual['strip'] = [$handler->stripWriteOnlyProperties(schema: $schema, object: $object), $log];
		$log = [];
		$actual['unauthorizedUpdate'] = [$handler->getUnauthorizedProperties(
			write: new PropertyWriteCheck(schema: $schema, request: new PropertyAccessRequest(object: $object), incoming: $incoming)
		), $log];
		$log = [];
		$actual['unauthorizedCreate'] = [$handler->getUnauthorizedProperties(
			write: new PropertyWriteCheck(schema: $schema, request: new PropertyAccessRequest(object: [], isCreate: true), incoming: $incoming)
		), $log];
		$log = [];
		$omitted = $handler->collectOmittedWriteOnlyPaths(schema: $schema, incoming: $incoming);
		$actual['omittedWriteOnly'] = $omitted;
		$actual['omittedProtected'] = [$handler->collectOmittedProtectedProperties(update: new ProtectedCarryForward(schema: $schema, incoming: ['status' => $status], stored: $object)), $log];
		$log = [];
		$actual['restore'] = $handler->restoreWriteOnlyValues(prepared: $incoming, omitted: new OmittedWriteOnly(stored: $object, paths: [...$omitted, 'nowhere.at.all']));
		$actual['restoreScalar'] = $handler->restoreWriteOnlyValues(prepared: ['cfg' => 'flat'], omitted: new OmittedWriteOnly(stored: $object, paths: ['cfg.auth.secret']));
		$actual['couldRead'] = array_map(
			fn (string $p): bool => $handler->couldReadProperty(schema: $schema, property: $p),
			array_combine(array_keys(self::AUTH), array_keys(self::AUTH))
		);
		$actual['isAdmin'] = $handler->isAdmin();

		$actual = json_decode(json_encode($actual, JSON_UNESCAPED_UNICODE), true);
		$file = __DIR__ . '/fixtures/property-rbac-filter-golden.json';
		$name = $userKey . ' ' . $status;
		$all = [];
		if (is_file($file) === true) {
			$all = json_decode(file_get_contents($file), true);
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			$all[$name] = $actual;
			ksort($all);
			file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
		}

		$this->assertSame($all[$name], $actual);
	}

	/**
	 * A handler for one user that records reveals and warnings into $log.
	 *
	 * @param string $userKey The user.
	 * @param array  $log     The log, by reference.
	 *
	 * @return PropertyRbacHandler
	 */
	private function handler(string $userKey, array &$log): PropertyRbacHandler {
		$spec = self::USERS[$userKey];
		$user = null;
		if ($spec !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($spec[0]);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groups);
		$groups->method('getUserGroupIds')->willReturn($spec[1] ?? []);

		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('filterOrganisationMatchForCreate')->willReturnArgument(0);
		$matcher->method('objectMatchesConditions')->willReturnCallback(
			fn (array $object, array $match): bool => ($object['status'] ?? null) === ($match['status'] ?? null)
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function ($message) use (&$log): void {
				$log[] = ['warning', $message];
			}
		);

		$states = $this->createMock(StateFieldRuleResolver::class);
		$states->method('resolve')->willReturnCallback(
			fn (Schema $schema, array $data): StateFieldRules => new StateFieldRules(
				state: ($data['status'] ?? null),
				fields: new StateFieldLists(hidden: (($data['status'] ?? null) === 'closed') ? ['hiddenByState'] : [])
			)
		);

		$reveals = $this->createMock(RevealCollector::class);
		$reveals->method('isAudited')->willReturnCallback(fn (?array $rules): bool => ($rules['audit'] ?? false) === true);
		$reveals->method('recordReveal')->willReturnCallback(
			function (PropertyReveal $reveal) use (&$log): void {
				$log[] = ['reveal', $reveal->userId, $reveal->objectUuid, $reveal->property, $reveal->schemaId];
			}
		);

		return new PropertyRbacHandler(caller: new \OCA\OpenRegister\Service\PropertyRbacCaller($session, $groups), rules: new \OCA\OpenRegister\Service\PropertyRbacRules($matcher, $states), logger: $logger, reveals: $reveals);
	}

	/**
	 * The fixed schema: authorization blocks, one write-only property and one write-only path.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$properties = array_map(static fn (array $authorization): array => ['type' => 'string', 'authorization' => $authorization], self::AUTH);
		$properties['token'] = ['type' => 'string', 'writeOnly' => true];
		$properties['cfg'] = ['type' => 'object', 'properties' => ['auth' => ['type' => 'object', 'properties' => ['secret' => ['type' => 'string']]]]];

		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties($properties);
		$schema->setConfiguration([Schema::WRITEONLY_PATHS_ANNOTATION => ['cfg.auth.secret']]);

		return $schema;
	}
}
