<?php

/**
 * Unit tests for ArchivalNominationDesk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalNominationDesk;
use OCA\OpenRegister\Controller\Support\ArchivalNominationSubject;
use OCA\OpenRegister\Controller\Support\ArchivalReclassification;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;

/**
 * An archivist recomputes a record's nomination or changes its classification, with a reason that is audited.
 */
#[CoversClass(ArchivalNominationDesk::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalNominationSubject::class)]
#[UsesClass(ArchivalReclassification::class)]
#[UsesClass(NominationRecompute::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
final class ArchivalNominationDeskTest extends ArchivalSupportTestCase {

	/**
	 * The record whose nomination is asked for.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $record;

	/**
	 * Its schema.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Make a record of schema 12 with a retention block.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->record = new ObjectEntity();
		$this->record->setUuid('rec-1');
		$this->record->setSchema('12');
		$this->record->setRetention(['archiefnominatie' => 'vernietigen']);
		$this->schema = new Schema();
	}//end setUp()

	/**
	 * The desk over the services.
	 *
	 * @return ArchivalNominationDesk
	 */
	private function desk(): ArchivalNominationDesk {
		return new ArchivalNominationDesk(access: $this->access(), nominations: $this->nominations, mappers: $this->services()->mappers);
	}//end desk()

	/**
	 * Let the mappers find the record and its schema.
	 *
	 * @return void
	 */
	private function recordExists(): void {
		$this->objectMapper->method('find')->with('rec-1', null, null, false, false, false)->willReturn($this->record);
		$this->schemaMapper->method('find')->with('12', $this->anything(), false)->willReturn($this->schema);
	}//end recordExists()

