<?php

/**
 * Unit tests for the classes the change gate listener delegates to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;


use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Listener\ChangeGateApproval;
use OCA\OpenRegister\Listener\ChangeGateFieldDiff;
use OCA\OpenRegister\Listener\ChangeGatePendingStore;
use OCA\OpenRegister\Listener\ChangeGateSchemas;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The field diff, the schema reader, the pending-change store and the
 * approval that ChangeGateListener hands its jobs to.
 *
 * @covers \OCA\OpenRegister\Listener\ChangeGateApproval
 * @covers \OCA\OpenRegister\Listener\ChangeGateFieldDiff
 * @covers \OCA\OpenRegister\Listener\ChangeGatePendingStore
 * @covers \OCA\OpenRegister\Listener\ChangeGateSchemas
 * @uses \OCA\OpenRegister\Db\DraftVersion
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\TaskSequence
 * @uses \OCA\OpenRegister\Service\Task\ChangeGateDeclaration
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
class ChangeGatePartsTest extends TestCase {

	/**
	 * An object with this data.
	 *
	 * @param array<string, mixed> $data The data.
	 * @param string               $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function object(array $data, string $uuid='rec-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema('supplier');
		$object->setObject($data);

		return $object;
	}//end object()

	/**
	 * A draft version with this key, of this chain.
	 *
	 * @param string $key   The draft key.
	 * @param string $chain The chain.
	 *
	 * @return DraftVersion
	 */
	private static function draft(string $key, string $chain='iban'): DraftVersion {
		$draft = new DraftVersion();
		$draft->setDraftKey($key);
		$draft->setName($chain);

		return $draft;
	}//end draft()

	/**
	 * Drafts that hold these versions for every object.
	 *
	 * @param list<DraftVersion> $versions The versions.
	 *
	 * @return ObjectDraftsInterface
	 */
	private function drafts(array $versions): ObjectDraftsInterface {
		$drafts = $this->createMock(ObjectDraftsInterface::class);
		$drafts->method('draftVersionsOf')->willReturn($versions);

		return $drafts;
	}//end drafts()

	/**
	 * Changed, added and removed fields are reported; metadata, ids and unchanged fields are not.
	 *
	 * @return void
	 */
	public function testTheDiffNamesChangedAddedAndRemovedOwnFields(): void {
		$stored  = self::object(data: ['iban' => 'NL01', 'name' => 'Acme', 'city' => 'Utrecht', 'id' => 1]);
		$written = self::object(data: ['iban' => 'NL02', 'name' => 'Acme', 'phone' => '06', '@self' => ['x' => 1], 'uuid' => 'u']);

		$this->assertSame(
			['iban' => 'NL02', 'phone' => '06', 'city' => null],
			(new ChangeGateFieldDiff())->changedFields(written: $written, stored: $stored)
		);
	}//end testTheDiffNamesChangedAddedAndRemovedOwnFields()

	/**
	 * A create changes every own field it writes.
	 *
	 * @return void
	 */
	public function testACreateChangesEveryOwnField(): void {
		$this->assertSame(
			['iban' => 'NL02'],
			(new ChangeGateFieldDiff())->changedFields(written: self::object(data: ['iban' => 'NL02', 'id' => 3]), stored: null)
		);
	}//end testACreateChangesEveryOwnField()

	/**
	 * Only named chain entries that declare a change gate are returned; a missing schema gives none.
	 *
	 * @return void
	 */
	public function testTheSchemasGivesOnlyTheChangeGates(): void {
		$gate   = ['gate' => ['change' => ['properties' => ['iban']]]];
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-approval-chains' => ['iban' => $gate, 'plain' => ['steps' => []], 0 => $gate]]);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			static function (mixed $id) use ($schema): Schema {
				if ($id === 'supplier') {
					return $schema;
				}

				throw new DoesNotExistException('gone');
			}
		);
		$schemas = new ChangeGateSchemas(schemas: $mapper);

		$this->assertSame(['iban' => $gate], $schemas->changeGatesOf(object: self::object(data: [])));

		$gone = self::object(data: []);
		$gone->setSchema('other');
		$this->assertSame([], $schemas->changeGatesOf(object: $gone));
		$this->assertNull($schemas->schemaOf(object: $gone));
	}//end testTheSchemasGivesOnlyTheChangeGates()

	/**
	 * The next pending key is one past the highest pending key in use; other drafts do not count.
	 *
	 * @return void
	 */
	public function testTheNextKeyIsOnePastTheHighestPendingKey(): void {
		$store = new ChangeGatePendingStore(drafts: $this->drafts(versions: [self::draft(key: 'pending-2'), self::draft(key: 'concept-9'), self::draft(key: 'pending-5')]), sequences: null);
		$this->assertSame('pending-6', $store->nextKey(objectUuid: 'rec-1'));

		$empty = new ChangeGatePendingStore(drafts: $this->drafts(versions: []), sequences: null);
		$this->assertSame('pending-1', $empty->nextKey(objectUuid: 'rec-1'));
	}//end testTheNextKeyIsOnePastTheHighestPendingKey()

	/**
	 * A held create is drafted against an empty base under the asked uuid, or a fresh one.
	 *
	 * @return void
	 */
	public function testAHeldCreateGetsAnEmptyReservedBase(): void {
		$store = new ChangeGatePendingStore(drafts: $this->drafts(versions: []), sequences: null);

		$base = $store->reservedBase(written: self::object(data: ['iban' => 'NL02'], uuid: 'asked'));
		$this->assertSame('asked', $base->getUuid());
		$this->assertSame('7', $base->getRegister());
		$this->assertSame('supplier', $base->getSchema());
		$this->assertArrayNotHasKey('iban', $base->getObject());

		$fresh = $store->reservedBase(written: self::object(data: [], uuid: ''));
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string)$fresh->getUuid());
	}//end testAHeldCreateGetsAnEmptyReservedBase()

	/**
	 * The open pending change is the pending draft of the same chain.
	 *
	 * @return void
	 */
	public function testTheOpenPendingChangeIsThePendingDraftOfTheChain(): void {
		$mine  = self::draft(key: 'pending-3');
		$drafts = $this->drafts(versions: [self::draft(key: 'concept-1'), self::draft(key: 'pending-2', chain: 'other'), $mine]);
		$approval = new ChangeGateApproval(schemas: $this->createMock(SchemaMapperInterface::class), drafts: $drafts, objects: null, logger: new NullLogger());

		$this->assertSame($mine, $approval->openPendingChange(objectUuid: 'rec-1', chainKey: 'iban'));
		$this->assertNull($approval->openPendingChange(objectUuid: 'rec-1', chainKey: 'none'));
		$this->assertFalse($approval->isReleasing(uuid: 'rec-1'));
	}//end testTheOpenPendingChangeIsThePendingDraftOfTheChain()

	/**
	 * A rejected sequence discards its pending change; an unanchored one touches nothing.
	 *
	 * @return void
	 */
	public function testARejectionDiscardsThePendingChangeAndAnUnanchoredSequenceDoesNothing(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-approval-chains' => ['iban' => ['gate' => ['change' => ['properties' => ['iban']]]]]]);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturn($schema);

		$pending = self::draft(key: 'pending-1');
		$drafts  = $this->createMock(ObjectDraftsInterface::class);
		$drafts->method('draftVersionsOf')->willReturn([$pending]);
		$drafts->expects($this->once())->method('deleteDraftVersion')->with($pending);

		$approval = new ChangeGateApproval(schemas: $mapper, drafts: $drafts, objects: null, logger: new NullLogger());

		$unanchored = new TaskSequence();
		$unanchored->setChainKey('iban');
		$approval->decide(event: new TaskSequenceRejectedEvent(sequence: $unanchored, task: new Task()));

		$sequence = new TaskSequence();
		$sequence->setAnchorObjectUuid('rec-1');
		$sequence->setChainKey('iban');
		$sequence->setSchemaId(4);
		$approval->decide(event: new TaskSequenceRejectedEvent(sequence: $sequence, task: new Task()));
	}//end testARejectionDiscardsThePendingChangeAndAnUnanchoredSequenceDoesNothing()
}//end class
