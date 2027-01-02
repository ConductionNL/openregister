<?php

/**
 * ImportRowDecider: what one preview row becomes (create, update, skip or refuse).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use Exception;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Import\ConflictPolicy;
use OCA\OpenRegister\Service\Import\ImportDestination;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\ImportPreviewTargets;
use OCA\OpenRegister\Service\Import\ImportProvenanceLedger;
use OCA\OpenRegister\Service\Import\ImportRowDecider;
use OCA\OpenRegister\Service\Import\ImportRun;
use OCA\OpenRegister\Service\Import\MatchResolver;
use OCA\OpenRegister\Service\Import\Provenance;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Import\ImportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportPreviewMatching::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportPreviewTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportRowPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportRowFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ConflictPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\Provenance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RowImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\MatchResolver::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Service\Import\ImportRowDecider::class)]
class ImportRowDeciderTest extends TestCase {

	/**
	 * Finds the objects a row matches.
	 *
	 * @var MatchResolver&MockObject
	 */
	private MatchResolver&MockObject $resolver;

	/**
	 * Maps a pack's columns.
	 *
	 * @var MappingEngine&MockObject
	 */
	private MappingEngine&MockObject $engine;

	/**
	 * Turns a row into an object.
	 *
	 * @var ImportService&MockObject
	 */
	private ImportService&MockObject $importService;

	/**
	 * Validates the object against the schema.
	 *
	 * @var ObjectWriterInterface&MockObject
	 */
	private ObjectWriterInterface&MockObject $validator;

	/**
	 * Build the mocked boundaries.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->resolver      = $this->createMock(MatchResolver::class);
		$this->engine        = $this->createMock(MappingEngine::class);
		$this->importService = $this->createMock(ImportService::class);
		$this->importService->method('transformCsvRow')->willReturnCallback(static fn (array $rowData): array => $rowData);
		$this->validator = $this->createMock(ObjectWriterInterface::class);
		$this->validator->method('validate')->willReturn(new ValidationResult(null));
	}//end setUp()

	/**
	 * The decider over the mocked boundaries.
	 *
	 * @param ImportProvenanceLedger|null $ledger The provenance ledger, when there is one.
	 *
	 * @return ImportRowDecider
	 */
	private function decider(?ImportProvenanceLedger $ledger=null): ImportRowDecider {
		$matching = new ImportPreviewMatching(
			$this->resolver,
			$this->engine,
			$this->createMock(MigrationPackService::class),
			$this->importService,
			$ledger
		);
		$targets = new ImportPreviewTargets(
			$this->createMock(RegisterMapperInterface::class),
			$this->createMock(SchemaMapperInterface::class),
			$this->validator,
			$this->createMock(ObjectOperationsInterface::class)
		);

		return new ImportRowDecider($matching, $targets);
	}//end decider()

	/**
	 * A run with a policy and match key.
	 *
	 * @param string            $policy   The conflict policy.
	 * @param array<int,string> $matchKey The match key.
	 * @param array|null        $pack     The migration pack, when mapped.
	 *
	 * @return ImportRun
	 */
	private function importRun(string $policy=ConflictPolicy::UPDATE_ONLY, array $matchKey=['email'], ?array $pack=null): ImportRun {
		$preview = new ImportPreview();
		$preview->setPolicy($policy);
		$preview->setMatchKey($matchKey);

		return new ImportRun($preview, new ImportDestination(new Register(), new Schema()), $pack);
	}//end importRun()

	/**
	 * A row that matches nothing is created under a policy that creates.
	 *
	 * @return void
	 */
	public function testAnUnmatchedRowIsCreated(): void {
		$this->resolver->method('matchesOf')->willReturn([]);

		$decision = $this->decider()->decide(['row' => 1, 'data' => ['email' => 'a@x.nl']], $this->importRun(ConflictPolicy::UPSERT));

		$this->assertSame(ImportPreviewRow::DECISION_CREATE, $decision['decision']);
		$this->assertSame([], $decision['candidates']);
		$this->assertSame('a@x.nl', $decision['payload']['email']);
	}//end testAnUnmatchedRowIsCreated()

	/**
	 * A row that matches nothing is skipped under update-only.
	 *
	 * @return void
	 */
	public function testAnUnmatchedRowIsSkippedUnderUpdateOnly(): void {
		$this->resolver->method('matchesOf')->willReturn([]);

		$decision = $this->decider()->decide(['row' => 1, 'data' => ['email' => 'a@x.nl']], $this->importRun(ConflictPolicy::UPDATE_ONLY));

		$this->assertSame(ImportPreviewRow::DECISION_SKIP, $decision['decision']);
		$this->assertNull($decision['targetUuid']);
	}//end testAnUnmatchedRowIsSkippedUnderUpdateOnly()

	/**
	 * A row that hits more than one object is refused, with the candidates listed.
	 *
	 * @return void
	 */
	public function testAnAmbiguousRowIsRefused(): void {
		$this->resolver->method('matchesOf')->willReturn(['u-1', 'u-2']);

		$decision = $this->decider()->decide(['row' => 1, 'data' => ['email' => 'a@x.nl']], $this->importRun(ConflictPolicy::UPSERT));

		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $decision['decision']);
		$this->assertSame(['u-1', 'u-2'], $decision['candidates']);
		$this->assertStringContainsString('more than one object', (string) $decision['reason']);
	}//end testAnAmbiguousRowIsRefused()

	/**
	 * A row the schema does not accept is refused with the validation message and its object.
	 *
	 * @return void
	 */
	public function testARowThatDoesNotValidateIsRefused(): void {
		$invalid = $this->createMock(ValidationResult::class);
		$invalid->method('isValid')->willReturn(false);
		$validator = $this->createMock(ObjectWriterInterface::class);
		$validator->method('validate')->willReturn($invalid);
		$validator->method('generateErrorMessage')->willReturn('email is required');
		$this->validator = $validator;
		$this->resolver->expects($this->never())->method('matchesOf');

		$decision = $this->decider()->decide(['row' => 1, 'data' => ['name' => 'A']], $this->importRun());

		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $decision['decision']);
		$this->assertSame('The row does not validate against the schema: email is required', $decision['reason']);
		$this->assertSame(['name' => 'A'], $decision['payload']);
	}//end testARowThatDoesNotValidateIsRefused()

	/**
	 * A row that cannot be mapped onto the schema is refused with the cause.
	 *
	 * @return void
	 */
	public function testARowThatCannotBeTransformedIsRefused(): void {
		$importService = $this->createMock(ImportService::class);
		$importService->method('transformCsvRow')->willThrowException(new Exception('bad date'));
		$this->importService = $importService;

		$decision = $this->decider()->decide(['row' => 4, 'data' => ['when' => 'x']], $this->importRun());

		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $decision['decision']);
		$this->assertSame('The row could not be mapped onto the schema: bad date', $decision['reason']);
	}//end testARowThatCannotBeTransformedIsRefused()

	/**
	 * With a migration pack the mapped data is decided, and a mapping error refuses the row.
	 *
	 * @return void
	 */
	public function testAMigrationPackMapsTheRowFirst(): void {
		$this->engine->method('mapRow')->willReturnOnConsecutiveCalls(
			['data' => ['email' => 'mapped@x.nl'], 'errors' => []],
			['data' => [], 'errors' => [['source' => 'Mail', 'message' => 'is not an address']]]
		);
		$this->resolver->method('matchesOf')->willReturn([]);
		$run     = $this->importRun(ConflictPolicy::UPSERT, ['email'], ['fieldMappings' => []]);
		$decider = $this->decider();

		$mapped = $decider->decide(['row' => 1, 'data' => ['Mail' => 'm']], $run);
		$this->assertSame('mapped@x.nl', $mapped['payload']['email']);

		$refused = $decider->decide(['row' => 2, 'data' => ['Mail' => 'm']], $run);
		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $refused['decision']);
		$this->assertSame('The column mapping refused this row. source column "Mail": is not an address', $refused['reason']);
	}//end testAMigrationPackMapsTheRowFirst()

	/**
	 * A row that carries no matchable provenance matches nothing and is not looked up.
	 *
	 * @return void
	 */
	public function testARowWithUnmatchableProvenanceHasNoCandidates(): void {
		$this->resolver->expects($this->never())->method('matchesOf');
		$row = [
			'row'  => 1,
			'data' => ['email' => 'a@x.nl', Provenance::ROW_KEY => ['provider' => 'redmine', 'sourceIdentifier' => '5', 'matchable' => false]],
		];

		$decision = $this->decider()->decide($row, $this->importRun(ConflictPolicy::UPSERT));

		$this->assertSame(ImportPreviewRow::DECISION_CREATE, $decision['decision']);
		$this->assertSame([], $decision['candidates']);
	}//end testARowWithUnmatchableProvenanceHasNoCandidates()

	/**
	 * The provenance match key needs the ledger, and a row without a source identity is refused.
	 *
	 * @return void
	 */
	public function testTheProvenanceKeyNeedsTheLedgerAndAnIdentity(): void {
		$run = $this->importRun(ConflictPolicy::UPSERT, [Provenance::MATCH_KEY]);
		$row = ['row' => 1, 'data' => ['email' => 'a@x.nl', Provenance::ROW_KEY => ['provider' => 'redmine', 'sourceIdentifier' => '5']]];

		$noLedger = $this->decider()->decide($row, $run);
		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $noLedger['decision']);
		$this->assertSame('The provenance ledger is not available.', $noLedger['reason']);

		$ledger = $this->createMock(ImportProvenanceLedger::class);
		$ledger->method('candidatesFor')->willReturn(null);
		$noIdentity = $this->decider($ledger)->decide($row, $run);
		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $noIdentity['decision']);
		$this->assertStringContainsString('needs a migration record with a provider and a source identifier', (string) $noIdentity['reason']);
	}//end testTheProvenanceKeyNeedsTheLedgerAndAnIdentity()

	/**
	 * The provenance match key takes its candidates from the ledger, and one match is updated.
	 *
	 * @return void
	 */
	public function testTheProvenanceKeyTakesItsCandidatesFromTheLedger(): void {
		$ledger = $this->createMock(ImportProvenanceLedger::class);
		$ledger->method('candidatesFor')->willReturn(['u-9']);
		$this->resolver->expects($this->never())->method('matchesOf');
		$row = ['row' => 1, 'data' => ['email' => 'a@x.nl', Provenance::ROW_KEY => ['provider' => 'redmine', 'sourceIdentifier' => '5']]];

		$decision = $this->decider($ledger)->decide($row, $this->importRun(ConflictPolicy::UPSERT, [Provenance::MATCH_KEY]));

		$this->assertSame(ImportPreviewRow::DECISION_UPDATE, $decision['decision']);
		$this->assertSame('u-9', $decision['targetUuid']);
		$this->assertSame('u-9', $decision['payload']['@self']['id']);
	}//end testTheProvenanceKeyTakesItsCandidatesFromTheLedger()
}//end class