	/**
	 * A non-archivist may not recompute.
	 *
	 * @return void
	 */
	public function testRecomputeNeedsTheArchivistRole(): void {
		$this->signIn(uid: 'piet');
		$this->nominations->expects($this->never())->method('recompute');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->desk()->recomputeFor(id: 'rec-1', reason: 'why')->getStatus());
	}//end testRecomputeNeedsTheArchivistRole()

	/**
	 * A blank reason is a 400.
	 *
	 * @return void
	 */
	public function testRecomputeNeedsAReason(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->objectMapper->expects($this->never())->method('find');

		$response = $this->desk()->recomputeFor(id: 'rec-1', reason: '  ');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Recomputing a nomination is recorded, so a reason is required'], $response->getData());
	}//end testRecomputeNeedsAReason()

	/**
	 * A record that cannot be found, or whose schema cannot, is a 404.
	 *
	 * @return void
	 */
	public function testRecomputeOfAnUnknownRecordIsA404(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->objectMapper->method('find')->willReturn($this->record);
		$this->schemaMapper->method('find')->willThrowException(new RuntimeException('gone'));

		$response = $this->desk()->recomputeFor(id: 'rec-1', reason: 'new rule');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Record not found'], $response->getData());
	}//end testRecomputeOfAnUnknownRecordIsA404()

	/**
	 * A recomputed nomination is saved, audited with status, rule and reason, and answered.
	 *
	 * @return void
	 */
	public function testARecomputedNominationIsSavedAndAudited(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$nomination = ['status' => 'nominated', 'rule' => '1.1', 'date' => '2031-01-01'];
		$this->nominations->expects($this->once())->method('recompute')->willReturnCallback(
			function (NominationRecompute $request) use ($nomination): array {
				$this->assertSame($this->record, $request->object);
				$this->assertSame($this->schema, $request->schema);
				$this->assertSame('anna', $request->actor);
				$this->assertSame('new rule', $request->reason);
				return $nomination;
			}
		);
		$this->objectMapper->expects($this->once())->method('update')->with($this->record);

		$response = $this->desk()->recomputeFor(id: 'rec-1', reason: 'new rule');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['nomination' => $nomination], $response->getData());
		$this->assertSame('archival.nomination_recomputed', $this->audited[0]->action);
		$this->assertSame($this->record, $this->audited[0]->object);
		$this->assertSame(['status' => 'nominated', 'rule' => '1.1', 'reason' => 'new rule'], $this->audited[0]->context);
	}//end testARecomputedNominationIsSavedAndAudited()

	/**
	 * A record no rule applies to is a 409 with the reason; nothing is saved or audited.
	 *
	 * @return void
	 */
	public function testANotApplicableRecomputeIsA409(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$this->nominations->method('recompute')->willReturn(
			['status' => ArchivalNominationServiceInterface::STATUS_NOT_APPLICABLE, 'unnominatableReason' => 'no declaration']
		);
		$this->objectMapper->expects($this->never())->method('update');

		$response = $this->desk()->recomputeFor(id: 'rec-1', reason: 'new rule');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('no declaration', $response->getData()['reason']);
		$this->assertSame([], $this->audited);
	}//end testANotApplicableRecomputeIsA409()

	/**
	 * A failing recompute is logged and a 500; nothing is audited.
	 *
	 * @return void
	 */
	public function testAFailingRecomputeIsA500(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$this->nominations->method('recompute')->willReturn(['status' => 'nominated']);
		$this->objectMapper->method('update')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('rec-1: db down'));

		$response = $this->desk()->recomputeFor(id: 'rec-1', reason: 'new rule');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'The nomination could not be recomputed'], $response->getData());
		$this->assertSame([], $this->audited);
	}//end testAFailingRecomputeIsA500()

	/**
	 * Changing a classification needs a reason.
	 *
	 * @return void
	 */
	public function testClassifyNeedsAReason(): void {
		$this->signIn(uid: 'anna', archivist: true);

		$response = $this->desk()->classifyFor(id: 'rec-1', change: new ArchivalReclassification(classification: '1.1', reason: null));

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Changing a record\'s classification is recorded, so a reason is required'], $response->getData());
	}//end testClassifyNeedsAReason()

	/**
	 * A classification that is neither text nor null is a 400.
	 *
	 * @return void
	 */
	public function testClassifyRefusesANonTextCategory(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->objectMapper->expects($this->never())->method('find');

		$response = $this->desk()->classifyFor(id: 'rec-1', change: new ArchivalReclassification(classification: 11, reason: 'r'));

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'The classification must be a selectielijst category (text) or null'], $response->getData());
	}//end testClassifyRefusesANonTextCategory()

	/**
	 * Classifying an unknown record is a 404.
	 *
	 * @return void
	 */
	public function testClassifyOfAnUnknownRecordIsA404(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->objectMapper->method('find')->willThrowException(new RuntimeException('gone'));

		$response = $this->desk()->classifyFor(id: 'rec-1', change: new ArchivalReclassification(classification: '1.1', reason: 'r'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testClassifyOfAnUnknownRecordIsA404()

	/**
	 * A new classification is applied with the trimmed category and reason, saved, audited and answered.
	 *
	 * @return void
	 */
	public function testANewClassificationIsSavedAndAudited(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$nomination = ['status' => 'nominated', 'rule' => '1.1'];
		$this->nominations->expects($this->once())->method('reclassify')->willReturnCallback(
			function (NominationRecompute $request, ?string $classification) use ($nomination): array {
				$this->assertSame('1.1', $classification);
				$this->assertSame('wrong category', $request->reason);
				$this->assertSame('anna', $request->actor);
				return $nomination;
			}
		);
		$this->objectMapper->expects($this->once())->method('update')->with($this->record);

		$change   = new ArchivalReclassification(classification: ' 1.1 ', reason: ' wrong category ');
		$response = $this->desk()->classifyFor(id: 'rec-1', change: $change);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['classification' => '1.1', 'nomination' => $nomination], $response->getData());
		$this->assertSame('archival.classification_set', $this->audited[0]->action);
		$this->assertSame(
			['classification' => '1.1', 'status' => 'nominated', 'rule' => '1.1', 'reason' => 'wrong category'],
			$this->audited[0]->context
		);
	}//end testANewClassificationIsSavedAndAudited()

	/**
	 * A classification no rule applies to is a 409, and the record's retention is put back as it was.
	 *
	 * @return void
	 */
	public function testANotApplicableClassificationRestoresTheRetention(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$this->nominations->method('reclassify')->willReturnCallback(
			function (): array {
				$this->record->setRetention(['archiefnominatie' => 'bewaren']);
				return ['status' => ArchivalNominationServiceInterface::STATUS_NOT_APPLICABLE];
			}
		);
		$this->objectMapper->expects($this->never())->method('update');

		$response = $this->desk()->classifyFor(id: 'rec-1', change: new ArchivalReclassification(classification: '9.9', reason: 'r'));

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['archiefnominatie' => 'vernietigen'], $this->record->getRetention());
		$this->assertSame([], $this->audited);
	}//end testANotApplicableClassificationRestoresTheRetention()

	/**
	 * An invalid classification is a 422 with the validator's message.
	 *
	 * @return void
	 */
	public function testAnInvalidClassificationIsA422(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$this->nominations->method('reclassify')->willThrowException(new ValidationException('Unknown category 9.9'));

		$response = $this->desk()->classifyFor(id: 'rec-1', change: new ArchivalReclassification(classification: '9.9', reason: 'r'));

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(['error' => 'Unknown category 9.9'], $response->getData());
	}//end testAnInvalidClassificationIsA422()

	/**
	 * A classification that cannot be saved is logged and a 500; nothing is audited.
	 *
	 * @return void
	 */
	public function testAnUnsavedClassificationIsA500(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->recordExists();
		$this->nominations->method('reclassify')->willReturn(['status' => 'nominated']);
		$this->objectMapper->method('update')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('classification of rec-1: db down'));

		$response = $this->desk()->classifyFor(id: 'rec-1', change: new ArchivalReclassification(classification: '1.1', reason: 'r'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'The classification could not be changed'], $response->getData());
		$this->assertSame([], $this->audited);
	}//end testAnUnsavedClassificationIsA500()
}//end class
