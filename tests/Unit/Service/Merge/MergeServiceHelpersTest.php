<?php

/**
 * MergeService's guard helpers: reads that fail, absent configuration and best-effort audit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Service\Merge\MergeFieldDecisions;
use OCA\OpenRegister\Service\Merge\MergeGoldenRecord;
use OCA\OpenRegister\Service\Merge\MergeReadabilityGuard;
use OCA\OpenRegister\Service\Merge\MergeReferences;
use OCA\OpenRegister\Service\Merge\MergeRefusalAudit;
use OCA\OpenRegister\Service\Merge\MergeReversalWindow;
use OCA\OpenRegister\Service\Merge\MergeSchemaConfig;
use OCA\OpenRegister\Service\Merge\MergeSourceLinks;
use OCA\OpenRegister\Service\Merge\MergeTrustRows;
use OCA\OpenRegister\Service\Merge\MergeReverseFkRelinker;
use OCA\OpenRegister\Service\Merge\MergeUnreadableProperties;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeRun;
use OCA\OpenRegister\Service\Merge\MergeService;
use OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices;
use OCA\OpenRegister\Service\Merge\ReferenceRelinkPlan;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Merge\MergeService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\MergeInstruction::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\MergePair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\MergeReportingServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\MergeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\ReferenceRelinkPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\ReferenceRelinker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\SourceRecordResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\TrustTierResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Survivorship\SourceSchemaIds::class)]
final class MergeServiceHelpersTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private AuditTrailMapper&MockObject $auditTrail;

	private PropertyRbacHandler&MockObject $propertyRbac;

	private MergeService $service;

	/** @var array<int, string> */
	private array $warnings = [];

	/**
	 * Build the service without a reference relinker.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->auditTrail    = $this->createMock(AuditTrailMapper::class);
		$this->propertyRbac  = $this->createMock(PropertyRbacHandler::class);
		$schemaMapper        = $this->createMock(SchemaMapper::class);
		$logger              = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);

		$this->service = new MergeService(
			$this->objectService,
			$this->propertyRbac,
			new MergeSurvivorshipServices($schemaMapper, new SurvivorshipResolver(), new TrustTierResolver(), new SourceRecordResolver($this->objectService, $schemaMapper, $logger)),
			new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->auditTrail, $logger)
		);
	}//end setUp()

	/**
	 * Invoke a private method.
	 *
	 * @param string $method The method name
	 * @param array  $args   Named arguments
	 *
	 * @return mixed The return value.
	 */
	private function call(string $method, array $args) {
		// Methods that moved out of MergeService: [collaborator on MergeParts, its class].
		$moved = [
			'loadUnrendered' => ['unreadable', MergeUnreadableProperties::class],
			'unreadablePropertiesOf' => ['unreadable', MergeUnreadableProperties::class],
			'unreadablePropertiesOfRaw' => ['unreadable', MergeUnreadableProperties::class],
			'namedProperties' => ['unreadable', MergeUnreadableProperties::class],
			'auditAttemptedMerge' => ['audit', MergeRefusalAudit::class],
			'sourceUuidOf' => ['sourceLinks', MergeSourceLinks::class],
			'relinkSourceRecords' => ['sourceLinks', MergeSourceLinks::class],
			'snapshotSourceLinks' => ['sourceLinks', MergeSourceLinks::class],
			'sourceLinksOf' => ['sourceLinks', MergeSourceLinks::class],
			'referencePlan' => ['references', MergeReferences::class],
			'loadTrustRows' => ['trustRows', MergeTrustRows::class],
			'fieldChoices' => ['decisions', MergeFieldDecisions::class],
			'isOfferable' => ['decisions', MergeFieldDecisions::class],
			'getSurvivorshipConfig' => ['schemaConfig', MergeSchemaConfig::class],
			'getMergeConfig' => ['schemaConfig', MergeSchemaConfig::class],
			'loadSchema' => ['schemaConfig', MergeSchemaConfig::class],
			'relinkReverseFk' => ['reverseFk', MergeReverseFkRelinker::class],
			'referenceHeldBy' => ['reverseFk', MergeReverseFkRelinker::class],
			'reversalWindowDaysOf' => ['reversal', MergeReversalWindow::class],
			'withinReversalWindow' => ['reversal', MergeReversalWindow::class],
			'isReversed' => ['reversal', MergeReversalWindow::class],
		];
		if (isset($moved[$method]) === false) {
			return (new ReflectionMethod(MergeService::class, $method))->invokeArgs($this->service, $args);
		}

		[$part, $class] = $moved[$method];
		return (new ReflectionMethod($class, $method))->invokeArgs($this->part(name: $part), $args);
	}//end call()

	/**
	 * A collaborator a merge was assembled from.
	 *
	 * @param string $name The collaborator's name.
	 *
	 * @return object The collaborator.
	 */
	private function part(string $name): object {
		$read = static fn (string $class, object $on, string $prop): object => (new ReflectionProperty($class, $prop))->getValue($on);
		if ($name === 'references') {
			return $read(MergeService::class, $this->service, 'references');
		}

		$guard = $read(MergeService::class, $this->service, 'readability');
		if ($name === 'unreadable' || $name === 'audit') {
			return $read(MergeReadabilityGuard::class, $guard, $name);
		}

		$parts = $read(MergeService::class, $this->service, 'parts');
		if ($name === 'trustRows') {
			return $read(MergeGoldenRecord::class, $parts->golden, 'trustRows');
		}

		return $parts->$name;
	}//end part()

	/**
	 * An object with a uuid and payload.
	 *
	 * @param string               $uuid The uuid
	 * @param array<string, mixed> $data The payload
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return $object;
	}//end object()

	/**
	 * Without a relinker the reference plan is empty at the default cap.
	 *
	 * @return void
	 */
	public function testWithoutARelinkerTheReferencePlanIsEmpty(): void {
		$plan = $this->call('referencePlan', ['from' => 'a', 'into' => 'b']);

		$this->assertInstanceOf(ReferenceRelinkPlan::class, $plan);
		$this->assertSame([], $plan->moves);
		$this->assertSame(\OCA\OpenRegister\Service\Merge\ReferenceRelinker::DEFAULT_CAP, $plan->cap);
		$this->assertFalse($plan->exceedsCap);
	}//end testWithoutARelinkerTheReferencePlanIsEmpty()

	/**
	 * A schema without a reverse-FK survivorship block relinks nothing.
	 *
	 * @return void
	 */
	public function testWithoutAReverseFkDescriptorNothingIsRelinked(): void {
		$this->objectService->expects($this->never())->method('findAll');
		$run = new MergeRun(
			new MergeInstruction(from: 'a', into: 'b', reason: 'dup', mergedBy: 'admin'),
			new MergePair($this->object('a', []), $this->object('b', []), null, [])
		);

		$this->assertSame([], $this->call('relinkReverseFk', ['run' => $run, 'survivorshipConfig' => []]));
	}//end testWithoutAReverseFkDescriptorNothingIsRelinked()

	/**
	 * An object whose unrendered read returns nothing has no unreadable properties.
	 *
	 * @return void
	 */
	public function testAnObjectThatCannotBeReadUnrenderedHasNoUnreadableProperties(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->propertyRbac->expects($this->never())->method('canReadProperty');

		$this->assertSame([], $this->call('unreadablePropertiesOf', ['object' => $this->object('a', ['x' => 1]), 'schema' => new Schema()]));
	}//end testAnObjectThatCannotBeReadUnrenderedHasNoUnreadableProperties()

	/**
	 * A failing unrendered read is logged and treated as nothing read.
	 *
	 * @return void
	 */
	public function testAFailingUnrenderedReadIsLoggedAndReturnsNull(): void {
		$this->objectService->method('find')->willThrowException(new RuntimeException('db down'));

		$this->assertNull($this->call('loadUnrendered', ['uuid' => 'a']));
		$this->assertSame(['[MergeService] unrendered read failed: db down'], $this->warnings);
	}//end testAFailingUnrenderedReadIsLoggedAndReturnsNull()

	/**
	 * Non-string (list) keys in the payload are skipped; string keys the caller may not read are named.
	 *
	 * @return void
	 */
	public function testListKeysAreSkippedAndUnreadablePropertiesNamed(): void {
		$this->objectService->method('find')->willReturn($this->object('a', ['first', 'secret' => 's', 'open' => 'o']));
		$asked = [];
		$this->propertyRbac->method('canReadProperty')->willReturnCallback(
			static function ($property) use (&$asked): bool {
				$asked[] = $property->name;
				return $property->name !== 'secret';
			}
		);

		$this->assertSame(
			['secret'],
			$this->call('unreadablePropertiesOf', ['object' => $this->object('a', []), 'schema' => new Schema()])
		);
		$this->assertNotContains(0, $asked, 'a list key is never asked about');
		$this->assertContains('open', $asked);
	}//end testListKeysAreSkippedAndUnreadablePropertiesNamed()

	/**
	 * A failing audit write for a refused merge is logged per object and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingRefusalAuditIsLoggedNotThrown(): void {
		$this->auditTrail->expects($this->exactly(2))->method('recordObjectEvent')
			->willThrowException(new RuntimeException('audit down'));
		$pair = new MergePair($this->object('a', []), $this->object('b', []), null, []);

		$this->call('auditAttemptedMerge', ['pair' => $pair, 'properties' => ['secret']]);

		$this->assertSame(
			['[MergeService] attempted-merge audit failed: audit down', '[MergeService] attempted-merge audit failed: audit down'],
			$this->warnings
		);
	}//end testAFailingRefusalAuditIsLoggedNotThrown()

	/**
	 * A value the resolver computed is proposed over the survivor's own.
	 *
	 * @return void
	 */
	public function testTheResolversValueIsProposedOverTheSurvivors(): void {
		$pair = new MergePair($this->object('a', ['name' => 'A']), $this->object('b', ['name' => 'B']), null, []);

		$this->assertSame(
			['name' => ['from' => 'A', 'into' => 'B', 'proposed' => 'Resolved', 'proposedFrom' => 'resolver']],
			$this->call('fieldChoices', ['pair' => $pair, 'goldenRecord' => ['name' => 'Resolved']])
		);
	}//end testTheResolversValueIsProposedOverTheSurvivors()

	/**
	 * An object whose read throws is reported as not readable.
	 *
	 * @return void
	 */
	public function testAnObjectWhoseReadThrowsIsNotReadable(): void {
		$this->objectService->method('find')->willThrowException(new RuntimeException('forbidden'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Object "a" is not readable: forbidden');
		$this->call('loadReadable', ['uuid' => 'a']);
	}//end testAnObjectWhoseReadThrowsIsNotReadable()

	/**
	 * An object the read does not find is reported as not found.
	 *
	 * @return void
	 */
	public function testAnObjectTheReadDoesNotFindIsReported(): void {
		$this->objectService->method('find')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Object "a" was not found.');
		$this->call('loadReadable', ['uuid' => 'a']);
	}//end testAnObjectTheReadDoesNotFindIsReported()

	/**
	 * No schema means no survivorship configuration; no entity type means no trust rows.
	 *
	 * @return void
	 */
	public function testNoSchemaAndNoEntityTypeYieldNothing(): void {
		$this->objectService->expects($this->never())->method('findAll');

		$this->assertSame([], $this->call('getSurvivorshipConfig', ['schema' => null]));
		$this->assertSame([], $this->call('loadTrustRows', ['entityType' => '']));
	}//end testNoSchemaAndNoEntityTypeYieldNothing()

	/**
	 * A reversed row, a row without a merge time or a broken timestamp is not reversible; a fresh one is.
	 *
	 * @return void
	 */
	public function testReversibilityGuardsAndWindow(): void {
		$row = ['reversible' => true, 'mergedAt' => '2026-01-01T00:00:00+00:00', 'reversalWindowDays' => 10];

		$this->assertTrue($this->service->isReversible(operation: $row, asOf: '2026-01-11T00:00:00+00:00'));
		$this->assertFalse($this->service->isReversible(operation: $row, asOf: '2026-01-11T00:00:01+00:00'));
		$this->assertFalse($this->service->isReversible(operation: ['reversedAt' => '2026-01-02'] + $row, asOf: '2026-01-02T00:00:00+00:00'));
		$this->assertTrue($this->service->isReversible(operation: ['reversedAt' => ''] + $row, asOf: '2026-01-02T00:00:00+00:00'));
		$this->assertFalse($this->service->isReversible(operation: ['mergedAt' => ''] + $row, asOf: '2026-01-02T00:00:00+00:00'));
		$this->assertFalse($this->service->isReversible(operation: ['mergedAt' => 'not a date'] + $row, asOf: '2026-01-02T00:00:00+00:00'));
		$this->assertFalse($this->service->isReversible(operation: ['reversible' => 'yes'] + $row, asOf: '2026-01-02T00:00:00+00:00'));
	}//end testReversibilityGuardsAndWindow()

	/**
	 * The reversal window falls back to the default when the row carries no number.
	 *
	 * @return void
	 */
	public function testTheReversalWindowFallsBackToTheDefault(): void {
		$this->assertSame(7, $this->call('reversalWindowDaysOf', ['config' => ['reversalWindowDays' => '7']]));
		$this->assertSame(
			(new \ReflectionClassConstant(MergeService::class, 'DEFAULT_REVERSAL_WINDOW_DAYS'))->getValue(),
			$this->call('reversalWindowDaysOf', ['config' => ['reversalWindowDays' => 'many']])
		);
		$this->assertSame('2026-01-08', $this->service->reversalDeadline(mergedAt: '2026-01-01', config: ['reversalWindowDays' => 7]));
		$this->assertSame('', $this->service->reversalDeadline(mergedAt: 'not a date'));
	}//end testTheReversalWindowFallsBackToTheDefault()

	/**
	 * Only non-empty string keys the merge does not own are offered or inspected.
	 *
	 * @return void
	 */
	public function testOfferableAndNamedProperties(): void {
		$this->assertTrue($this->call('isOfferable', ['property' => 'name', 'excluded' => ['status']]));
		$this->assertFalse($this->call('isOfferable', ['property' => 'status', 'excluded' => ['status']]));
		$this->assertFalse($this->call('isOfferable', ['property' => '', 'excluded' => []]));
		$this->assertFalse($this->call('isOfferable', ['property' => 3, 'excluded' => []]));
		$this->assertSame(['a', 'b'], $this->call('namedProperties', ['data' => ['a' => 1, 0 => 2, '' => 3, 'b' => 4]]));
	}//end testOfferableAndNamedProperties()

	/**
	 * A candidate's back-reference value; no object holds none.
	 *
	 * @return void
	 */
	public function testTheReferenceHeldByACandidate(): void {
		$this->assertSame('m1', $this->call('referenceHeldBy', ['object' => $this->object('s', ['master' => 'm1']), 'field' => 'master']));
		$this->assertSame('', $this->call('referenceHeldBy', ['object' => $this->object('s', []), 'field' => 'master']));
		$this->assertNull($this->call('referenceHeldBy', ['object' => ['master' => 'm1'], 'field' => 'master']));
	}//end testTheReferenceHeldByACandidate()

	/**
	 * The losing object's linked source records map to its uuid; a non-list field maps nothing.
	 *
	 * @return void
	 */
	public function testSourceLinksOfMapsEachLinkedRecord(): void {
		$from = $this->object('from', ['sources' => ['s1', '', 's2'], 'flat' => 'x']);

		$links = $this->call('sourceLinksOf', ['from' => $from, 'sourceLinkField' => 'sources']);
		$this->assertSame('from', $links['s1'] ?? null);
		$this->assertSame('from', $links['s2'] ?? null);
		$this->assertArrayNotHasKey('', $links);
		$this->assertSame([], $this->call('sourceLinksOf', ['from' => $from, 'sourceLinkField' => 'flat']));
	}//end testSourceLinksOfMapsEachLinkedRecord()
}//end class
