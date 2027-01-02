<?php

/**
 * Golden test for the agent and conversation listing reads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\Value\AgentAudience;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\AgentMapperPlatform;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Pins the SQL and the results of the agent organisation listing.
 *
 * The agent listing is an access path: a private agent is returned only to
 * its owner or an invited user, and every agent in the page is returned when
 * no user is given. Both outcomes are pinned.
 */
class McpMapperListingGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/mcp-mapper-listing-golden.json';

	private static function agentRows(): array {
		return [
			['id' => 1, 'uuid' => 'a-public', 'is_private' => 0, 'owner' => 'owner'],
			['id' => 2, 'uuid' => 'a-private', 'is_private' => 1, 'owner' => 'owner', 'invited_users' => '["guest"]'],
		];
	}//end agentRows()

	public function testListingsMatchGolden(): void {
		$actual = [];
		$actual['agent findByOrganisation, no user'] = $this->agent(args: ['organisationUuid' => 'org-1']);
		$actual['agent findByOrganisation, stranger'] = $this->agent(args: ['organisationUuid' => 'org-1', 'userId' => 'stranger', 'limit' => 5, 'offset' => 10]);
		$actual['agent findByOrganisation, invited'] = $this->agent(args: ['organisationUuid' => 'org-1', 'userId' => 'guest']);

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		$this->assertSame(array_keys($expected), array_keys($actual));
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name], $name);
		}
	}//end testListingsMatchGolden()

	public function testAPrivateAgentIsRefusedToAStrangerAndAllowedToTheInvited(): void {
		$this->assertSame(['a-public'], $this->agent(args: ['organisationUuid' => 'org-1', 'userId' => 'stranger'])['result']);
		$this->assertSame(['a-public', 'a-private'], $this->agent(args: ['organisationUuid' => 'org-1', 'userId' => 'guest'])['result']);
		$this->assertSame(['a-public', 'a-private'], $this->agent(args: ['organisationUuid' => 'org-1', 'userId' => 'owner'])['result']);
	}//end testAPrivateAgentIsRefusedToAStrangerAndAllowedToTheInvited()

	private function reset(array $rows): IDBConnection {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = $rows;

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
		return $db;
	}//end reset()

	private function agent(array $args): array {
		$db = $this->reset(rows: [self::agentRows()]);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$mapper = new AgentMapper(
			new AgentMapperPlatform($db, $this->createMock(IEventDispatcher::class)),
			new MapperTenancy($db, $this->createMock(OrganisationMapper::class), $session, $groups)
		);
		$outcome = $this->call(
			mapper: $mapper,
			method: 'findByOrganisation',
			args: [
				new AgentAudience(organisationUuid: $args['organisationUuid'], userId: ($args['userId'] ?? null)),
				new ListQuery(limit: ($args['limit'] ?? 50), offset: ($args['offset'] ?? 0)),
			]
		);
		return $outcome;
	}//end agent()

	private function call(object $mapper, string $method, array $args): array {
		$outcome = [];
		try {
			$result = $mapper->$method(...$args);
			$outcome['result'] = is_array($result) === true ? array_map(fn ($r) => is_object($r) ? $r->getUuid() : $r, $result) : $result;
		} catch (\Throwable $e) {
			$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
		}

		$outcome['queries'] = $this->queryLog;
		return $outcome;
	}//end call()
}//end class
