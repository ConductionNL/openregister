<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\InverseBatch;
use OCA\OpenRegister\Service\Object\InverseObjectHooks;
use OCA\OpenRegister\Service\Object\InverseRelationCache;
use OCA\OpenRegister\Service\Object\InverseRelationPreload;
use OCA\OpenRegister\Service\Object\InverseRenderSupport;
use OCA\OpenRegister\Service\Object\InverseSchemaLookups;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * InverseRelationPreload::queryReferencingObjects, which no test called by name: one batch
 * query over the target schema, the first inversedBy field as the main one and the rest as extras.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class InverseRelationPreloadQueryDirectTest extends TestCase {

	private MagicMapperInterface&MockObject $mapper;

	private InverseRelationPreload $preload;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(MagicMapperInterface::class);
		$this->preload = new InverseRelationPreload(new InverseRenderSupport(
			$this->mapper,
			new NullLogger(),
			new InverseSchemaLookups(static fn () => null, static fn (string $ref): string => ''),
			new InverseObjectHooks(
				$this->createMock(InverseRelationCache::class),
				static fn () => null,
				static fn () => null,
				static fn (array $objects): array => $objects
			)
		));
	}//end setUp()

	private function batch(array $fields): InverseBatch {
		$batch = new InverseBatch();
		$batch->propName = 'notes';
		$batch->entityUuids = ['c-1', 'c-2'];
		$batch->registerId = 3;
		$batch->targetSchemaId = '12';
		$batch->inversedByFields = $fields;
		return $batch;
	}//end batch()

	public function testTheFirstFieldLeadsAndTheRestAreExtras(): void {
		$found = [new ObjectEntity()];
		$this->mapper->expects($this->once())->method('findByRelationBatchIn')
			->with(new RegisterSchemaRef(register: 3, schema: 12), new RelationBatchLookup(uuids: ['c-1', 'c-2'], fieldName: 'case', additionalFieldNames: ['dossier', 'zaak']))
			->willReturn($found);

		$this->assertSame($found, $this->preload->queryReferencingObjects($this->batch(['case', 'dossier', 'zaak'])));
	}//end testTheFirstFieldLeadsAndTheRestAreExtras()

	public function testASingleFieldHasNoExtras(): void {
		$this->mapper->expects($this->once())->method('findByRelationBatchIn')
			->with(new RegisterSchemaRef(register: 3, schema: 12), new RelationBatchLookup(uuids: ['c-1', 'c-2'], fieldName: 'case'))
			->willReturn([]);

		$this->assertSame([], $this->preload->queryReferencingObjects($this->batch(['case'])));
	}//end testASingleFieldHasNoExtras()
}//end class
