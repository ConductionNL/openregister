<?php

/**
 * Protected fields and provenance through the real MappingService.
 *
 * The payload a harvest writes, and the mappedData the conflict queue shows,
 * are the source's mapping run by the real Twig-backed MappingService, with
 * the protected fields removed and the provenance set after mapping, so a
 * mapping cannot write a protected field or override the provenance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Sync\HarvestPipelineService;
use OCA\OpenRegister\Service\Sync\HarvestSourceRules;
use OCA\OpenRegister\Service\Sync\SourceMapping;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestPipelineService::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestImportServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflictResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping\MappingSlug::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingKeyRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingTwigSandbox::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingExtension::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingRuntimeLoader::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingTwigInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterMappingFunctionsEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SourceMapping::class)]
class HarvestProtectedFieldsMappingTest extends TestCase {

	private HarvestPipelineService $pipeline;

	protected function setUp(): void {
		$cache = $this->createMock(ICacheFactory::class);
		$cache->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$mappings = $this->createMock(MappingMapperInterface::class);

		$this->pipeline = new HarvestPipelineService(
			syncRecordMapper: $this->createMock(SyncRecordMapperInterface::class),
			importServices: new HarvestImportServices(
				mappingMapper: $mappings,
				mappingService: new MappingService($mappings, $cache, $this->createMock(LoggerInterface::class)),
				objectService: $this->createMock(ObjectOperationsInterface::class),
				conflictResolver: new SyncConflictResolver(new DecisionTableEvaluator())
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	private function mapping(): Mapping {
		$mapping = new Mapping();
		$mapping->setMapping([
			'title' => '{{ name }}',
			'status' => '{{ state }}',
			'publicationDate' => '{{ issued }}',
			'dct:source' => 'spoofed-by-the-mapping',
		]);
		$mapping->setUnset([]);
		$mapping->setCast([]);
		$mapping->setPassThrough(false);
		return $mapping;
	}

	/**
	 * A harvested record holding a raw item under an external id.
	 *
	 * @param array<string, mixed> $raw        The raw item.
	 * @param string               $externalId The item's external id.
	 *
	 * @return SyncRecord
	 */
	private function record(array $raw, string $externalId): SyncRecord {
		$record = new SyncRecord();
		$record->setRawData($raw);
		$record->setExternalId($externalId);
		return $record;
	}

	private function source(): Source {
		$source = new Source();
		$source->setUuid('src-uuid');
		$source->setProtectedFields(['status', 'publicationDate']);
		$source->setProvenance(['externalIdProperty' => 'dct:source', 'sourceProperty' => 'prov:wasDerivedFrom']);
		return $source;
	}

	public function testTheMappedPayloadHasNoProtectedFieldAndTheSourcesProvenance(): void {
		$payload = $this->pipeline->writablePayload(
			new SourceMapping($this->source(), $this->mapping()),
			$this->record(['name' => 'Dataset A', 'state' => 'published', 'issued' => '2026-01-01'], 'ds-1')
		);

		$this->assertSame('Dataset A', $payload['title']);
		$this->assertArrayNotHasKey('status', $payload);
		$this->assertArrayNotHasKey('publicationDate', $payload);
		$this->assertSame('ds-1', $payload['dct:source']);
		$this->assertSame('src-uuid', $payload['prov:wasDerivedFrom']);
	}

	public function testWithoutProtectedFieldsTheMappingIsWrittenAsMapped(): void {
		$source = new Source();
		$source->setUuid('src-uuid');

		$payload = $this->pipeline->writablePayload(
			new SourceMapping($source, $this->mapping()),
			$this->record(['name' => 'B', 'state' => 'draft', 'issued' => 'x'], 'ds-2')
		);

		$this->assertSame('draft', $payload['status']);
		$this->assertSame('spoofed-by-the-mapping', $payload['dct:source']);
	}

	/**
	 * protectedFieldsOf keeps the non-empty string field names in order and drops everything else; a source
	 * without protected fields has none.
	 *
	 * @return void
	 */
	public function testProtectedFieldsOfKeepsNonEmptyNames(): void {
		$source = new Source();
		$this->assertSame([], HarvestSourceRules::protectedFieldsOf(source: $source));

		$source->setProtectedFields(['status', '', 7, null, ['x'], 'publicationDate']);
		$this->assertSame(['status', 'publicationDate'], HarvestSourceRules::protectedFieldsOf(source: $source));
	}//end testProtectedFieldsOfKeepsNonEmptyNames()
}
