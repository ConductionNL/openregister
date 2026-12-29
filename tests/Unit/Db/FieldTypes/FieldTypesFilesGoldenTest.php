<?php

/**
 * Every *FieldTypes map read from its JSON file is the map its class held as a constant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\FieldTypes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FieldTypes;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * The maps moved out of PHP constants into JSON files. The golden is md5(serialize(map)) taken from
 * each constant before the move, so a changed type, a missing field or a changed field order fails here:
 * the order is the order the entity registers its columns in.
 */
final class FieldTypesFilesGoldenTest extends TestCase {

	/**
	 * Class (under OCA\OpenRegister) => md5 of the serialised constant before the move.
	 *
	 * @var array<string, string>
	 */
	private const GOLDEN = [
		'Db\\AccessLink\\AccessLinkFieldTypes' => '063960848d7177f8722395873bb85fbe',
		'Db\\Application\\ApplicationFieldTypes' => 'f133a55a4ff495e35000b766b73cb7d0',
		'Db\\AuditTrail\\AuditTrailFieldTypes' => '0f67a4634dbdb812bc1d695ce2d39078', // Since the historic import added occurredAt.
		'Db\\BulkJob\\BulkJobFieldTypes' => '3915c56ba1aa927ebc594130006a338e',
		'Db\\CaseItem\\CaseItemFieldTypes' => '6869150d71fb0164ea052457172445ab',
		'Db\\Configuration\\ConfigurationFieldTypes' => '796d0088beee605829f0c912b39490a8',
		'Db\\ContactLink\\ContactLinkFieldTypes' => '46456bd4aaea52985fde86bf635f349e',
		'Db\\ContentReport\\ContentReportFieldTypes' => '5e99bd673c99a48dc81d4962dd478d9b',
		'Db\\EmailLink\\EmailLinkFieldTypes' => 'a5a72eea15efacd8d839c7923ba51410',
		'Db\\EndpointLog\\EndpointLogFieldTypes' => 'baa02a749b831816cca7d7e93ce41d35',
		'Db\\Endpoint\\EndpointFieldTypes' => 'c74e1a500297f3b3f174b3933476ded3',
		'Db\\EntityRelation\\EntityRelationFieldTypes' => '5dd914e8ccaef18baf481738b353ca97',
		'Db\\ErasurePreview\\ErasurePreviewFieldTypes' => 'f69e85c56efa4dac9bc9f416b37b139a',
		'Db\\ExportProfile\\ExportProfileFieldTypes' => '747d6675fc1f4ac294430dff801be100',
		'Db\\ExportRun\\ExportRunFieldTypes' => '837f082730e4059b1c7f810c9c4a4161',
		'Db\\FederatedShare\\FederatedShareFieldTypes' => 'b80c50f91c01bd9ab8fc865dec5839e6',
		'Db\\FlowRun\\FlowRunFieldTypes' => '0e4705d626b8d8b054297838ad7d1b2b',
		'Db\\FlowTimer\\FlowTimerFieldTypes' => '3b28da823112a4068c50802b2072c53c',
		'Db\\FlowVersion\\FlowVersionFieldTypes' => 'cce59f8b6fbce41eab336e7134854231',
		'Db\\Flow\\FlowFieldTypes' => 'cf0741c4782283c4c19f805ca655ca78',
		'Db\\HandoffQueueEntry\\HandoffQueueEntryFieldTypes' => 'be26bb50d879de9fb5404a6ca9b546cf',
		'Db\\JobRun\\JobRunFieldTypes' => '94f4ccb0155d86e2441576e892db9b72',
		'Db\\Mapping\\MappingFieldTypes' => '1d2e4a614d3bc97f97800c1647fee362',
		'Db\\ObjectEntity\\ObjectEntityFieldTypes' => '32a9a39ff4ac3fcc680af6d23a15d20a',
		'Db\\ObjectRelation\\ObjectRelationFieldTypes' => '5e7537c1fc1b52a61c94063218846e60',
		'Db\\Organisation\\OrganisationFieldTypes' => '5434eaeedc3f68a9df84abb5dc2f1b10',
		'Db\\ProcessingLogEntry\\ProcessingLogEntryFieldTypes' => '709ad729f25910b85c3e2c74b5132c2c',
		'Db\\ProcessingPurpose\\ProcessingPurposeFieldTypes' => 'fe387c97c18e6cf326202dea0e98e274',
		'Db\\Register\\RegisterFieldTypes' => '3756f729e5e4f6d07a7e9d55d50ff14d',
		'Db\\SchemaRun\\SchemaRunFieldTypes' => '39d94c7e2ed66d92a10010fe8bbb1dfb',
		'Db\\Schema\\SchemaFieldTypes' => 'd1c7c018b04398b6431f99ea059be33c',
		'Db\\SearchTrail\\SearchTrailFieldTypes' => '5940f5681aa7c912dd90747e4eab6ba4',
		'Db\\Source\\SourceFieldTypes' => 'b2df07a2c80b88dd008efb202c8f9d4a',
		'Db\\SubjectExport\\SubjectExportFieldTypes' => 'eb784ff6145ed0a5852330563b96d8a1',
		'Db\\TaskSequence\\TaskSequenceFieldTypes' => '4e54fa241d515a7045ec14a1cb67f8e7',
		'Db\\Task\\TaskFieldTypes' => 'b39f26863524de09fd349e4a49af6fa7',
		'Db\\Verwerkingsactiviteit\\VerwerkingsactiviteitFieldTypes' => '85ac714dd3a372a39bd6d6ff85c1dc86',
		'Db\\WebhookLog\\WebhookLogFieldTypes' => 'ca475b597b181e7f7d796f03a3db50e4',
		'Db\\Webhook\\WebhookFieldTypes' => '28bc0d2e384dc807cb71c8e674c18556',
		'Files\\Db\\Chunk\\ChunkFieldTypes' => 'b490458aae8b4d5f35c6d8cf6989561e',
	];

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function maps(): array {
		$cases = [];
		foreach (self::GOLDEN as $class => $hash) {
			$cases[$class] = ['OCA\\OpenRegister\\' . $class, $hash];
		}

		return $cases;
	}//end maps()

	/**
	 * @param string $class The *FieldTypes class.
	 * @param string $hash  The golden hash of its map.
	 *
	 * @return void
	 */
	#[DataProvider('maps')]
	public function testTheMapIsTheConstantItReplaced(string $class, string $hash): void {
		$this->assertSame($hash, md5(serialize($class::types())), $class . ' no longer reads the map it held as a constant');
	}//end testTheMapIsTheConstantItReplaced()

	/**
	 * Every *FieldTypes class under lib/ is in the golden, so a new one cannot skip it.
	 *
	 * @return void
	 */
	public function testEveryFieldTypesClassIsCovered(): void {
		$root  = dirname(__DIR__, 4) . '/lib';
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (str_ends_with($file->getFilename(), 'FieldTypes.php') === true) {
				$found[] = str_replace('/', '\\', substr($file->getPathname(), strlen($root) + 1, -4));
			}
		}

		sort($found);
		$this->assertSame(array_keys(self::GOLDEN), $found);
	}//end testEveryFieldTypesClassIsCovered()
}//end class
