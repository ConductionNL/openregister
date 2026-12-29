<?php

/**
 * The redaction profile a run is under shapes its output and is recorded:
 * a `mask` profile's forms (`IBAN: last4`) mask over the instance's own, and
 * the log row names the profile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\MaskForm;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler
 * @covers \OCA\OpenRegister\Files\Service\File\MaskForm
 * @covers \OCA\OpenRegister\Files\Db\AnonymisationLog
 * @uses \OCA\OpenRegister\Service\Anonymisation\PipelineSteps
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore
 * @uses \OCA\OpenRegister\Service\Settings\FileSettingsHandler
 * @uses \OCA\OpenRegister\Service\Settings\ReviewDefaultSetting
 * @uses \OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore
 * @uses \OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm
 * @uses \OCA\OpenRegister\Db\TypedFieldsJson
 * @uses \OCA\OpenRegister\Db\TypedFieldsJsonTrait
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentRedactionServices
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentReplacement
 * @uses \OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator
 * @uses \OCA\OpenRegister\Files\Service\File\PlaceholderLookup
 * @uses \OCA\OpenRegister\Files\Service\File\PlaceholderText
 * @uses \OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest
 * @uses \OCA\OpenRegister\Files\Service\FileSettingRules
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class AnonymiseWithProfileTest extends TestCase {

	/**
	 * The sentence the fixture carries.
	 *
	 * @var string
	 */
	private const SENTENCE = 'Brief aan Maria Bakker over rekening NL91ABNA0417164300.';

	/**
	 * Output written per name.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Log rows inserted.
	 *
	 * @var array<int, AnonymisationLog>
	 */
	private array $logged = [];

	/**
	 * Temp files to remove.
	 *
	 * @var array<int, string>
	 */
	private array $tempPaths = [];

	protected function tearDown(): void {
		foreach ($this->tempPaths as $path) {
			if (file_exists($path) === true) {
				unlink($path);
			}
		}

		parent::tearDown();
	}//end tearDown()

	private function handler(array $instanceMaskForms = []): DocumentProcessingHandler {
		$mapper = $this->createMock(EntityRelationRedactionReadsInterface::class);
		$mapper->method('findSkippedEntityValuesForFile')->willReturn([]);
		$mapper->method('findEntityIdsByValueForFile')->willReturn(
			['Maria Bakker' => ['id' => 501, 'type' => 'PERSON'], 'NL91ABNA0417164300' => ['id' => 502, 'type' => 'IBAN']]
		);
		$mapper->method('findEntitiesForAnonymization')->willReturn([]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => ['PERSON' => 'PERSOON'][$text] ?? $text);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn((string) json_encode(['anonymisation' => ['maskForms' => $instanceMaskForms]]));

		$sanitizer = $this->createMock(OfficeDocumentSanitizer::class);
		$sanitizer->method('isSanitizable')->willReturn(false);

		$logs = $this->createMock(AnonymisationLogMapper::class);
		$logs->method('insert')->willReturnCallback(
			function (AnonymisationLog $entity): AnonymisationLog {
				$this->logged[] = $entity;
				return $entity;
			}
		);

		return new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->createMock(IRootFolder::class),
				userSession: $this->createMock(IUserSession::class),
				l10n: $l10n
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class), reads: $mapper,
				sanitizer: $sanitizer,
				records: new DocumentRedactionRecords(
					anonymisationLogs: $logs
				),
				formats: new DocumentRedactionFormats(
					fileSettings: new FileSettingsHandler($appConfig, rules: new FileSettingRules())
				)
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	private function node(): File {
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(false);
		$parent->method('newFile')->willReturnCallback(
			function (string $path, $content = null): File {
				$bytes = (string) $content;
				if (is_resource($content) === true) {
					$bytes = (string) stream_get_contents($content);
				}

				$this->written[$path] = $bytes;
				$out = $this->createMock(File::class);
				$out->method('getPath')->willReturn('/files/'.$path);
				$out->method('getName')->willReturn($path);
				return $out;
			}
		);

		$path = (string) tempnam(sys_get_temp_dir(), 'or-profile-');
		file_put_contents($path, self::SENTENCE);
		$this->tempPaths[] = $path;

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(42);
		$node->method('getName')->willReturn('brief.txt');
		$node->method('getPath')->willReturn('/files/brief.txt');
		$node->method('getMimeType')->willReturn('text/plain');
		$node->method('getContent')->willReturn(self::SENTENCE);
		$node->method('fopen')->willReturnCallback(static fn () => fopen($path, 'r'));
		$node->method('getParent')->willReturn($parent);

		return $node;
	}

	private function anonymiseWith(DocumentProcessingHandler $handler, ?array $profile, ?array $maskForms): string {
		$handler->anonymize(
			request: new DocumentAnonymisationRequest(
				node: $this->node(),
				entities: [
					['text' => 'Maria Bakker', 'entityType' => 'PERSON', 'key' => 'p1'],
					['text' => 'NL91ABNA0417164300', 'entityType' => 'IBAN', 'key' => 'i1'],
				],
				options: new DocumentAnonymisationOptions(profile: $profile, maskForms: $maskForms)
			)
		);

		return $this->written['brief_anonymized.txt'];
	}

	public function testTheBoundProfileShapesTheOutput(): void {
		$profile = ['slug' => 'finance', 'name' => 'Finance', 'chosenBy' => 'documentType', 'method' => 'mask'];

		$output = $this->anonymiseWith($this->handler(), $profile, ['IBAN' => 'last4']);

		$this->assertSame('Brief aan [PERSOON: 1] over rekening **************4300.', $output);
		$this->assertCount(1, $this->logged);
		$this->assertSame($profile, $this->logged[0]->getProfileArray(), 'the log row names the profile');
		$this->assertSame($profile, $this->logged[0]->jsonSerialize()['profile']);
	}

	public function testTheProfileMaskIsOverTheInstanceOwn(): void {
		$output = $this->anonymiseWith($this->handler(['IBAN' => ['form' => 'first', 'n' => 2]]), null, ['IBAN' => 'last4']);

		$this->assertStringContainsString('**************4300', $output);
	}

	public function testWithoutAProfileTheRunIsAsBefore(): void {
		$output = $this->anonymiseWith($this->handler(), null, null);

		$this->assertSame('Brief aan [PERSOON: 1] over rekening [IBAN: 2].', $output);
		$this->assertNull($this->logged[0]->getProfileArray());
	}

	public function testProfileShorthandBecomesTheSettingShape(): void {
		$this->assertSame(
			[
				'IBAN' => ['form' => 'last', 'n' => 4],
				'EMAIL' => ['form' => 'email-local'],
				'PHONE' => ['form' => 'first', 'n' => 3],
			],
			MaskForm::fromProfile(['iban' => 'last4', 'EMAIL' => 'email-local', 'PHONE' => ['form' => 'first', 'n' => 3], 'DATE' => 'squash', '' => 'last2'])
		);
	}
}
