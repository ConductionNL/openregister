<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for static helpers no test called by name:
 * PdfPayloadStripper::declaresPdfA3 (attribute and element forms of the XMP
 * part), OasExtendedTypes::referenceFor, ReferenceFilterDeclaration::
 * targetSchemaOf ($ref before schema, items followed down), FileSettingsHandler::
 * withCeiling (the ceiling read from the source, legacy keys dropped),
 * ErasureBucket::emptyCounts and PartyRoleSlots::slotEntriesOf.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use OCA\OpenRegister\Service\Oas\OasExtendedTypes;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlots;
use OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper::class)]
#[CoversClass(\OCA\OpenRegister\Service\Oas\OasExtendedTypes::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
final class DeclarationShapeHelpersTest extends TestCase {

	public function testPdfA3IsReadFromEitherXmpForm(): void {
		$declared = [
			'<rdf:Description pdfaid:part="3" pdfaid:conformance="B"/>',
			"<rdf:Description pdfaid:part='3'/>",
			'<rdf:Description pdfaid:part = " 3 "/>',
			'<pdfaid:part>3</pdfaid:part>',
			"<pdfaid:part>\n 3 \n</pdfaid:part>",
		];
		foreach ($declared as $bytes) {
			$this->assertTrue(PdfPayloadStripper::declaresPdfA3('%PDF-1.7 '.$bytes), $bytes);
		}

		$notDeclared = [
			'<rdf:Description pdfaid:part="2"/>',
			'<pdfaid:part>1</pdfaid:part>',
			'<rdf:Description pdfaid:part="33"/>',
			'<pdfaid:part>31</pdfaid:part>',
			'pdfaid:part 3',
			'',
		];
		foreach ($notDeclared as $bytes) {
			$this->assertFalse(PdfPayloadStripper::declaresPdfA3('%PDF-1.7 '.$bytes), $bytes);
		}
	}

	public function testReferenceForAnExtendedType(): void {
		$this->assertSame(
			['$ref' => '#/components/schemas/CalendarRange'],
			OasExtendedTypes::referenceFor(['type' => 'calendar-range'])
		);
		$this->assertSame(
			['$ref' => '#/components/schemas/ImageUrl', 'description' => 'Logo'],
			OasExtendedTypes::referenceFor(['type' => 'image-url', 'description' => 'Logo', 'format' => 'uri'])
		);
		$this->assertSame(
			['$ref' => '#/components/schemas/ImageUrl'],
			OasExtendedTypes::referenceFor(['type' => 'image-url', 'description' => ''])
		);
		$this->assertSame(
			['$ref' => '#/components/schemas/ImageUrl'],
			OasExtendedTypes::referenceFor(['type' => 'image-url', 'description' => ['nl' => 'Logo']])
		);
	}

	public function testReferenceForAnythingElseIsNull(): void {
		foreach ([null, 'calendar-range', [], ['type' => 'string'], ['type' => 'Image-Url'], ['type' => ['image-url']]] as $definition) {
			$this->assertNull(OasExtendedTypes::referenceFor($definition), var_export($definition, true));
		}
	}

	public function testTargetSchemaOfNamesTheReferencedSchema(): void {
		$this->assertSame('person', ReferenceFilterDeclaration::targetSchemaOf(['$ref' => 'person']));
		$this->assertSame('person', ReferenceFilterDeclaration::targetSchemaOf(['schema' => 'person']));
		$this->assertSame('ref', ReferenceFilterDeclaration::targetSchemaOf(['$ref' => 'ref', 'schema' => 'schema']));
		$this->assertSame('schema', ReferenceFilterDeclaration::targetSchemaOf(['$ref' => '', 'schema' => 'schema']));
		$this->assertSame('schema', ReferenceFilterDeclaration::targetSchemaOf(['$ref' => 12, 'schema' => 'schema']));
		$this->assertSame('item', ReferenceFilterDeclaration::targetSchemaOf(['type' => 'array', 'items' => ['$ref' => 'item']]));
		$this->assertSame('outer', ReferenceFilterDeclaration::targetSchemaOf(['schema' => 'outer', 'items' => ['$ref' => 'inner']]));
		$this->assertSame('deep', ReferenceFilterDeclaration::targetSchemaOf(['items' => ['items' => ['schema' => 'deep']]]));
	}

	public function testTargetSchemaOfWithoutANamedTargetIsNull(): void {
		foreach ([[], ['type' => 'string'], ['$ref' => ''], ['items' => 'person'], ['items' => []], ['items' => ['type' => 'object']]] as $config) {
			$this->assertNull(ReferenceFilterDeclaration::targetSchemaOf($config), var_export($config, true));
		}
	}

	public function testWithCeilingWritesTheSourcesCeilingAndDropsLegacyKeys(): void {
		$settings = [
			'textExtraction' => ['enabled' => true, 'maxBytes' => 5],
			'maxFileSizeMB' => 10,
			'maxFileSize' => 99,
			'extractionScope' => 'objects',
		];

		$result = FileSettingsHandler::withCeiling($settings, ['maxFileSizeMB' => 2]);

		$this->assertSame(['enabled' => true, 'maxBytes' => 2097152], $result['textExtraction']);
		$this->assertArrayNotHasKey('maxFileSizeMB', $result);
		$this->assertArrayNotHasKey('maxFileSize', $result);
		$this->assertSame('objects', $result['extractionScope']);
	}

	public function testWithCeilingPrefersMaxBytesAndFallsBackToTheDefault(): void {
		$this->assertSame(
			['maxBytes' => 700],
			FileSettingsHandler::withCeiling([], ['textExtraction' => ['maxBytes' => '700'], 'maxFileSizeMB' => 2])['textExtraction']
		);
		$this->assertSame(
			['maxBytes' => 104857600],
			FileSettingsHandler::withCeiling(['textExtraction' => 'broken'], ['maxFileSizeMB' => 0])['textExtraction']
		);
		$this->assertSame(
			['maxBytes' => 104857600],
			FileSettingsHandler::withCeiling([], ['textExtraction' => ['maxBytes' => -1], 'maxFileSizeMB' => '1.5'])['textExtraction']
		);
	}

	public function testEmptyCountsHasAZeroForEveryBucketAndKind(): void {
		$zero = ['objects' => 0, 'files' => 0, 'timelineEntries' => 0, 'partyRecords' => 0];
		$this->assertSame(
			['erasable' => $zero, 'pseudonymised' => $zero, 'protected' => $zero],
			ErasureBucket::emptyCounts()
		);
	}

	public function testSlotEntriesOfKeepsEntriesNamingARole(): void {
		$entries = [
			'a' => ['partyRole' => 'applicant', 'person' => 'p1'],
			'b' => ['partyRole' => '   '],
			'c' => ['partyRole' => 3],
			'd' => ['role' => 'applicant'],
			'e' => 'applicant',
			'f' => ['partyRole' => ' witness '],
		];

		$this->assertSame(
			[['partyRole' => 'applicant', 'person' => 'p1'], ['partyRole' => ' witness ']],
			PartyRoleSlots::slotEntriesOf($entries)
		);
		$this->assertSame([], PartyRoleSlots::slotEntriesOf(null));
		$this->assertSame([], PartyRoleSlots::slotEntriesOf('applicant'));
		$this->assertSame([], PartyRoleSlots::slotEntriesOf([]));
	}
}
