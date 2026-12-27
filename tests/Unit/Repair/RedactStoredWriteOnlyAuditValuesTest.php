<?php

/**
 * The repair step redacts each writeOnly schema's audited objects once per declaration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Repair\RedactStoredWriteOnlyAuditValues;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Repair\RedactStoredWriteOnlyAuditValues
 * @uses \OCA\OpenRegister\Service\Audit\StoredWriteOnlyRedaction
 * @uses \OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm
 * @uses \OCA\OpenRegister\Service\PropertyRbacHandler
 * @uses \OCA\OpenRegister\Service\PropertyRbacCaller
 * @uses \OCA\OpenRegister\Service\PropertyRbacRules
 * @uses \OCA\OpenRegister\Service\PropertyRevealRecorder
 * @uses \OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker
 * @uses \OCA\OpenRegister\Search\Service\Search\PlaceholderResolver
 * @uses \OCA\OpenRegister\Service\Calculation\CalculationEvaluator
 * @uses \OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver
 * @uses \OCA\OpenRegister\Service\Rules\ConditionDialect
 * @uses \OCA\OpenRegister\Service\Rules\NamedConditionEvaluator
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class RedactStoredWriteOnlyAuditValuesTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * A writeOnly schema's audited object is redacted and the schema recorded as done.
	 *
	 * @return void
	 */
	public function testAWriteOnlySchemaIsRedactedAndRecordedAsDone(): void {
		$schema = $this->writeOnlySchema();
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('{}');
		$config->expects($this->once())->method('setValueString')->with(
			'openregister',
			RedactStoredWriteOnlyAuditValues::DONE_KEY,
			json_encode(['5' => RedactStoredWriteOnlyAuditValues::fingerprint(schema: $schema)])
		);

		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->with('u-1')->willReturn([3 => ['secret' => ['old' => 'a-secret-value', 'new' => 'b-secret-value']]]);
		$store->expects($this->once())->method('rewriteDiff')->with(3, ['secret' => ['old' => WriteOnlyChangeSets::MARKER, 'new' => WriteOnlyChangeSets::MARKER]]);
		$store->method('recordAct')->willReturnArgument(0);
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->method('verifyChain')->willReturn(['valid' => true, 'brokenAt' => null]);
		$chain->expects($this->once())->method('resealFrom')->with(3);

		$step = $this->step(schema: $schema, config: $config, store: $store, chain: $chain, db: $this->db(rows: [['object_uuid' => 'u-1', 'object_id' => '9']]));
		$step->run($this->createMock(IOutput::class));
	}//end testAWriteOnlySchemaIsRedactedAndRecordedAsDone()

	/**
	 * A schema already done for its declaration, and one without writeOnly, read nothing.
	 *
	 * @return void
	 */
	public function testDoneAndPlainSchemasReadNothing(): void {
		$schema = $this->writeOnlySchema();
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn((string)json_encode(['5' => RedactStoredWriteOnlyAuditValues::fingerprint(schema: $schema)]));
		$config->expects($this->never())->method('setValueString');
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->expects($this->never())->method('diffsOfObject');

		$plain = new Schema();
		$plain->setId(6);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([$schema, $plain]);

		$step = new RedactStoredWriteOnlyAuditValues(
			schemas: $schemas,
			db: $db,
			appConfig: $config,
			store: $store,
			chain: $this->createMock(AuditResealInterface::class),
			properties: $this->createMock(PropertyAccessInterface::class)
		);
		$step->run($this->createMock(IOutput::class));
		$this->assertSame('Redact writeOnly values stored in existing audit entries', $step->getName());
	}//end testDoneAndPlainSchemasReadNothing()

	/**
	 * The step over one schema.
	 *
	 * @param Schema                  $schema The schema.
	 * @param IAppConfig              $config The app config.
	 * @param AuditDiffStoreInterface $store  The diff store.
	 * @param AuditResealInterface    $chain  The chain.
	 * @param IDBConnection           $db     The connection.
	 *
	 * @return RedactStoredWriteOnlyAuditValues
	 */
	private function step(Schema $schema, IAppConfig $config, AuditDiffStoreInterface $store, AuditResealInterface $chain, IDBConnection $db): RedactStoredWriteOnlyAuditValues {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([$schema]);
		$userSession  = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$properties   = new PropertyRbacHandler(
			caller: new PropertyRbacCaller($userSession, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($userSession, $groupManager)),
			logger: new NullLogger()
		);

		return new RedactStoredWriteOnlyAuditValues(schemas: $schemas, db: $db, appConfig: $config, store: $store, chain: $chain, properties: $properties);
	}//end step()

	/**
	 * A connection whose one audited-objects query answers the rows.
	 *
	 * @param list<array<string, string>> $rows The rows.
	 *
	 * @return IDBConnection
	 */
	private function db(array $rows): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'selectAlias', 'from', 'where', 'andWhere', 'groupBy', 'orderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('func')->willReturn($this->createMock(IFunctionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}//end db()

	/**
	 * Schema 5, with a writeOnly `secret`.
	 *
	 * @return Schema
	 */
	private function writeOnlySchema(): Schema {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setProperties(['secret' => ['type' => 'string', 'writeOnly' => true]]);

		return $schema;
	}//end writeOnlySchema()
}//end class
