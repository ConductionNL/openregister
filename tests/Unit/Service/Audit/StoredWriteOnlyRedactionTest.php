<?php

/**
 * Stored audit rows lose their writeOnly values; the act is recorded and the chain re-sealed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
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

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Audit\StoredWriteOnlyRedaction;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Service\Audit\StoredWriteOnlyRedaction
 * @covers \OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm
 * @uses \OCA\OpenRegister\Db\Schema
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
final class StoredWriteOnlyRedactionTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * A row holding a writeOnly value is rewritten, the act recorded, the chain re-sealed from it.
	 *
	 * @return void
	 */
	public function testARowHoldingAWriteOnlyValueIsRewrittenAndTheChainResealed(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn(
			[
				11 => ['title' => ['old' => null, 'new' => 'A']],
				12 => ['title' => ['old' => 'A', 'new' => 'B'], 'secret' => ['old' => 'old-secret-value', 'new' => 'new-secret-value']],
			]
		);
		$store->expects($this->once())->method('rewriteDiff')->with(
			12,
			['title' => ['old' => 'A', 'new' => 'B'], 'secret' => ['old' => WriteOnlyChangeSets::MARKER, 'new' => WriteOnlyChangeSets::MARKER]]
		);
		$acts = [];
		$store->expects($this->once())->method('recordAct')->willReturnCallback(
			static function (AuditTrail $entry) use (&$acts): AuditTrail {
				$acts[] = $entry;
				return $entry;
			}
		);

		$chain = $this->createMock(AuditResealInterface::class);
		$chain->method('verifyChain')->willReturn(['valid' => true, 'brokenAt' => null]);
		$chain->expects($this->once())->method('resealFrom')->with(12);

		$ids = $this->redaction(store: $store, chain: $chain)->redactObject(schema: $this->schema(), objectUuid: 'u-1', objectId: 1);

		$this->assertSame([12], $ids);
		$this->assertSame(StoredWriteOnlyRedaction::ACTION, $acts[0]->getAction());
		$this->assertSame([12], $acts[0]->getChanged()['redactedEntries']);
		$this->assertStringNotContainsString('secret-value', (string)json_encode($acts[0]->getChanged()));
	}//end testARowHoldingAWriteOnlyValueIsRewrittenAndTheChainResealed()

	/**
	 * Rows already in the stored form are left alone: no rewrite, no act, no re-seal.
	 *
	 * @return void
	 */
	public function testRowsAlreadyRedactedAreLeftAlone(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn(
			[
				12 => [
					'title' => ['old' => 'A', 'new' => 'B'],
					'secret' => ['old' => WriteOnlyChangeSets::MARKER, 'new' => WriteOnlyChangeSets::MARKER],
					'clientSuppliedCause' => true,
				],
			]
		);
		$store->expects($this->never())->method('rewriteDiff');
		$store->expects($this->never())->method('recordAct');
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->expects($this->never())->method('resealFrom');

		$this->assertSame([], $this->redaction(store: $store, chain: $chain)->redactObject(schema: $this->schema(), objectUuid: 'u-1'));
	}//end testRowsAlreadyRedactedAreLeftAlone()

	/**
	 * A schema without writeOnly properties is not read at all.
	 *
	 * @return void
	 */
	public function testASchemaWithoutWriteOnlyIsNotRead(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->expects($this->never())->method('diffsOfObject');

		$this->assertSame([], $this->redaction(store: $store, chain: $this->createMock(AuditResealInterface::class))->redactObject(schema: new Schema(), objectUuid: 'u-1'));
	}//end testASchemaWithoutWriteOnlyIsNotRead()

	/**
	 * The redaction over the given store and chain.
	 *
	 * @param AuditDiffStoreInterface $store The diff store.
	 * @param AuditResealInterface    $chain The chain.
	 *
	 * @return StoredWriteOnlyRedaction
	 */
	private function redaction(AuditDiffStoreInterface $store, AuditResealInterface $chain): StoredWriteOnlyRedaction {
		$userSession  = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$properties   = new PropertyRbacHandler(
			caller: new PropertyRbacCaller($userSession, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($userSession, $groupManager)),
			logger: new NullLogger()
		);

		return new StoredWriteOnlyRedaction(store: $store, chain: $chain, changes: $properties);
	}//end redaction()

	/**
	 * A schema with a writeOnly `secret`.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string'], 'secret' => ['type' => 'string', 'writeOnly' => true]]);

		return $schema;
	}//end schema()
}//end class
