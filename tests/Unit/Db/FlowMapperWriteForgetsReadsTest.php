<?php

/**
 * FlowMapper forgets the shared lookup answers on every write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowReadCache;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An update or a delete of a flow makes the next lookup read again, so trigger matching sees it at once.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowReadCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowMapperWriteForgetsReadsTest extends TestCase {

	/**
	 * The connection over the migrated flows table.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $db;

	/**
	 * The shared lookup answers.
	 *
	 * @var FlowReadCache
	 */
	private FlowReadCache $reads;

	/**
	 * How often the lookup really read.
	 *
	 * @var int
	 */
	private int $readsDone = 0;

	protected function setUp(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_flows']);
		$this->db = $database->idbConnection();
		$factory  = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn(new ArrayCacheDouble());
		$this->reads = new FlowReadCache($factory);
	}//end setUp()

	/**
	 * Ask the shared lookup once, counting a real read.
	 *
	 * @return void
	 */
	private function lookup(): void {
		$this->reads->remember('triggers', function (): array {
			$this->readsDone++;
			return ['read' => $this->readsDone];
		});
	}//end lookup()

	/**
	 * Store a flow through a mapper over the shared lookup.
	 *
	 * @param FlowMapper $mapper The mapper.
	 *
	 * @return Flow The stored flow.
	 */
	private function stored(FlowMapper $mapper): Flow {
		$flow = new Flow();
		$flow->setUuid('8f6c1a52-0d3e-4b8e-9a51-2f1d7c0e4b11');
		$flow->setName('Intake');

		return $mapper->insert($flow);
	}//end stored()

	/**
	 * An update forgets the kept answer.
	 *
	 * @return void
	 */
	public function testAnUpdateMakesTheNextLookupReadAgain(): void {
		$mapper = new FlowMapper(db: $this->db, reads: $this->reads);
		$flow   = $this->stored(mapper: $mapper);
		$this->lookup();
		$this->lookup();
		$this->assertSame(1, $this->readsDone);

		$flow->setName('Intake v2');
		$updated = $mapper->update($flow);

		$this->assertSame('Intake v2', $updated->getName());
		$this->lookup();
		$this->assertSame(2, $this->readsDone);
	}//end testAnUpdateMakesTheNextLookupReadAgain()

	/**
	 * A delete forgets the kept answer.
	 *
	 * @return void
	 */
	public function testADeleteMakesTheNextLookupReadAgain(): void {
		$mapper = new FlowMapper(db: $this->db, reads: $this->reads);
		$flow   = $this->stored(mapper: $mapper);
		$this->lookup();
		$this->assertSame(1, $this->readsDone);

		$mapper->delete($flow);

		$this->lookup();
		$this->assertSame(2, $this->readsDone);
		$count = $this->db->getQueryBuilder()->select('id')->from('openregister_flows')->executeQuery()->fetchAll();
		$this->assertSame([], $count);
	}//end testADeleteMakesTheNextLookupReadAgain()
}//end class
