<?php

/**
 * MergeSurvivorRecompute resolves the survivor over both objects' sources and the trust tiers.
 *
 * The request carries the source records of the survivor and the loser (in
 * that order), the survivorship annotation, and the trust rows configured for
 * the entity type the merge annotation names; execution adds the reviewer's
 * overrides. Only object rows count as trust rows, and a failing trust query
 * leaves none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeRun;
use OCA\OpenRegister\Service\Merge\MergeSurvivorRecompute;
use OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Survivorship\GoldenRecordRequest;
use OCA\OpenRegister\Service\Survivorship\MasterRecord;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MergeSurvivorRecomputeTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private ?GoldenRecordRequest $request = null;

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
	}//end setUp()

	private function object(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('crm');
		$entity->setObject($data);

		return $entity;
	}//end object()

	private function recompute(): MergeSurvivorRecompute {
		$resolver = $this->createMock(SurvivorshipResolver::class);
		$resolver->method('resolve')->willReturnCallback(
			function (GoldenRecordRequest $request): array {
				$this->request = $request;
				return ['goldenRecord' => ['name' => 'Resolved'], 'attributeProvenance' => []];
			}
		);
		$sources = $this->createMock(SourceRecordResolver::class);
		$sources->method('resolveSources')->willReturnCallback(
			static fn (MasterRecord $master): array => [['source' => $master->uuid]]
		);

		return new MergeSurvivorRecompute(
			$this->objectService,
			new MergeSurvivorshipServices($this->createMock(SchemaMapper::class), $resolver, new TrustTierResolver(), $sources)
		);
	}//end recompute()

	private function pair(): MergePair {
		return new MergePair(
			$this->object('from-uuid', ['name' => 'A']),
			$this->object('into-uuid', ['name' => 'B']),
			null,
			['entityType' => 'organisation']
		);
	}//end pair()

	public function testTheRequestCarriesBothSourcesTheAnnotationAndTheTrustRows(): void {
		$this->objectService->expects($this->once())->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->assertSame(['schema' => 'trustConfiguration', 'entityType' => 'organisation'], $config['filters']);

				return [$this->object('t1', ['tier' => 'gold']), ['not' => 'an object']];
			}
		);

		$result = $this->recompute()->recomputeSurvivor($this->pair(), ['tierOrder' => ['gold']]);

		$this->assertSame(['name' => 'Resolved'], $result['goldenRecord']);
		$this->assertSame([['source' => 'into-uuid'], ['source' => 'from-uuid']], $this->request->sourceRecords);
		$this->assertSame(['tierOrder' => ['gold']], $this->request->config);
		$this->assertSame('organisation', $this->request->trust->entityType);
		$this->assertCount(1, $this->request->trust->trustRows);
		$this->assertSame('gold', $this->request->trust->trustRows[0]['tier']);
		$this->assertNull($this->request->overrides);
	}//end testTheRequestCarriesBothSourcesTheAnnotationAndTheTrustRows()

	public function testExecutionAddsTheOverridesAndAFailingTrustQueryLeavesNoRows(): void {
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('index down'));
		$run            = new MergeRun(new MergeInstruction(from: 'from-uuid', into: 'into-uuid', reason: 'dup', mergedBy: 'admin'), $this->pair());
		$run->intoData  = ['name' => 'B'];
		$run->overrides = ['name' => ['value' => 'A']];

		$this->recompute()->resolveSurvivor($run, []);

		$this->assertSame(['name' => ['value' => 'A']], $this->request->overrides);
		$this->assertSame([], $this->request->trust->trustRows);
	}//end testExecutionAddsTheOverridesAndAFailingTrustQueryLeavesNoRows()
}//end class
