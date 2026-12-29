<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: OwnershipReassignment::handover,
 * SchemaSplitRun::oldId, MagicObjectLookup::lookingFor, RuleReplaySelection
 * (scope, forBulkJob), ObjectDeleteRequest::actingUserId,
 * RenderContext::withExtend, ReferenceMove::toSnapshot, EntityDetectionQuery
 * (wants, hasEntityFilter) and ScheduledReportRun::bytes.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\OpenRegister\Contract\ObjectDeletion;
use OCA\OpenRegister\Contract\ObjectFindTarget;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLookup;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Service\Merge\ReferenceMove;
use OCA\OpenRegister\Service\Merge\ReferencingObject;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use OCA\OpenRegister\Service\Rules\RuleReplaySelection;
use OCA\OpenRegister\Service\ScheduledReportRun;
use OCA\OpenRegister\Service\SchemaSplitRun;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\OwnershipReassignment::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaSplitRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectLookup::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rules\RuleReplaySelection::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectDeleteRequest::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[CoversClass(\OCA\OpenRegister\Service\Merge\ReferenceMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Merge\ReferencingObject::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery::class)]
#[CoversClass(\OCA\OpenRegister\Service\ScheduledReportRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\AccessFlags::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\ScheduledReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipHandover::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobSelection::class)]
final class HandoverSelectionAndRequestObjectsTest extends TestCase {

	public function testOwnershipReassignmentHandover(): void {
		$handover = (new OwnershipReassignment(newOwner: 'bram', cascade: true))->handover();

		$this->assertSame('bram', $handover->newOwner);
		$this->assertTrue($handover->cascade);
		$this->assertFalse((new OwnershipReassignment(newOwner: 'bram', cascade: false))->handover()->cascade);
	}//end testOwnershipReassignmentHandover()

	public function testSchemaSplitRunOldId(): void {
		$this->assertSame(12, (new SchemaSplitRun(entry: ['schemaId' => '12'], target: 3))->oldId());
		$this->assertSame(4, (new SchemaSplitRun(entry: ['schemaId' => 4], target: 3))->oldId());
	}//end testSchemaSplitRunOldId()

	public function testMagicObjectLookupLookingForReturnsItself(): void {
		$lookup = new MagicObjectLookup(register: new Register(), schema: new Schema());

		$this->assertSame($lookup, $lookup->lookingFor('u-1', 'oc_or_1_2'));
		$this->assertSame('u-1', $lookup->identifier);
		$this->assertSame('oc_or_1_2', $lookup->tableName);
		$lookup->lookingFor(42, 'oc_or_3_4');
		$this->assertSame(42, $lookup->identifier);
		$this->assertSame('oc_or_3_4', $lookup->tableName);
	}//end testMagicObjectLookupLookingForReturnsItself()

	public function testRuleReplaySelectionScopeAndBulkJob(): void {
		$schema = new Schema();
		$schema->setId(9);
		$selection = new RuleReplaySelection(schema: $schema, registerId: 2, criteria: ['status' => 'open']);

		$this->assertSame(['register' => 2, 'schema' => 9], $selection->scope());

		$job = $selection->forBulkJob();
		$this->assertSame(['status' => 'open'], $job->criteria);
		$this->assertSame(2, $job->registerId);
		$this->assertSame(9, $job->schemaId);
	}//end testRuleReplaySelectionScopeAndBulkJob()

	public function testObjectDeleteRequestActingUserId(): void {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('anna');

		$access = new AccessFlags(rbac: true, multitenancy: true);
		$this->assertSame('anna', (new ObjectDeleteRequest(new ObjectDeletion(uuid: 'u-1', currentUser: $user), $access, retentionSweep: false))->actingUserId());
		$this->assertNull((new ObjectDeleteRequest(new ObjectDeletion(uuid: 'u-1'), $access, retentionSweep: false))->actingUserId());
	}//end testObjectDeleteRequestActingUserId()

