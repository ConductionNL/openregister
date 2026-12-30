<?php

/**
 * QualityStatisticsServiceTest
 *
 * Unit tests for the read-time quality statistics + lowest-quality listing
 * service. Runs the CI way (php:8.3-cli + OCP stubs, no live Nextcloud)
 * against ObjectService/SchemaMapper doubles — mirrors
 * DuplicateDetectionServiceTest's bootstrap style.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Quality
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-surface-api/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Service\Quality\QualityListingRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Quality\QualityListingWindow;
use OCA\OpenRegister\Service\Quality\QualityScopeMappers;
use OCA\OpenRegister\Service\Quality\QualityScorer;
use OCA\OpenRegister\Service\Quality\QualityStatisticsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class QualityStatisticsServiceTest extends TestCase {

	/**
	 * @var ObjectService&MockObject
	 */
	private $objectService;

	/**
	 * @var SchemaMapper&MockObject
	 */
	private $schemaMapper;

	private $registerMapper;

	private QualityStatisticsService $service;

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->service = new QualityStatisticsService(
			$this->objectService,
			new QualityScopeMappers($this->schemaMapper, $this->registerMapper),
			new QualityScorer(),
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * Stub the register-scoped resolution path the annotation lookup now takes.
	 *
	 * The annotation is no longer read via a GLOBAL SchemaMapper::find(): the
	 * register named in the route is the boundary, so the schema ref is matched
	 * only among the ids that register carries (SchemaMapper::findInIds()).
	 *
	 * @param mixed $schema The schema the scoped lookup should resolve to.
	 *
	 * @return void
	 */
	private function stubScopedSchema($schema): void {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('reg');
		$register->setSchemas([1]);

		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('findInIds')->willReturn($schema);
	}//end stubScopedSchema()

	/**
	 * Build an ObjectEntity carrying the nil placeholder uuid + payload.
	 *
	 * @param string $uuid Object uuid (placeholder-only in fixtures).
	 * @param array<string, mixed> $payload Object data.
	 *
	 * @return ObjectEntity
	 */
	private function makeObject(string $uuid, array $payload): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($payload);

		return $object;
	}//end makeObject()

	/**
	 * Stub the schema mapper to return a schema declaring the given
	 * `x-openregister-quality` config (empty by default => scorer defaults apply).
	 *
	 * @param array<string, mixed> $quality Quality annotation body.
	 *
	 * @return void
	 */
	private function stubQualityAnnotation(array $quality): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-quality' => $quality]);
		$this->stubScopedSchema($schema);
	}//end stubQualityAnnotation()

	/**
	 * The listing buckets each object with the annotation's own field and thresholds.
	 */
	public function testThresholdDrivenBucketingUsesAnnotationField(): void {
		$this->stubQualityAnnotation(
			[
				'field' => 'dqScore',
				'thresholds' => ['good' => 0.95, 'fair' => 0.7],
			]
		);
		// 0.9 would be "good" under default thresholds but is "fair" under 0.95/0.7.
		$this->objectService->method('findAll')->willReturn(
			[$this->makeObject('00000000-0000-0000-0000-000000000001', ['dqScore' => 0.9])]
		);

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$this->assertSame(1, $listing['total']);
		$this->assertSame(0.9, $listing['items'][0]['qualityScore']);
		$this->assertSame('fair', $listing['items'][0]['qualityStatus']);
	}//end testThresholdDrivenBucketingUsesAnnotationField()

	/**
	 * A schema scored without a `qualityScore` property carries the score in
	 * `@self.quality` only; the listing must read it there.
	 */
	public function testAScoreInTheEnvelopeIsListed(): void {
		$this->stubQualityAnnotation(['thresholds' => ['good' => 0.8, 'fair' => 0.5]]);
		$envelopeOnly = $this->makeObject('00000000-0000-0000-0000-000000000001', ['name' => 'Alleen naam']);
		$envelopeOnly->setQuality(['score' => 0.75, 'status' => 'fair']);
		$this->objectService->method('findAll')->willReturn([$envelopeOnly]);
		$this->objectService->method('count')->willReturn(1);

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$this->assertSame(0.75, $listing['items'][0]['qualityScore']);
		$this->assertSame('fair', $listing['items'][0]['qualityStatus']);
	}//end testAScoreInTheEnvelopeIsListed()

	public function testAnObjectWithoutAScoreIsListedWithoutOne(): void {
		$this->stubQualityAnnotation([]);
		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.9]),
				$this->makeObject('00000000-0000-0000-0000-000000000002', ['title' => 'never scored']),
			]
		);

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$byId = array_column($listing['items'], null, 'id');
		$this->assertSame(2, $listing['total']);
		$this->assertSame(0.9, $byId['00000000-0000-0000-0000-000000000001']['qualityScore']);
		$this->assertNull($byId['00000000-0000-0000-0000-000000000002']['qualityScore'], 'an unscored object has no score, not a zero');
		$this->assertNull($byId['00000000-0000-0000-0000-000000000002']['qualityStatus']);
	}//end testAnObjectWithoutAScoreIsListedWithoutOne()

	public function testObjectsThatCannotBeLoadedReadAsAnEmptyListing(): void {
		$this->stubQualityAnnotation([]);
		$this->objectService->method('findAll')->willThrowException(new \RuntimeException('table offline'));

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$this->assertSame(0, $listing['total']);
		$this->assertSame([], $listing['items']);
	}//end testObjectsThatCannotBeLoadedReadAsAnEmptyListing()

	public function testAnUnresolvableSchemaFallsBackToTheDefaultScoreField(): void {
		$this->registerMapper->method('find')->willThrowException(new \RuntimeException('register gone'));
		$this->objectService->method('findAll')->willReturn(
			[$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.7, 'score' => 0.1])]
		);

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$this->assertSame(0.7, $listing['items'][0]['qualityScore'], 'qualityScore is read when no annotation can be');
	}//end testAnUnresolvableSchemaFallsBackToTheDefaultScoreField()

	public function testAnEmptyFieldNameAndNonListThresholdsFallBackToTheDefaults(): void {
		$this->stubQualityAnnotation(['field' => '', 'thresholds' => 'high']);
		$this->objectService->method('findAll')->willReturn(
			[$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.95])]
		);

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$this->assertSame(0.95, $listing['items'][0]['qualityScore']);
		$this->assertSame('good', $listing['items'][0]['qualityStatus'], 'the scorer\'s own thresholds bucket it');
	}//end testAnEmptyFieldNameAndNonListThresholdsFallBackToTheDefaults()

	public function testAnAnnotationThatIsNoObjectIsIgnored(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-quality' => 'yes']);
		$this->stubScopedSchema($schema);
		$this->objectService->method('findAll')->willReturn(
			[$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.4])]
		);

		$listing = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$this->assertSame(0.4, $listing['items'][0]['qualityScore']);
		$this->assertSame('poor', $listing['items'][0]['qualityStatus']);
	}//end testAnAnnotationThatIsNoObjectIsIgnored()

	/**
	 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-worst-objects-first
	 */
	public function testLowestQualityOrdersAscendingByScore(): void {
		$this->stubQualityAnnotation([]);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.9]),
				$this->makeObject('00000000-0000-0000-0000-000000000002', ['qualityScore' => 0.2]),
				$this->makeObject('00000000-0000-0000-0000-000000000003', ['qualityScore' => 0.5]),
			]
		);

		$result = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow()));

		$scores = array_column($result['items'], 'qualityScore');
		$this->assertSame([0.2, 0.5, 0.9], $scores);
		$this->assertSame(3, $result['total']);
	}//end testLowestQualityOrdersAscendingByScore()

	public function testLowestQualityFiltersByStatus(): void {
		$this->stubQualityAnnotation(['thresholds' => ['good' => 0.8, 'fair' => 0.5]]);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.9]),
				$this->makeObject('00000000-0000-0000-0000-000000000002', ['qualityScore' => 0.2]),
				$this->makeObject('00000000-0000-0000-0000-000000000003', ['qualityScore' => 0.55]),
			]
		);

		$result = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', 'poor', new QualityListingWindow()));

		$this->assertCount(1, $result['items']);
		$this->assertSame('poor', $result['items'][0]['qualityStatus']);
		$this->assertSame(0.2, $result['items'][0]['qualityScore']);
	}//end testLowestQualityFiltersByStatus()

	/**
	 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-pagination
	 */
	public function testLowestQualityPaginates(): void {
		$this->stubQualityAnnotation([]);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeObject('00000000-0000-0000-0000-000000000001', ['qualityScore' => 0.1]),
				$this->makeObject('00000000-0000-0000-0000-000000000002', ['qualityScore' => 0.2]),
				$this->makeObject('00000000-0000-0000-0000-000000000003', ['qualityScore' => 0.3]),
			]
		);

		$page1 = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow(limit: 2, offset: 0)));
		$page2 = $this->service->lowestQuality(new QualityListingRequest('reg', 'sch', null, new QualityListingWindow(limit: 2, offset: 2)));

		$this->assertCount(2, $page1['items']);
		$this->assertCount(1, $page2['items']);
		$this->assertSame(3, $page1['total']);
		$this->assertSame(3, $page2['total']);
		$this->assertSame([0.1, 0.2], array_column($page1['items'], 'qualityScore'));
		$this->assertSame([0.3], array_column($page2['items'], 'qualityScore'), 'the second page holds the rest');
	}//end testLowestQualityPaginates()
}//end class
