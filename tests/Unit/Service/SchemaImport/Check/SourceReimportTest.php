<?php

/**
 * Unit test for update from source, the apply half (L1.8 reimport through the provider).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\Schema\SchemaChangeNoticeService;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportAnswer;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportGate;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceCheckInputs;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceReimport;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceReimportWriter;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateCheck;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Applying an update keeps local properties, keeps excluded properties out unless added, refuses
 * unconfirmed conflicts and an unacknowledged breaking merge, writes through the update gate and
 * refreshes baseline, upstream, include, importedAt and lastCheck.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SourceReimportTest extends TestCase {

	/**
	 * The schemas the mapper saved.
	 *
	 * @var array<int, Schema>
	 */
	private array $saved = [];

	/**
	 * The versioning service.
	 *
	 * @var SchemaVersioningService&MockObject
	 */
	private SchemaVersioningService&MockObject $versioning;

	/**
	 * The notice service.
	 *
	 * @var SchemaChangeNoticeService&MockObject
	 */
	private SchemaChangeNoticeService&MockObject $notices;

	/**
	 * Build the versioning and notice doubles: every change compatible unless a test says otherwise.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->versioning = $this->createMock(SchemaVersioningService::class);
		$this->versioning->method('classify')->willReturn(new SchemaChangeSet([['property' => 'x']], SchemaChangeSet::CLASS_COMPATIBLE, 'minor'));
		$this->versioning->method('nextVersion')->willReturn('1.1.0');
		$this->notices = $this->createMock(SchemaChangeNoticeService::class);
	}//end setUp()

	/**
	 * A DON-imported schema with a local property; the source took `name` and `geometrie` at import.
	 *
	 * @param array<string, mixed> $importSource Keys to add to or replace in its importSource.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $importSource = []): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setVersion('1.0.0');
		$schema->setProperties(['name' => ['type' => 'string'], 'local' => ['type' => 'string']]);
		$base = ['provider' => 'don', 'reference' => 'api', 'baseline' => ['name' => ['type' => 'string']], 'upstream' => ['version' => 'old'], 'importedAt' => 'then'];
		$schema->setConfiguration(['importSource' => $importSource + $base]);
		return $schema;
	}//end schema()

	/**
	 * The reimport over a preview that answers the given fresh properties.
	 *
	 * @param array<string, mixed> $fresh The fresh properties.
	 *
	 * @return ReimportAnswer The reimport, answered.
	 */
	private function reimport(array $fresh): ReimportAnswer {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('update')->willReturnCallback(function (Schema $schema): Schema {
			$this->saved[] = $schema;
			return $schema;
		});
		$store = $this->createMock(SchemaProviderStore::class);
		$store->method('get')->willReturnCallback(static fn (string $id) => (new SchemaProviderPresets())->get($id));
		$preview = $this->createMock(ProviderPreview::class);
		$preview->method('draft')->willReturn(['properties' => $fresh, 'upstream' => ['version' => '2026-12-20', 'commit' => 'aaaaaaa']]);

		$check = new SourceUpdateCheck(new SourceCheckInputs($mapper, $store, new \OCA\OpenRegister\Service\Schema\SchemaDiffService()), $preview);
		return new ReimportAnswer(new SourceReimport($check, new SourceReimportWriter($mapper, new ReimportGate($this->versioning, $this->notices))));
	}//end reimport()

	/**
	 * Without apply the diff is answered and nothing is written.
	 *
	 * @return void
	 */
	public function testThePreviewWritesNothing(): void {
		$answer = $this->reimport(['name' => ['type' => 'string'], 'email' => ['type' => 'string']])->answer($this->schema(), []);

		$this->assertSame(200, $answer['status']);
		$this->assertSame(['email'], $answer['body']['diff']['added']);
		$this->assertSame([], $answer['body']['diff']['excluded']);
		$this->assertSame('safe', $answer['body']['classification']);
		$this->assertSame([], $this->saved);
	}//end testThePreviewWritesNothing()

	/**
	 * Applying keeps the local property, takes the new one and refreshes the provenance.
	 *
	 * @return void
	 */
	public function testLocalAdditionsSurviveAndProvenanceIsRefreshed(): void {
		$schema = $this->schema();
		$this->versioning->expects($this->once())->method('recordChange')->with(7, $this->callback(static fn ($record) => $record->origin === 'source merge' && $record->version === '1.1.0'));

		$answer = $this->reimport(['name' => ['type' => 'string'], 'email' => ['type' => 'string']])->answer($schema, ['apply' => 'true']);

		$this->assertSame(200, $answer['status']);
		$this->assertSame(['name' => ['type' => 'string'], 'local' => ['type' => 'string'], 'email' => ['type' => 'string']], $schema->getProperties());
		$this->assertSame('1.1.0', $schema->getVersion());
		$importSource = $schema->getConfiguration()['importSource'];
		$this->assertSame(['name' => ['type' => 'string'], 'email' => ['type' => 'string']], $importSource['baseline']);
		$this->assertSame(['version' => '2026-12-20', 'commit' => 'aaaaaaa'], $importSource['upstream']);
		$this->assertNotSame('then', $importSource['importedAt']);
		$this->assertSame(['at' => $importSource['importedAt'], 'upstreamVersion' => '2026-12-20', 'updateAvailable' => false], $importSource['lastCheck']);
		$this->assertCount(1, $this->saved);
	}//end testLocalAdditionsSurviveAndProvenanceIsRefreshed()

	/**
	 * A property the source dropped leaves the schema when the update is applied.
	 *
	 * @return void
	 */
	public function testARemovedPropertyLeavesOnApply(): void {
		$schema = $this->schema();
		$this->reimport(['email' => ['type' => 'string']])->answer($schema, ['apply' => true]);

		$this->assertSame(['local' => ['type' => 'string'], 'email' => ['type' => 'string']], $schema->getProperties());
	}//end testARemovedPropertyLeavesOnApply()

	/**
	 * A property left out at import stays out and is reported as excluded.
	 *
	 * @return void
	 */
	public function testAnExcludedPropertyStaysExcluded(): void {
		$schema = $this->schema(['include' => ['name']]);
		$fresh = ['name' => ['type' => 'string'], 'geometrie' => ['type' => 'object']];

		$preview = $this->reimport($fresh)->answer($schema, []);
		$this->assertSame(['geometrie'], $preview['body']['diff']['excluded']);

		$this->reimport($fresh)->answer($schema, ['apply' => true]);
		$this->assertArrayNotHasKey('geometrie', $schema->getProperties());
		$this->assertSame(['name'], $schema->getConfiguration()['importSource']['include']);
	}//end testAnExcludedPropertyStaysExcluded()

	/**
	 * A property the request adds is taken and joins the include list.
	 *
	 * @return void
	 */
	public function testAddPropertiesTakesAnExcludedProperty(): void {
		$schema = $this->schema(['include' => ['name']]);
		$this->reimport(['name' => ['type' => 'string'], 'geometrie' => ['type' => 'object']])->answer($schema, ['apply' => true, 'addProperties' => ['geometrie', 7]]);

		$this->assertSame(['type' => 'object'], $schema->getProperties()['geometrie']);
		$this->assertSame(['name', 'geometrie'], $schema->getConfiguration()['importSource']['include']);
	}//end testAddPropertiesTakesAnExcludedProperty()

	/**
	 * A locally changed property the source also changed is refused until confirmed, then applied.
	 *
	 * @return void
	 */
	public function testAConflictNeedsConfirmation(): void {
		$schema = $this->schema();
		$schema->setProperties(['name' => ['type' => 'string', 'maxLength' => 10]]);
		$fresh = ['name' => ['type' => 'string', 'maxLength' => 50]];

		$refused = $this->reimport($fresh)->answer($schema, ['apply' => true]);
		$this->assertSame(409, $refused['status']);
		$this->assertSame('conflicts_unresolved', $refused['body']['error']);
		$this->assertSame(['name'], $refused['body']['detail']['conflicts']);
		$this->assertSame([], $this->saved);

		$applied = $this->reimport($fresh)->answer($schema, ['apply' => true, 'resolvedConflicts' => ['name']]);
		$this->assertSame(200, $applied['status']);
		$this->assertSame(50, $schema->getProperties()['name']['maxLength']);
	}//end testAConflictNeedsConfirmation()

	/**
	 * Every conflict kept local: the update applies and the local values stay.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 *
	 * @return void
	 */
	public function testAllConflictsKeptLocalApply(): void {
		$schema = $this->schema();
		$schema->setProperties(['name' => ['type' => 'string', 'maxLength' => 10]]);

		$applied = $this->reimport(['name' => ['type' => 'string', 'maxLength' => 50]])->answer($schema, ['apply' => true, 'keptConflicts' => ['name']]);

		$this->assertSame(200, $applied['status']);
		$this->assertSame(10, $schema->getProperties()['name']['maxLength']);
	}//end testAllConflictsKeptLocalApply()

	/**
	 * One conflict taken from the source and one kept local apply together.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 *
	 * @return void
	 */
	public function testMixedTakeSourceAndKeepLocal(): void {
		$schema = $this->schema();
		$schema->setProperties(['name' => ['type' => 'string', 'maxLength' => 10], 'code' => ['type' => 'string', 'maxLength' => 3]]);
		$fresh = ['name' => ['type' => 'string', 'maxLength' => 50], 'code' => ['type' => 'string', 'maxLength' => 8]];

		$applied = $this->reimport($fresh)->answer($schema, ['apply' => true, 'resolvedConflicts' => ['name'], 'keptConflicts' => ['code']]);

		$this->assertSame(200, $applied['status']);
		$this->assertSame(50, $schema->getProperties()['name']['maxLength']);
		$this->assertSame(3, $schema->getProperties()['code']['maxLength']);
	}//end testMixedTakeSourceAndKeepLocal()

	/**
	 * A kept name that is no conflict of the update is refused with 422 and nothing is written.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 *
	 * @return void
	 */
	public function testAnUnknownConflictIsRefused(): void {
		$schema = $this->schema();
		$schema->setProperties(['name' => ['type' => 'string', 'maxLength' => 10]]);

		$refused = $this->reimport(['name' => ['type' => 'string', 'maxLength' => 50]])->answer($schema, ['apply' => true, 'keptConflicts' => ['name', 'nope']]);

		$this->assertSame(422, $refused['status']);
		$this->assertSame('unknown_conflict', $refused['body']['error']);
		$this->assertSame(['nope'], $refused['body']['detail']['unknown']);
		$this->assertSame([], $this->saved);
	}//end testAnUnknownConflictIsRefused()

	/**
	 * A name both taken from the source and kept local is refused with 422 conflicting_decision and nothing is written.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 *
	 * @return void
	 */
	public function testANameBothTakenAndKeptIsRefused(): void {
		$schema = $this->schema();
		$schema->setProperties(['name' => ['type' => 'string', 'maxLength' => 10]]);

		$refused = $this->reimport(['name' => ['type' => 'string', 'maxLength' => 50]])->answer(
			$schema,
			['apply' => true, 'resolvedConflicts' => ['name'], 'keptConflicts' => ['name']]
		);

		$this->assertSame(422, $refused['status']);
		$this->assertSame('conflicting_decision', $refused['body']['error']);
		$this->assertSame(['name'], $refused['body']['detail']['conflicting']);
		$this->assertSame([], $this->saved);
	}//end testANameBothTakenAndKeptIsRefused()

	/**
	 * A preview that names a property in both lists is not refused: nothing is applied.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 *
	 * @return void
	 */
	public function testAPreviewWithANameInBothListsIsAnswered(): void {
		$schema = $this->schema();
		$schema->setProperties(['name' => ['type' => 'string', 'maxLength' => 10]]);

		$preview = $this->reimport(['name' => ['type' => 'string', 'maxLength' => 50]])->answer(
			$schema,
			['resolvedConflicts' => ['name'], 'keptConflicts' => ['name']]
		);

		$this->assertSame(200, $preview['status']);
		$this->assertSame([], $this->saved);
	}//end testAPreviewWithANameInBothListsIsAnswered()

	/**
	 * A relink binds the schema to another reference: every current property stays, reference and baseline follow the new one.
	 *
	 * @return void
	 */
	public function testARelinkKeepsEveryPropertyAndRebuildsTheBaseline(): void {
		$schema = $this->schema(['reference' => 'INGESCHREVEN_PERSOON']);
		$schema->setProperties(['naam' => ['type' => 'string', 'maxLength' => 5], 'local' => ['type' => 'string']]);

		$answer = $this->reimport(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string']])->answer($schema, ['apply' => true, 'relink' => ' v3.0.0/Kern#Ingeschrevenpersoon ']);

		$this->assertSame(200, $answer['status']);
		$this->assertSame(['naam' => ['type' => 'string', 'maxLength' => 5], 'local' => ['type' => 'string']], $schema->getProperties());
		$importSource = $schema->getConfiguration()['importSource'];
		$this->assertSame('v3.0.0/Kern#Ingeschrevenpersoon', $importSource['reference']);
		$this->assertSame(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string']], $importSource['baseline']);
	}//end testARelinkKeepsEveryPropertyAndRebuildsTheBaseline()

	/**
	 * An unacknowledged breaking merge is refused with 409 breaking_change and nothing is written.
	 *
	 * @return void
	 */
	public function testABreakingMergeNeedsAcknowledgement(): void {
		$this->versioning->method('gateChange')->willThrowException(new BreakingSchemaChangeException([['property' => 'name']]));
		$this->notices->method('reach')->willReturn(['followers' => 2]);

		$answer = $this->reimport(['email' => ['type' => 'string']])->answer($this->schema(), ['apply' => true]);

		$this->assertSame(409, $answer['status']);
		$this->assertSame('breaking_change', $answer['body']['error']);
		$this->assertSame('breaking', $answer['body']['classification']);
		$this->assertSame([['property' => 'name']], $answer['body']['changes']);
		$this->assertSame(2, $answer['body']['followers']);
		$this->assertSame([], $this->saved);
	}//end testABreakingMergeNeedsAcknowledgement()

	/**
	 * An acknowledged breaking merge is written, logged and its notice queued with the text sent.
	 *
	 * @return void
	 */
	public function testAnAcknowledgedBreakingMergeQueuesTheNotice(): void {
		$versioning = $this->createMock(SchemaVersioningService::class);
		$versioning->method('classify')->willReturn(new SchemaChangeSet([['property' => 'name']], SchemaChangeSet::CLASS_BREAKING, 'major'));
		$versioning->method('nextVersion')->willReturn('2.0.0');
		$entry = new SchemaChangelog();
		$versioning->method('recordChange')->willReturn($entry);
		$this->versioning = $versioning;
		$this->notices->expects($this->once())->method('queue')->with($entry, 'Naam is weg.');

		$schema = $this->schema();
		$answer = $this->reimport(['email' => ['type' => 'string']])->answer($schema, ['apply' => true, 'acknowledgeBreaking' => true, 'changeNotice' => 'Naam is weg.']);

		$this->assertSame(200, $answer['status']);
		$this->assertSame('2.0.0', $schema->getVersion());
	}//end testAnAcknowledgedBreakingMergeQueuesTheNotice()

	/**
	 * A change notice that is not text is refused with 400 before anything is fetched or written.
	 *
	 * @return void
	 */
	public function testAnInvalidChangeNoticeIsRefused(): void {
		$answer = $this->reimport([])->answer($this->schema(), ['apply' => true, 'changeNotice' => ['x']]);

		$this->assertSame(400, $answer['status']);
		$this->assertSame('invalid_request', $answer['body']['error']);
		$this->assertSame([], $this->saved);
	}//end testAnInvalidChangeNoticeIsRefused()

	/**
	 * A provider the fetcher cannot reach answers in the fetch error model.
	 *
	 * @return void
	 */
	public function testAnUnreachableProviderAnswersItsError(): void {
		$check = $this->createMock(SourceUpdateCheck::class);
		$check->method('draftFor')->willThrowException(new SchemaFetchException(['errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'down']));
		$writer = $this->createMock(SourceReimportWriter::class);
		$writer->expects($this->never())->method('write');

		$answer = (new ReimportAnswer(new SourceReimport($check, $writer)))->answer($this->schema(), ['apply' => true]);

		$this->assertSame(502, $answer['status']);
		$this->assertSame('provider_unreachable', $answer['body']['error']);
	}//end testAnUnreachableProviderAnswersItsError()

	/**
	 * A reference the provider no longer has answers reference_not_found with the relink hint.
	 *
	 * @return void
	 */
	public function testAVanishedReferenceSuggestsARelink(): void {
		$check = $this->createMock(SourceUpdateCheck::class);
		$check->method('draftFor')->willThrowException(new SchemaImportException('No objecttype INGESCHREVEN_PERSOON.', 404));

		$answer = (new ReimportAnswer(new SourceReimport($check, $this->createMock(SourceReimportWriter::class))))->answer($this->schema(), []);

		$this->assertSame(404, $answer['status']);
		$this->assertSame('reference_not_found', $answer['body']['error']);
		$this->assertSame(['action' => 'relink', 'reason' => 'No objecttype INGESCHREVEN_PERSOON.'], $answer['body']['detail']);
	}//end testAVanishedReferenceSuggestsARelink()

	/**
	 * A schema imported through a dialect without a provider is left to the dialect path.
	 *
	 * @return void
	 */
	public function testADialectSchemaIsNotAnswered(): void {
		$schema = new Schema();
		$schema->setConfiguration(['importSource' => ['dialect' => 'ggm', 'reference' => 'X']]);

		$this->assertNull($this->reimport([])->forSchema($schema, ['apply' => true]));
		$this->assertSame(200, $this->reimport(['name' => ['type' => 'string']])->forSchema($this->schema(), [])['status']);
	}//end testADialectSchemaIsNotAnswered()

	/**
	 * A schema whose provider is gone is refused with 422 source_update_failed.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderIsRefused(): void {
		$answer = $this->reimport([])->answer($this->schema(['provider' => 'gone']), ['apply' => true]);

		$this->assertSame(422, $answer['status']);
		$this->assertSame('source_update_failed', $answer['body']['error']);
	}//end testAnUnknownProviderIsRefused()
}//end class