	public function testObjectDeleteRequestReadsTheDeletionAndTheFlags(): void {
		$user  = $this->createStub(IUser::class);
		$reach = static fn (string $uuid): bool => $uuid === 'u-1';

		$request = new ObjectDeleteRequest(
			new ObjectDeletion(uuid: 'u-1', target: new ObjectFindTarget(register: 'r', schema: 's'), currentUser: $user, reach: $reach),
			new AccessFlags(rbac: false, multitenancy: true),
			retentionSweep: true
		);

		$this->assertSame('u-1', $request->uuid);
		$this->assertFalse($request->rbac);
		$this->assertTrue($request->multitenancy);
		$this->assertTrue($request->retentionSweep);
		$this->assertSame($user, $request->currentUser);
		$this->assertTrue($request->scoped);
		$this->assertSame($reach, $request->reach);

		$unscoped = new ObjectDeleteRequest(new ObjectDeletion(uuid: 'u-2', target: new ObjectFindTarget(register: 'r')), new AccessFlags(rbac: true, multitenancy: false), retentionSweep: false);
		$this->assertFalse($unscoped->scoped);
		$this->assertFalse($unscoped->retentionSweep);
		$this->assertNull($unscoped->reach);
	}//end testObjectDeleteRequestReadsTheDeletionAndTheFlags()

	public function testRenderContextWithExtendKeepsTheRest(): void {
		$preloads = new RenderPreloads(registers: [], schemas: null, objects: null);
		$path     = new RenderPath(depth: 2, visitedIds: ['a']);
		$context  = new RenderContext(
			selection: new RenderSelection(extend: null, filter: ['f'], fields: ['name'], unset: ['secret']),
			preloads: $preloads,
			path: $path,
			rbac: false
		);

		$extended = $context->withExtend(['owner']);

		$this->assertNull($context->selection->extend);
		$this->assertSame(['owner'], $extended->selection->extend);
		$this->assertSame(['f'], $extended->selection->filter);
		$this->assertSame(['name'], $extended->selection->fields);
		$this->assertSame(['secret'], $extended->selection->unset);
		$this->assertSame($preloads, $extended->preloads);
		$this->assertSame($path, $extended->path);
		$this->assertFalse($extended->rbac);
	}//end testRenderContextWithExtendKeepsTheRest()

	public function testReferenceMoveSnapshot(): void {
		$move = new ReferenceMove(object: new ReferencingObject(uuid: 'u-1', register: '1', schema: '2', data: []), path: 'owner', before: 'old', after: 'new');

		$this->assertSame(['object' => 'u-1', 'path' => 'owner', 'before' => 'old', 'after' => 'new'], $move->toSnapshot());
	}//end testReferenceMoveSnapshot()

	public function testEntityDetectionQueryFilter(): void {
		$all   = new EntityDetectionQuery(text: 't', entityTypes: null, confidenceThreshold: 0.5);
		$none  = new EntityDetectionQuery(text: 't', entityTypes: [], confidenceThreshold: 0.5);
		$some  = new EntityDetectionQuery(text: 't', entityTypes: ['SSN'], confidenceThreshold: 0.5);

		$this->assertTrue($all->wants('EMAIL'));
		$this->assertFalse($all->hasEntityFilter());
		$this->assertFalse($none->wants('EMAIL'));
		$this->assertFalse($none->hasEntityFilter());
		$this->assertTrue($some->wants('SSN'));
		$this->assertFalse($some->wants('ssn'));
		$this->assertTrue($some->hasEntityFilter());
	}//end testEntityDetectionQueryFilter()

	public function testScheduledReportRunBytes(): void {
		$run = new ScheduledReportRun(report: new ScheduledReport(), owner: $this->createStub(IUser::class));

		$this->assertSame('', $run->bytes());
		$run->export = ['bytes' => "id,name\n1,a\n", 'rowCount' => 1];
		$this->assertSame("id,name\n1,a\n", $run->bytes());
	}//end testScheduledReportRunBytes()
}//end class
