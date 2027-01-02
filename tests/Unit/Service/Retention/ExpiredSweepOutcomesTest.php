<?php

/**
 * Tests for ExpiredSweepOutcomes: what the expiry sweep does to one expired object, and the report it counts in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ObjectTrailRedaction;
use OCA\OpenRegister\Service\Archival\TrailRedactionRequest;
use OCA\OpenRegister\Service\Retention\ExpiredObjectStoreInterface;
use OCA\OpenRegister\Service\Retention\ExpiredObjectSweeper;
use OCA\OpenRegister\Service\Retention\ExpiredSweepOutcomes;
use OCA\OpenRegister\Service\Retention\ExpiredTableSweep;
use OCA\OpenRegister\Service\Retention\ExpiryDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiredTableSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\TrailRedactionRequest::class)]
#[CoversClass(\OCA\OpenRegister\Service\Retention\ExpiredSweepOutcomes::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ExpiredSweepOutcomesTest extends TestCase {

	/**
	 * Where the objects live.
	 *
	 * @var ExpiredObjectStoreInterface&MockObject
	 */
	private ExpiredObjectStoreInterface&MockObject $store;

	/**
	 * The audit-trail redaction.
	 *
	 * @var ObjectTrailRedaction&MockObject
	 */
	private ObjectTrailRedaction&MockObject $trail;

	/**
	 * The outcomes under test.
	 *
	 * @var ExpiredSweepOutcomes
	 */
	private ExpiredSweepOutcomes $outcomes;

	/**
	 * Build the outcomes over a mocked store and trail.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store    = $this->createMock(ExpiredObjectStoreInterface::class);
		$this->trail    = $this->createMock(ObjectTrailRedaction::class);
		$this->outcomes = new ExpiredSweepOutcomes(store: $this->store, trail: $this->trail);
	}//end setUp()

	/**
	 * A sweep of one table whose schema declares the given expiry block.
	 *
	 * @param array<string, mixed> $block The expiry block.
	 *
	 * @return ExpiredTableSweep
	 */
	private function sweep(array $block): ExpiredTableSweep {
		$schema = new Schema();
		$schema->setProperties(['name' => ['type' => 'string'], 'bsn' => ['type' => 'string'], 'fate' => ['type' => 'string']]);
		$schema->setConfiguration(['x-openregister' => ['expiry' => $block]]);
		$declaration = ExpiryDeclaration::of(schema: $schema);
		$this->assertNotNull($declaration);

		return new ExpiredTableSweep(register: new Register(), schema: $schema, declaration: $declaration);
	}//end sweep()

	/**
	 * An expired object with data and an expiry date.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return ObjectEntity
	 */
	private function expiredObject(array $data=['id' => 'o-1', 'name' => 'Jan', 'bsn' => '123']): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject($data);
		$object->setExpires(new DateTime('2026-01-31T00:00:00+00:00'));
		return $object;
	}//end expiredObject()

	/**
	 * The empty report names the table by slug, else by id, with every count at zero.
	 *
	 * @return void
	 */
	public function testTheEmptyReportNamesTheTableWithEveryCountAtZero(): void {
		$register = new Register();
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(7);

		$this->assertSame(
			['register' => 'zaken', 'schema' => '7', 'deleted' => 0, 'anonymised' => 0, 'archived' => 0, 'kept' => 0, 'held' => 0, 'failed' => 0, 'left' => 0],
			$this->outcomes->emptyReport(register: $register, schema: $schema)
		);
	}//end testTheEmptyReportNamesTheTableWithEveryCountAtZero()

	/**
	 * A delete removes the object and audits it with the expiry it had.
	 *
	 * @return void
	 */
	public function testADeleteRemovesTheObjectAndAuditsItsExpiry(): void {
		$sweep  = $this->sweep(block: ['action' => 'delete']);
		$object = $this->expiredObject();
		$this->store->expects($this->once())->method('delete')->with($sweep->register, $sweep->schema, $object)->willReturn(true);
		$this->store->expects($this->once())->method('audit')
			->with($object, ExpiredObjectSweeper::AUDIT_DELETED, ['expires' => '2026-01-31T00:00:00+00:00']);

		$this->assertSame('deleted', $this->outcomes->apply(sweep: $sweep, object: $object));
	}//end testADeleteRemovesTheObjectAndAuditsItsExpiry()

	/**
	 * A delete the store refuses is a failure, and nothing is audited.
	 *
	 * @return void
	 */
	public function testARefusedDeleteFailsWithoutAnAuditEntry(): void {
		$this->store->method('delete')->willReturn(false);
		$this->store->expects($this->never())->method('audit');

		$this->assertSame('failed', $this->outcomes->apply(sweep: $this->sweep(block: ['action' => 'delete']), object: $this->expiredObject()));
	}//end testARefusedDeleteFailsWithoutAnAuditEntry()

	/**
	 * An archive stores the object with the sweep's reason and audits it.
	 *
	 * @return void
	 */
	public function testAnArchiveStoresTheReasonAndAuditsIt(): void {
		$sweep  = $this->sweep(block: ['action' => 'archive']);
		$object = $this->expiredObject();
		$this->store->expects($this->once())->method('archive')
			->with($sweep->register, $sweep->schema, $object, ExpiredObjectSweeper::ARCHIVE_REASON);
		$this->store->expects($this->once())->method('audit')
			->with($object, ExpiredObjectSweeper::AUDIT_ARCHIVED, ['expires' => '2026-01-31T00:00:00+00:00']);

		$this->assertSame('archived', $this->outcomes->apply(sweep: $sweep, object: $object));
	}//end testAnArchiveStoresTheReasonAndAuditsIt()

	/**
	 * A keep clears the expiry through the store and audits the expiry the object had.
	 *
	 * @return void
	 */
	public function testAKeepClearsTheExpiryAndAuditsIt(): void {
		$sweep  = $this->sweep(block: ['action' => 'keep_indefinite']);
		$object = $this->expiredObject();
		$this->store->expects($this->once())->method('keep')->with($sweep->register, $sweep->schema, $object);
		$this->store->expects($this->once())->method('audit')
			->with($object, ExpiredObjectSweeper::AUDIT_KEPT, ['expires' => '2026-01-31T00:00:00+00:00']);
		$this->store->expects($this->never())->method('delete');

		$this->assertSame('kept', $this->outcomes->apply(sweep: $sweep, object: $object));
	}//end testAKeepClearsTheExpiryAndAuditsIt()

	/**
	 * An anonymisation redacts the trail first, keeping the kept properties and the id, then stores the emptied data.
	 *
	 * @return void
	 */
	public function testAnAnonymisationRedactsTheTrailThenStoresTheEmptiedData(): void {
		$sweep  = $this->sweep(block: ['action' => 'anonymise', 'keep' => ['name']]);
		$object = $this->expiredObject();
		$after  = ['id' => 'o-1', 'name' => 'Jan', 'bsn' => null];
		$order  = [];

		$this->trail->expects($this->once())->method('redactTrail')
			->with(
				$object,
				$this->callback(
					static function (TrailRedactionRequest $request) use ($after, &$order): bool {
						$order[] = 'trail';
						return $request->profile === ExpiredObjectSweeper::AUDIT_ANONYMISED
							&& $request->keep === ['name', 'id']
							&& $request->after === $after
							&& $request->job === ExpiredObjectSweeper::TRAIL_JOB;
					}
				)
			);
		$this->store->expects($this->once())->method('anonymise')
			->with($sweep->register, $sweep->schema, $object, $after)
			->willReturnCallback(
				static function () use (&$order): void {
					$order[] = 'store';
				}
			);
		$this->store->expects($this->once())->method('audit')
			->with($object, ExpiredObjectSweeper::AUDIT_ANONYMISED, ['expires' => '2026-01-31T00:00:00+00:00', 'kept' => ['name']]);

		$this->assertSame('anonymised', $this->outcomes->apply(sweep: $sweep, object: $object));
		$this->assertSame(['trail', 'store'], $order);
	}//end testAnAnonymisationRedactsTheTrailThenStoresTheEmptiedData()

	/**
	 * A failing trail redaction leaves the object as it was, so the next run takes it again.
	 *
	 * @return void
	 */
	public function testAFailingRedactionLeavesTheObjectUntouched(): void {
		$this->trail->method('redactTrail')->willThrowException(new \RuntimeException('trail down'));
		$this->store->expects($this->never())->method('anonymise');
		$this->store->expects($this->never())->method('audit');

		$this->expectException(\RuntimeException::class);
		$this->outcomes->apply(sweep: $this->sweep(block: ['action' => 'anonymise']), object: $this->expiredObject());
	}//end testAFailingRedactionLeavesTheObjectUntouched()

	/**
	 * The object's action field overrides the schema's default action.
	 *
	 * @return void
	 */
	public function testTheActionFieldOverridesTheDefault(): void {
		$sweep  = $this->sweep(block: ['action' => 'anonymise', 'actionField' => 'fate']);
		$object = $this->expiredObject(data: ['id' => 'o-2', 'fate' => 'destroy']);
		$this->store->expects($this->once())->method('delete')->willReturn(true);
		$this->store->expects($this->never())->method('anonymise');

		$this->assertSame('deleted', $this->outcomes->apply(sweep: $sweep, object: $object));
	}//end testTheActionFieldOverridesTheDefault()

	/**
	 * An object without an expiry date audits a null expiry.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAnExpiryAuditsNull(): void {
		$object = new ObjectEntity();
		$object->setObject(['id' => 'o-3']);
		$this->store->expects($this->once())->method('archive');
		$this->store->expects($this->once())->method('audit')->with($object, ExpiredObjectSweeper::AUDIT_ARCHIVED, ['expires' => null]);

		$this->assertSame('archived', $this->outcomes->apply(sweep: $this->sweep(block: ['action' => 'archive']), object: $object));
	}//end testAnObjectWithoutAnExpiryAuditsNull()
}//end class
