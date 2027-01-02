<?php

/**
 * MergeService's relink edges no other test entered.
 *
 * Reverse-FK: a source query that fails relinks nothing and the merge still
 * completes; a result that is not an object is skipped; a source that cannot
 * be saved is logged and left out of the moves, so a reversal never puts back
 * a move that did not happen. Embedded: a merge annotation without a
 * source-link field relinks nothing, and a survivor whose source field is not
 * a list takes the loser's list. Trust rows are read by entity type, and a
 * failing read leaves the merge on the default tiers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-reverse-fk-source-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeService;
use OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class MergeServiceRelinkEdgesTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private SchemaMapper&MockObject $schemaMapper;

	private MergeService $service;

	/** @var array<int, string> */
	private array $warnings = [];

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->schemaMapper  = $this->createMock(SchemaMapper::class);
		$logger              = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);
		$propertyRbac = $this->createMock(PropertyRbacHandler::class);
		$propertyRbac->method('canReadProperty')->willReturn(true);

		$this->service = new MergeService(
			new \OCA\OpenRegister\Service\Merge\MergeAccess($this->objectService, $propertyRbac),
			new MergeSurvivorshipServices($this->schemaMapper, new SurvivorshipResolver(), new TrustTierResolver(), new SourceRecordResolver($this->objectService, $this->schemaMapper, $logger)),
			new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->createMock(AuditTrailMapper::class), $logger)
		);
	}//end setUp()

	/**
	 * A schema whose survivorship block selects the given source link.
	 *
	 * @param array<string, mixed> $survivorship The `x-openregister-survivorship` block.
	 *
	 * @return Schema
	 */
	private function schema(array $survivorship): Schema {
		$schema = new Schema();
		$schema->setSlug('organisation');
		$schema->setConfiguration(
			[
				'x-openregister-merge' => ['sourceLinkField' => 'sources', 'entityType' => 'organisation'],
				'x-openregister-survivorship' => $survivorship,
			]
		);

		return $schema;
	}//end schema()

	/**
	 * An active master object.
	 *
	 * @param string               $uuid Its uuid.
	 * @param array<string, mixed> $data Extra payload.
	 *
	 * @return ObjectEntity
	 */
	private function master(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('organisation');
		$object->setRegister('organisations');
		$object->setObject(array_merge(['status' => 'active'], $data));

		return $object;
	}//end master()

	/**
	 * Wire find() for the pair and record every saveObject() payload.
	 *
	 * @param ObjectEntity $from The loser.
	 * @param ObjectEntity $into The survivor.
	 * @param array<int, string> $refuses Uuids whose save throws.
	 *
	 * @return \ArrayObject<int, mixed> The recorded saved objects.
	 */
	private function wire(ObjectEntity $from, ObjectEntity $into, array $refuses = []): \ArrayObject {
		$this->objectService->method('find')->willReturnCallback(
			static fn (...$args): ?ObjectEntity => match ($args[0] ?? '') {
				'from-uuid' => $from,
				'into-uuid' => $into,
				default => null,
			}
		);

		$saved = new \ArrayObject();
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($saved, $refuses): ObjectEntity {
				if (in_array((string)$options->uuid, $refuses, true) === true) {
					throw new RuntimeException('save refused for '.$options->uuid);
				}

				$saved[] = $object;
				if ($object instanceof ObjectEntity) {
					return $object;
				}

				$operation = new ObjectEntity();
				$operation->setUuid('op-uuid');
				$operation->setObject($object);

				return $operation;
			}
		);

		return $saved;
	}//end wire()

	private function reverseFkSchema(): Schema {
		return $this->schema(['sourceLink' => ['mode' => 'reverseFk', 'sourceSchema' => '42', 'referenceField' => 'master']]);
	}//end reverseFkSchema()

	private function merge(): array {
		return $this->service->merge(instruction: new MergeInstruction(from: 'from-uuid', into: 'into-uuid', reason: 'duplicate', mergedBy: 'alice'));
	}//end merge()

	private function source(string $uuid, string $master): ObjectEntity {
		$source = new ObjectEntity();
		$source->setUuid($uuid);
		$source->setObject(['master' => $master]);

		return $source;
	}//end source()

	public function testAFailingSourceQueryRelinksNothingAndTheMergeCompletes(): void {
		$this->schemaMapper->method('find')->willReturn($this->reverseFkSchema());
		$saved = $this->wire(from: $this->master('from-uuid', []), into: $this->master('into-uuid', []));
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('source table offline'));

		$operation = $this->merge();

		$this->assertSame([], $operation['preMergeSnapshot']['reverseFkMoves']);
		$this->assertCount(3, $saved, 'loser, survivor and operation; no source');
		$this->assertContains('Reverse-FK relink could not query sources for master "from-uuid": source table offline', $this->warnings);
	}//end testAFailingSourceQueryRelinksNothingAndTheMergeCompletes()

	public function testASourceThatIsNotAnObjectOrCannotBeSavedIsLeftOutOfTheMoves(): void {
		$this->schemaMapper->method('find')->willReturn($this->reverseFkSchema());
		$saved = $this->wire(from: $this->master('from-uuid', []), into: $this->master('into-uuid', []), refuses: ['source-locked']);
		$this->objectService->method('findAll')->willReturnCallback(
			fn (array $query): array => (($query['filters']['master'] ?? '') === 'from-uuid')
				? [['master' => 'from-uuid'], $this->source('source-locked', 'from-uuid'), $this->source('source-ok', 'from-uuid')]
				: []
		);

		$operation = $this->merge();

		$this->assertSame(
			[['sourceUuid' => 'source-ok', 'referenceField' => 'master', 'prior' => 'from-uuid']],
			$operation['preMergeSnapshot']['reverseFkMoves']
		);
		$this->assertSame('source-ok', $saved[0]->getUuid());
		$this->assertContains('Reverse-FK relink could not move source "source-locked": save refused for source-locked', $this->warnings);
	}//end testASourceThatIsNotAnObjectOrCannotBeSavedIsLeftOutOfTheMoves()

	public function testAMergeAnnotationWithoutASourceLinkFieldRelinksNothing(): void {
		$schema = new Schema();
		$schema->setSlug('organisation');
		$schema->setConfiguration(['x-openregister-merge' => [], 'x-openregister-survivorship' => ['sourceLinkField' => 'sources']]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$saved = $this->wire(
			from: $this->master('from-uuid', ['sources' => [['sourceSystem' => 'crm', 'values' => []]]]),
			into: $this->master('into-uuid', ['sources' => []])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$operation = $this->merge();

		$this->assertSame([], $saved[1]->getObject()['sources'], 'the loser\'s sources stay where they were');
		$this->assertSame([], $operation['preMergeSnapshot']['sourceLinks']);
	}//end testAMergeAnnotationWithoutASourceLinkFieldRelinksNothing()

	public function testASurvivorWhoseSourceFieldIsNotAListTakesTheLosersList(): void {
		$this->schemaMapper->method('find')->willReturn($this->schema(['sourceLinkField' => 'sources']));
		$crm   = ['sourceSystem' => 'crm', 'values' => []];
		$saved = $this->wire(
			from: $this->master('from-uuid', ['sources' => [$crm]]),
			into: $this->master('into-uuid', ['sources' => 'not-a-list'])
		);
		$this->objectService->method('findAll')->willReturn([]);

		$this->merge();

		$this->assertSame([$crm], $saved[1]->getObject()['sources']);
	}//end testASurvivorWhoseSourceFieldIsNotAListTakesTheLosersList()

	public function testTrustRowsAreReadByEntityType(): void {
		$this->schemaMapper->method('find')->willReturn($this->schema(['sourceLinkField' => 'sources']));
		$this->wire(from: $this->master('from-uuid', []), into: $this->master('into-uuid', []));

		$row = new ObjectEntity();
		$row->setObject(['entityType' => 'organisation', 'sourceSystem' => 'kvk', 'tier' => 'gold']);
		$queries = [];
		$this->objectService->method('findAll')->willReturnCallback(
			static function (array $query) use (&$queries, $row): array {
				$queries[] = $query['filters'];
				return [$row, ['not' => 'an object']];
			}
		);

		$operation = $this->merge();

		$this->assertContains(['schema' => 'trustConfiguration', 'entityType' => 'organisation'], $queries);
		$this->assertSame('into-uuid', $operation['mergedIntoUuid']);
	}//end testTrustRowsAreReadByEntityType()
}//end class
