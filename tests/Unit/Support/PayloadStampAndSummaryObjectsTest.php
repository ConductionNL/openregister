<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: CalculationPayload::withSelf,
 * LifecycleDeclaration (field, transitions, hasTransitions),
 * HybridSearchRequest::withFilters (a copy, the original untouched),
 * NewRowStamps (blank uuid filled, created kept, updated always moved) and
 * AuditRowAttribution (request context lookup, summary merge).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\NewRowStamps;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ProcessingPurpose;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\LifecycleDeclaration;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use OCA\OpenRegister\Service\Audit\AuditRowAttribution;
use OCA\OpenRegister\Service\Calculation\CalculationPayload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationPayload::class)]
#[CoversClass(\OCA\OpenRegister\Listener\LifecycleDeclaration::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest::class)]
#[CoversClass(\OCA\OpenRegister\Db\NewRowStamps::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingPurpose::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class PayloadStampAndSummaryObjectsTest extends TestCase {

	public function testWithSelfAddsIdentityAndAtomDates(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setRegister('5');
		$entity->setSchema('9');
		$entity->setOwner('anna');
		$entity->setCreated(new DateTime('2026-01-02T03:04:05+00:00'));

		$data = (new CalculationPayload())->withSelf(['total' => 3, '@self' => ['stale' => true]], $entity);

		$this->assertSame(3, $data['total']);
		$this->assertSame(
			[
				'id' => 'u-1',
				'uuid' => 'u-1',
				'register' => '5',
				'schema' => '9',
				'owner' => 'anna',
				'created' => '2026-01-02T03:04:05+00:00',
				'updated' => null,
			],
			$data['@self']
		);
	}//end testWithSelfAddsIdentityAndAtomDates()

	public function testLifecycleDeclarationField(): void {
		$schema = new Schema();

		$this->assertSame('status', (new LifecycleDeclaration($schema, ['field' => 'status', 'property' => 'x']))->field());
		$this->assertSame('state', (new LifecycleDeclaration($schema, ['property' => 'state']))->field());
		$this->assertSame('', (new LifecycleDeclaration($schema, []))->field());
	}//end testLifecycleDeclarationField()

	public function testLifecycleDeclarationTransitions(): void {
		$schema = new Schema();
		$with   = new LifecycleDeclaration($schema, ['transitions' => [['from' => 'a', 'to' => 'b']]]);

		$this->assertTrue($with->hasTransitions());
		$this->assertSame([['from' => 'a', 'to' => 'b']], $with->transitions());
		$this->assertFalse((new LifecycleDeclaration($schema, []))->hasTransitions());
		$this->assertSame([], (new LifecycleDeclaration($schema, []))->transitions());
		$this->assertFalse((new LifecycleDeclaration($schema, ['transitions' => []]))->hasTransitions());
		$this->assertFalse((new LifecycleDeclaration($schema, ['transitions' => 'a->b']))->hasTransitions());
	}//end testLifecycleDeclarationTransitions()

	public function testWithFiltersReturnsACopy(): void {
		$request  = new HybridSearchRequest(query: 'fiets');
		$filtered = $request->withFilters(['schema' => 3]);

		$this->assertNotSame($request, $filtered);
		$this->assertSame([], $request->filters());
		$this->assertSame(['schema' => 3], $filtered->filters());
		$this->assertSame('fiets', $filtered->query);
		$this->assertSame(20, $filtered->limit);
	}//end testWithFiltersReturnsACopy()

	public function testOnInsertFillsUuidAndBothStamps(): void {
		$entity = new ProcessingPurpose();

		(new NewRowStamps())->onInsert($entity);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $entity->getUuid());
		$this->assertInstanceOf(DateTime::class, $entity->getCreated());
		$this->assertInstanceOf(DateTime::class, $entity->getUpdated());
	}//end testOnInsertFillsUuidAndBothStamps()

	public function testFillBlankUuidReplacesEmptyAndKeepsGiven(): void {
		$stamps = new NewRowStamps();

		$empty = new ProcessingPurpose();
		$empty->setUuid('');
		$stamps->fillBlankUuid($empty);
		$this->assertNotSame('', $empty->getUuid());

		$given = new ProcessingPurpose();
		$given->setUuid('keep-me');
		$stamps->fillBlankUuid($given);
		$this->assertSame('keep-me', $given->getUuid());
	}//end testFillBlankUuidReplacesEmptyAndKeepsGiven()

	public function testStampKeepsCreatedAndMovesUpdated(): void {
		$created = new DateTime('2020-01-01T00:00:00+00:00');
		$updated = new DateTime('2020-01-02T00:00:00+00:00');
		$entity  = new ProcessingPurpose();
		$entity->setCreated($created);
		$entity->setUpdated($updated);

		(new NewRowStamps())->stampCreatedAndUpdated($entity);

		$this->assertSame($created, $entity->getCreated());
		$this->assertGreaterThan($updated, $entity->getUpdated());
	}//end testStampKeepsCreatedAndMovesUpdated()

	public function testRequestContextReturnsOnlyAnInstanceOfTheClass(): void {
		$attribution = new AuditRowAttribution();
		$context     = new stdClass();

		$found = $this->createStub(ContainerInterface::class);
		$found->method('get')->willReturn($context);
		$this->assertSame($context, $attribution->requestContext($found, stdClass::class));

		$other = $this->createStub(ContainerInterface::class);
		$other->method('get')->willReturn(new \ArrayObject());
		$this->assertNull($attribution->requestContext($other, stdClass::class));

		$failing = $this->createStub(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('no request'));
		$this->assertNull($attribution->requestContext($failing, stdClass::class));
	}//end testRequestContextReturnsOnlyAnInstanceOfTheClass()

	public function testMergeIntoSummaryOverwritesAndKeeps(): void {
		$attribution = new AuditRowAttribution();

		$trail = new AuditTrail();
		$trail->setResultSummary(['a' => 1, 'b' => 2]);
		$attribution->mergeIntoSummary($trail, ['b' => 3, 'c' => 4]);
		$this->assertSame(['a' => 1, 'b' => 3, 'c' => 4], $trail->getResultSummary());

		$empty = new AuditTrail();
		$attribution->mergeIntoSummary($empty, ['actor' => 'anna']);
		$this->assertSame(['actor' => 'anna'], $empty->getResultSummary());
	}//end testMergeIntoSummaryOverwritesAndKeeps()
}//end class
