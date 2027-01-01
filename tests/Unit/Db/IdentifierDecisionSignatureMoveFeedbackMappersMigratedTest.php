<?php

/**
 * Six small mappers against their migrated tables.
 *
 * ForeignIdentifierMapper, IdentifierSchemeRunMapper, DecisionMapper,
 * TextSignatureMapper, DocumentMoveMapper and FeedbackMapper were only reached
 * through mocked query builders or the services above them. These tests run
 * their queries as SQL on the tables the migrations create: a foreign id found
 * by issuer and value and listed per object in order; a scheme run found by id
 * and by its active sequence; decisions stamped on insert and listed per
 * subject newest first; text signatures keyed by file, chunk-safe, replaced and
 * deleted per file; document moves listed per register, switched only when
 * verified, and the switched old ids without versions; feedback stamped on
 * insert and update, found per message and user, and deleted per conversation.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Decision;
use OCA\OpenRegister\Db\DecisionMapper;
use OCA\OpenRegister\Db\DocumentMove;
use OCA\OpenRegister\Db\DocumentMoveMapper;
use OCA\OpenRegister\Db\Feedback;
use OCA\OpenRegister\Db\FeedbackMapper;
use OCA\OpenRegister\Db\ForeignIdentifier;
use OCA\OpenRegister\Db\ForeignIdentifierMapper;
use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCA\OpenRegister\Db\IdentifierSchemeRunMapper;
use OCA\OpenRegister\Db\TextSignature;
use OCA\OpenRegister\Db\TextSignatureMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ForeignIdentifierMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\IdentifierSchemeRunMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\DecisionMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TextSignatureMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\DocumentMoveMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FeedbackMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ForeignIdentifier::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierSchemeRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Decision::class)]
#[UsesClass(\OCA\OpenRegister\Db\TextSignature::class)]
#[UsesClass(\OCA\OpenRegister\Db\DocumentMove::class)]
#[UsesClass(\OCA\OpenRegister\Db\Feedback::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class IdentifierDecisionSignatureMoveFeedbackMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_foreign_ids',
				'openregister_id_scheme_runs',
				'openregister_decisions',
				'openregister_text_signatures',
				'openregister_document_moves',
				'openregister_feedback',
			]
		);
	}//end setUp()

	/**
	 * A foreign id is found by issuer and value only together; an object's ids list by issuer, then value.
	 *
	 * @return void
	 */
	public function testForeignIdentifiersByIssuerValueAndPerObject(): void {
		$mapper = new ForeignIdentifierMapper(db: $this->database->idbConnection());
		$add    = static function (string $object, string $issuer, string $value) use ($mapper): void {
			$row = new ForeignIdentifier();
			$row->setObjectUuid($object);
			$row->setIssuer($issuer);
			$row->setValue($value);
			$row->setCreated(new DateTime('2026-01-01 10:00:00'));
			$mapper->insert($row);
		};
		$add('obj-1', 'kvk', '222');
		$add('obj-1', 'bsn', '999');
		$add('obj-1', 'kvk', '111');
		$add('obj-2', 'kvk', '333');

		self::assertSame('obj-2', $mapper->findByIssuerAndValue(issuer: 'kvk', value: '333')->getObjectUuid());
		self::assertNull($mapper->findByIssuerAndValue(issuer: 'bsn', value: '333'));
		self::assertNull($mapper->findByIssuerAndValue(issuer: 'kvk', value: '999'));

		$listed = array_map(
			static fn (ForeignIdentifier $row): string => $row->getIssuer().':'.$row->getValue(),
			$mapper->findForObject(objectUuid: 'obj-1')
		);
		self::assertSame(['bsn:999', 'kvk:111', 'kvk:222'], $listed);
		self::assertSame([], $mapper->findForObject(objectUuid: 'obj-9'));
	}//end testForeignIdentifiersByIssuerValueAndPerObject()

	/**
	 * A scheme run is found by id and by the sequence it is running; a finished run holds no active sequence.
	 *
	 * @return void
	 */
	public function testSchemeRunsByIdAndRunningSequence(): void {
		$mapper  = new IdentifierSchemeRunMapper(db: $this->database->idbConnection());
		$running = new IdentifierSchemeRun();
		$running->setSequence('zaak');
		$running->setActiveSequence('zaak');
		$running->setState(IdentifierSchemeRun::STATE_RUNNING);
		$running->setTotal(10);
		$running->setRegisterId(1);
		$running->setSchemaId(2);
		$running->setProperty('nummer');
		$running->setPreviousFormat('{n}');
		$running = $mapper->insert($running);

		$done = new IdentifierSchemeRun();
		$done->setSequence('besluit');
		$done->setState(IdentifierSchemeRun::STATE_COMPLETED);
		$done->setRegisterId(1);
		$done->setSchemaId(3);
		$done->setProperty('nummer');
		$done->setPreviousFormat('{n}');
		$done = $mapper->insert($done);

		self::assertSame('zaak', $mapper->findById(id: (int) $running->getId())->getSequence());
		self::assertSame(10, $mapper->findById(id: (int) $running->getId())->getTotal());
		self::assertSame('besluit', $mapper->findById(id: (int) $done->getId())->getSequence());
		self::assertNull($mapper->findById(id: 9999));

		self::assertSame((int) $running->getId(), (int) $mapper->findRunning(sequence: 'zaak')->getId());
		self::assertNull($mapper->findRunning(sequence: 'besluit'));
	}//end testSchemeRunsByIdAndRunningSequence()

	/**
	 * Insert stamps a uuid and a decision time unless given; a subject's decisions list newest first, then by id.
	 *
	 * @return void
	 */
	public function testDecisionsStampedAndListedPerSubject(): void {
		$mapper = new DecisionMapper(db: $this->database->idbConnection());
		$decide = static function (string $type, string $id, string $verdict, ?string $at, ?string $uuid=null) use ($mapper): Decision {
			$row = new Decision();
			$row->setSubjectType($type);
			$row->setSubjectId($id);
			$row->setVerdict($verdict);
			$row->setDecidedBy('admin');
			if ($at !== null) {
				$row->setDecidedAt(new DateTime($at));
			}

			if ($uuid !== null) {
				$row->setUuid($uuid);
			}

			return $mapper->insert($row);
		};

		$stamped = $decide('object', 'o-1', 'stamped', null);
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $stamped->getUuid());
		self::assertNotNull($stamped->getDecidedAt());

		$decide('object', 'o-2', 'old', '2026-01-01 09:00:00', 'kept-uuid');
		$decide('object', 'o-2', 'tie-a', '2026-01-02 09:00:00');
		$decide('object', 'o-2', 'tie-b', '2026-01-02 09:00:00');
		$decide('file', 'o-2', 'other type', '2026-01-03 09:00:00');

		self::assertSame('old', $mapper->findByUuid(uuid: 'kept-uuid')->getVerdict());
		self::assertSame('2026-01-01 09:00:00', $mapper->findByUuid(uuid: 'kept-uuid')->getDecidedAt()->format('Y-m-d H:i:s'));

		$verdicts = array_map(static fn (Decision $row): string => (string) $row->getVerdict(), $mapper->findForSubject(subjectType: 'object', subjectId: 'o-2'));
		self::assertSame(['tie-b', 'tie-a', 'old'], $verdicts);
		self::assertSame([], $mapper->findForSubject(subjectType: 'file', subjectId: 'o-1'));

		try {
			$mapper->findByUuid(uuid: 'missing');
			self::fail('An unknown uuid must not be found.');
		} catch (DoesNotExistException) {
			self::assertTrue(true);
		}
	}//end testDecisionsStampedAndListedPerSubject()

	/**
	 * The decision mapper refuses any other entity.
	 *
	 * @return void
	 */
	public function testDecisionMapperRefusesOtherEntities(): void {
		$mapper = new DecisionMapper(db: $this->database->idbConnection());
		$this->expectException(InvalidArgumentException::class);
		$mapper->insert(new Feedback());
	}//end testDecisionMapperRefusesOtherEntities()

	/**
	 * Signatures are keyed by file id, duplicates in the request ignored; a file's signature is replaced and deleted.
	 *
	 * @return void
	 */
	public function testTextSignaturesKeyedReplacedAndDeleted(): void {
		$mapper = new TextSignatureMapper(db: $this->database->idbConnection());
		$sign   = static function (int $file, string $signature): TextSignature {
			$row = new TextSignature();
			$row->setFileId($file);
			$row->setSignature($signature);
			$row->setShingleCount(3);
			$row->setTextSha256(str_repeat('a', 64));
			$row->setCreated(new DateTime('2026-01-01 10:00:00'));
			return $row;
		};
		$mapper->insert($sign(1, 'one'));
		$mapper->insert($sign(2, 'two'));
		$mapper->insert($sign(3, 'three'));

		$found = $mapper->findByFileIds(fileIds: [3, 1, 3, 42]);
		ksort($found);
		self::assertSame([1, 3], array_keys($found));
		self::assertSame('three', $found[3]->getSignature());
		self::assertSame([], $mapper->findByFileIds(fileIds: []));

		$mapper->replaceForFile(row: $sign(1, 'one again'));
		self::assertSame('one again', $mapper->findByFileIds(fileIds: [1])[1]->getSignature());
		self::assertSame(1, (int) $this->database->connection()->fetchOne('SELECT COUNT(*) FROM openregister_text_signatures WHERE file_id = 1'));

		$mapper->storeRecord(fileId: 4, record: ['signature' => [1, 2, 3], 'shingleCount' => 3, 'textSha256' => str_repeat('a', 64)]);
		$mapper->storeRecord(fileId: 4, record: ['signature' => [4, 5, 6], 'shingleCount' => 3, 'textSha256' => str_repeat('b', 64)]);
		self::assertSame(1, (int) $this->database->connection()->fetchOne('SELECT COUNT(*) FROM openregister_text_signatures WHERE file_id = 4'));
		self::assertSame(str_repeat('b', 64), $mapper->findByFileIds(fileIds: [4])[4]->getTextSha256());
		$mapper->deleteByFileId(fileId: 4);

		self::assertSame(1, $mapper->deleteByFileId(fileId: 2));
		self::assertSame(0, $mapper->deleteByFileId(fileId: 2));
		self::assertSame([1, 3], array_keys($mapper->findByFileIds(fileIds: [1, 2, 3])));
	}//end testTextSignaturesKeyedReplacedAndDeleted()

	/**
	 * A register's moves list by id; switching flips only verified moves of that register; switched old ids skip versions.
	 *
	 * @return void
	 */
	public function testDocumentMovesListedSwitchedAndOldIds(): void {
		$mapper = new DocumentMoveMapper(db: $this->database->idbConnection());
		$move   = static function (int $register, int $oldId, string $kind, string $state) use ($mapper): DocumentMove {
			$row = new DocumentMove();
			$row->setRegisterId($register);
			$row->setOldId($oldId);
			$row->setNewId($oldId + 100);
			$row->setKind($kind);
			$row->setState($state);
			$row->setMovedAt(new DateTime('2026-01-01 08:00:00'));
			return $mapper->insert($row);
		};
		$move(1, 10, DocumentMove::KIND_FILE, DocumentMove::STATE_VERIFIED);
		$move(1, 11, DocumentMove::KIND_FOLDER, DocumentMove::STATE_VERIFIED);
		$move(1, 12, DocumentMove::KIND_VERSION, DocumentMove::STATE_VERIFIED);
		$move(1, 13, DocumentMove::KIND_FILE, DocumentMove::STATE_COPIED);
		$move(2, 20, DocumentMove::KIND_FILE, DocumentMove::STATE_VERIFIED);

		self::assertSame([10, 11, 12, 13], array_map(static fn (DocumentMove $row): int => (int) $row->getOldId(), $mapper->forRegister(registerId: 1)));
		self::assertSame([], $mapper->switchedOldIds());

		$at = new DateTime('2026-02-01 12:00:00');
		self::assertSame(3, $mapper->switchRegister(registerId: 1, at: $at));
		self::assertSame(0, $mapper->switchRegister(registerId: 1, at: $at));

		$states = [];
		foreach ($mapper->forRegister(registerId: 1) as $row) {
			$states[(int) $row->getOldId()] = $row->getState();
			if ($row->getState() === DocumentMove::STATE_SWITCHED) {
				self::assertSame('2026-02-01 12:00:00', $row->getMovedAt()->format('Y-m-d H:i:s'));
			}
		}

		self::assertSame(
			[10 => 'switched', 11 => 'switched', 12 => 'switched', 13 => 'copied'],
			$states
		);
		self::assertSame('verified', $mapper->forRegister(registerId: 2)[0]->getState());
		self::assertSame([10 => true, 11 => true], $mapper->switchedOldIds());
	}//end testDocumentMovesListedSwitchedAndOldIds()

	/**
	 * Insert stamps uuid and times, update restamps; feedback is found per message and user and deleted per conversation.
	 *
	 * @return void
	 */
	public function testFeedbackStampedFoundAndDeletedPerConversation(): void {
		$mapper = new FeedbackMapper(db: $this->database->idbConnection());
		$give   = static function (int $message, int $conversation, string $user, string $type) use ($mapper): Feedback {
			$row = new Feedback();
			$row->setMessageId($message);
			$row->setConversationId($conversation);
			$row->setAgentId(1);
			$row->setUserId($user);
			$row->setType($type);
			return $mapper->insert($row);
		};

		$first = $give(1, 100, 'alice', 'positive');
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $first->getUuid());
		self::assertNotNull($first->getCreated());
		self::assertNotNull($first->getUpdated());
		$give(1, 100, 'bob', 'negative');
		$give(2, 200, 'alice', 'positive');

		$given = new Feedback();
		$given->setUuid('given-uuid');
		$given->setMessageId(3);
		$given->setConversationId(200);
		$given->setAgentId(1);
		$given->setUserId('carol');
		$given->setType('positive');
		$given->setCreated(new DateTime('2020-01-01 00:00:00'));
		$given = $mapper->insert($given);
		self::assertSame('given-uuid', $given->getUuid());
		self::assertSame('2020', $given->getCreated()->format('Y'));
		self::assertNotSame('2020', $given->getUpdated()->format('Y'));

		self::assertSame('negative', $mapper->findByMessage(messageId: 1, userId: 'bob')->getType());
		self::assertNull($mapper->findByMessage(messageId: 2, userId: 'bob'));

		$found = $mapper->findByMessage(messageId: 1, userId: 'alice');
		$found->setComment('changed my mind');
		$found->setUpdated(new DateTime('2020-01-01 00:00:00'));
		$updated = $mapper->update($found);
		self::assertNotSame('2020', $updated->getUpdated()->format('Y'));
		self::assertSame('changed my mind', $mapper->findByMessage(messageId: 1, userId: 'alice')->getComment());

		$mapper->deleteByConversation(conversationId: 100);
		self::assertNull($mapper->findByMessage(messageId: 1, userId: 'alice'));
		self::assertNull($mapper->findByMessage(messageId: 1, userId: 'bob'));
		self::assertNotNull($mapper->findByMessage(messageId: 2, userId: 'alice'));
		self::assertNotNull($mapper->findByMessage(messageId: 3, userId: 'carol'));
	}//end testFeedbackStampedFoundAndDeletedPerConversation()
}//end class
