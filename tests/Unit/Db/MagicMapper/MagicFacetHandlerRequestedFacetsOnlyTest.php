<?php

/**
 * A `_facets` list computes only the facets it names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md#scenario-facets-array-requests-specific-facets-only
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetLazyParts;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Five facetable properties, a request for two of them.
 */
class MagicFacetHandlerRequestedFacetsOnlyTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * The facetable properties of the meldingen schema.
	 *
	 * @var string[]
	 */
	private const FACETABLE = ['status', 'wijk', 'categorie', 'prioriteit', 'behandelaar'];

	/**
	 * The handler; its column probe reports no columns, so a facet is answered empty without a query.
	 *
	 * @return MagicFacetHandler The handler.
	 */
	private function handler(): MagicFacetHandler {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);
		$groupManager = $this->createMock(IGroupManager::class);
		$rbac         = new PropertyRbacHandler(
			caller: new PropertyRbacCaller($userSession, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($userSession, $groupManager)),
			logger: new NullLogger()
		);
		$container    = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($rbac);

		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->willReturnCallback(
			function (string $sql): IPreparedStatement {
				$rows      = [];
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturn($this->createMock(IResult::class));
				$statement->method('fetch')->willReturnCallback(
					static function () use (&$rows) {
						return array_shift($rows) ?? false;
					}
				);
				return $statement;
			}
		);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('no query builder in this test'));

		return new MagicFacetHandler($db, new NullLogger(), null, new MagicFacetLazyParts(container: $container));
	}//end handler()

	public function testFacetsArrayRequestsSpecificFacetsOnly(): void {
		$schema     = new Schema();
		$properties = [];
		foreach (self::FACETABLE as $name) {
			$properties[$name] = ['type' => 'string', 'facetable' => true];
		}

		$schema->setProperties($properties);
		$target            = new MagicTableTarget(register: new Register(), schema: $schema);
		$target->tableName = 'openregister_table_3_7';

		$facets = $this->handler()->getSimpleFacets(target: $target, query: ['_facets' => ['status', 'wijk']]);

		$computed = array_values(array_diff(array_keys($facets), ['@self', '_metrics']));
		$this->assertSame(['status', 'wijk'], $computed, 'only the requested facets are in the answer');
		$this->assertSame(['status', 'wijk'], array_keys($facets['_metrics']['per_facet_ms']), 'only they were computed');
	}
}//end class
