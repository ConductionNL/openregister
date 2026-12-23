<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: HistoryRedactionRun::withheld,
 * CaseTransitionCause::auditFor (an authorised audit row stamped with the
 * cause), ReindexProgress (failures listed up to the cap, truncation
 * flagged), ImportedSchemaUpdate (version defaults), FormUploadClaim
 * (a record names the claim only on form, property and draft, strictly)
 * and ImportedSchema::toSchemaArray.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Audit\HistoryRedactionRun;
use OCA\OpenRegister\Service\Case\CaseStateChange;
use OCA\OpenRegister\Service\Case\CaseTransitionCause;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaUpdate;
use OCA\OpenRegister\Service\Form\FormUploadClaim;
use OCA\OpenRegister\Service\Operations\ReindexProgress;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Audit\HistoryRedactionRun
 * @covers \OCA\OpenRegister\Service\Case\CaseTransitionCause
 * @covers \OCA\OpenRegister\Service\Operations\ReindexProgress
 * @covers \OCA\OpenRegister\Service\Configuration\ImportedSchemaUpdate
 * @covers \OCA\OpenRegister\Service\Form\FormUploadClaim
 * @covers \OCA\OpenRegister\Service\SchemaImport\ImportedSchema
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading
 * @uses \OCA\OpenRegister\Db\CaseItem
 * @uses \OCA\OpenRegister\Db\CaseItemAudit
 * @uses \OCA\OpenRegister\Service\Case\CaseStateChange
 */
final class ProgressClaimAndImportObjectsTest extends TestCase {

	public function testWithheldIsHiddenThenMasked(): void {
		$run = new HistoryRedactionRun(new Schema(), ['bsn'], ['email', 'phone']);

		$this->assertSame(['bsn', 'email', 'phone'], $run->withheld());
		$this->assertSame([], (new HistoryRedactionRun(new Schema(), [], []))->withheld());
	}

	public function testATransitionAuditIsStampedAndAuthorised(): void {
		$item = new CaseItem();
		$item->setId(12);
		$cause = new CaseTransitionCause('sentry', 's-1', 'jan', 'deadline passed');

		$audit = $cause->auditFor($item, new CaseStateChange('active', 'completed'));
		$this->assertSame(
			[12, 'active', 'completed', 'sentry', 's-1', 'jan', 'deadline passed', true],
			[
				$audit->getCaseItemId(),
				$audit->getFromState(),
				$audit->getToState(),
				$audit->getCause(),
				$audit->getCauseRef(),
				$audit->getActor(),
				$audit->getReason(),
				$audit->getAuthorized(),
			]
		);

		$bare = (new CaseTransitionCause('manual', null, null, null))->auditFor(new CaseItem(), new CaseStateChange('a', 'b'));
		$this->assertSame([0, null, null, null], [$bare->getCaseItemId(), $bare->getCauseRef(), $bare->getActor(), $bare->getReason()]);
	}

	public function testReindexProgressCountsSuccessesAndFailures(): void {
		$progress = new ReindexProgress(3);
		$progress->succeeded();
		$progress->failedOn('u-2', 'invalid');

		$this->assertSame(2, $progress->processed());
		$this->assertSame(
			['total' => 3, 'processed' => 2, 'failed' => 1, 'failures' => [['id' => 'u-2', 'reason' => 'invalid']], 'failuresTruncated' => false],
			$progress->toArray()
		);
	}

	public function testFailuresAreListedUpToTheCap(): void {
		$progress = new ReindexProgress(600);
		for ($i = 0; $i < ReindexProgress::MAX_LISTED_FAILURES; $i++) {
			$progress->failedOn('u-'.$i, 'x');
		}

		$this->assertFalse($progress->toArray()['failuresTruncated']);
		$progress->failedOn('u-last', 'x');

		$result = $progress->toArray();
		$this->assertSame(501, $result['failed']);
		$this->assertSame(501, $result['processed']);
		$this->assertCount(500, $result['failures']);
		$this->assertSame('u-499', $result['failures'][499]['id']);
		$this->assertTrue($result['failuresTruncated']);
	}

	public function testImportedVersionsDefaultToZero(): void {
		$schema = new Schema();
		$update = new ImportedSchemaUpdate([], $schema);
		$this->assertSame('0.0.0', $update->incomingVersion());
		$this->assertSame('0.0.0', $update->existingVersion());

		$schema->setVersion('1.2.0');
		$update = new ImportedSchemaUpdate(['version' => '2.0.0'], $schema);
		$this->assertSame('2.0.0', $update->incomingVersion());
		$this->assertSame('1.2.0', $update->existingVersion());
	}

	public function testAClaimIsNamedOnlyByItsFormPropertyAndDraft(): void {
		$claim = new FormUploadClaim('f-1', 'bijlage', 'd-1');

		$this->assertTrue($claim->isNamedBy(['formId' => 'f-1', 'property' => 'bijlage', 'draftId' => 'd-1', 'extra' => 1]));
		$this->assertFalse($claim->isNamedBy(['formId' => 'f-2', 'property' => 'bijlage', 'draftId' => 'd-1']));
		$this->assertFalse($claim->isNamedBy(['formId' => 'f-1', 'property' => 'foto', 'draftId' => 'd-1']));
		$this->assertFalse($claim->isNamedBy(['formId' => 'f-1', 'property' => 'bijlage', 'draftId' => 'd-2']));
		$this->assertFalse($claim->isNamedBy(['formId' => 'f-1', 'property' => 'bijlage']));

		$noDraft = new FormUploadClaim('f-1', 'bijlage', null);
		$this->assertTrue($noDraft->isNamedBy(['formId' => 'f-1', 'property' => 'bijlage']));
		$this->assertFalse($noDraft->isNamedBy(['formId' => 'f-1', 'property' => 'bijlage', 'draftId' => '']));
	}

	public function testAnImportedSchemaBecomesASchemaArray(): void {
		$schema = new ImportedSchema([
			'heading' => new ImportedSchemaHeading('Zaak', 'Een zaak'),
			'definition' => new ImportedSchemaDefinition(['title' => ['type' => 'string']], ['@context' => 'https://schema.org']),
			'importSource' => ['type' => 'url', 'url' => 'https://example.org/zaak.json'],
			'unknownRequested' => ['missing-prop'],
		]);

		$this->assertSame(['missing-prop'], $schema->unknownRequested());
		$this->assertSame(
			[
				'title' => 'Zaak',
				'description' => 'Een zaak',
				'properties' => ['title' => ['type' => 'string']],
				'configuration' => [
					'keep' => 1,
					'jsonld' => ['@context' => 'https://schema.org'],
					'importSource' => ['type' => 'url', 'url' => 'https://example.org/zaak.json'],
				],
			],
			$schema->toSchemaArray(['keep' => 1])
		);
	}

	public function testWithoutJsonLdNoJsonLdKeyIsAdded(): void {
		$schema = new ImportedSchema(['heading' => new ImportedSchemaHeading('A', ''), 'definition' => new ImportedSchemaDefinition([], []), 'importSource' => ['type' => 'file']]);

		$this->assertSame([], $schema->unknownRequested());
		$this->assertSame(['importSource' => ['type' => 'file']], $schema->toSchemaArray()['configuration']);
	}
}
