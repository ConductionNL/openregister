<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * EntityRecognitionHandler::detectInText, the public entry point for a bare text.
 *
 * It returns a list, filtered by the organisation's confidence threshold (0.5 when none is set).
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionPeople::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets::class)]
#[UsesClass(\OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeServiceClient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DetectedEntityStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DetectionMarker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OpenAnonymiserClient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PersonDetectionLookups::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PresidioDetector::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\RegexEntityDetector::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\RelationSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\RelationWriter::class)]
class EntityRecognitionDetectInTextTest extends TestCase {

	private const TEXT = 'Mail anna@example.nl of bel 0612345678.';

	public function testRegexFindsEveryEntityAsAListAtTheDefaultThreshold(): void {
		$found = $this->handler()->detectInText(self::TEXT, EntityRecognitionHandler::METHOD_REGEX);

		$this->assertTrue(array_is_list($found));
		$this->assertSame(
			[
				[
					'type'           => 'EMAIL',
					'value'          => 'anna@example.nl',
					'category'       => 'personal_data',
					'position_start' => 5,
					'position_end'   => 20,
					'confidence'     => 0.9,
				],
				[
					'type'           => 'PHONE',
					'value'          => '0612345678',
					'category'       => 'personal_data',
					'position_start' => 28,
					'position_end'   => 38,
					'confidence'     => 0.7,
				],
			],
			$found
		);
	}

	public function testTheOrganisationsThresholdDropsWeakerFindings(): void {
		$found = $this->handler($this->settings(0.8))->detectInText(self::TEXT, EntityRecognitionHandler::METHOD_REGEX);
		$this->assertSame(['EMAIL'], array_column($found, 'type'));
		$this->assertSame([], $this->handler($this->settings(0.95))->detectInText(self::TEXT, EntityRecognitionHandler::METHOD_REGEX));
	}

	public function testADroppedFirstFindingStillLeavesAList(): void {
		$found = $this->handler($this->settings(0.8))->detectInText('Bel 0612345678 of mail anna@example.nl.', EntityRecognitionHandler::METHOD_REGEX);

		$this->assertSame([0], array_keys($found));
		$this->assertSame('EMAIL', $found[0]['type']);
	}

	public function testTheDefaultThresholdIsAHalf(): void {
		$this->assertSame(0.5, RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD);
		$found = $this->handler($this->settings(0.7))->detectInText(self::TEXT, EntityRecognitionHandler::METHOD_REGEX);
		$this->assertSame(['EMAIL', 'PHONE'], array_column($found, 'type'));
	}

	public function testATextWithoutEntitiesFindsNothing(): void {
		$this->assertSame([], $this->handler()->detectInText('Niets bijzonders hier.', EntityRecognitionHandler::METHOD_REGEX));
	}

	/**
	 * Organisation redaction settings with the given threshold.
	 *
	 * @param float $threshold The confidence threshold.
	 *
	 * @return RedactionSettingsInterface
	 */
	private function settings(float $threshold): RedactionSettingsInterface {
		$settings = $this->createMock(RedactionSettingsInterface::class);
		$settings->method('confidenceThreshold')->willReturn($threshold);
		return $settings;
	}

	/**
	 * A handler without organisation settings.
	 *
	 * @param RedactionSettingsInterface|null $fileSettings Optional redaction settings.
	 *
	 * @return EntityRecognitionHandler
	 */
	private function handler(?RedactionSettingsInterface $fileSettings = null): EntityRecognitionHandler {
		return new EntityRecognitionHandler(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->createMock(ChunkMapper::class),
				entityMapper: $this->createMock(GdprEntityMapper::class),
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				db: $this->createMock(IDBConnection::class)
			),
			backends: new EntityRecognitionBackends(
				settingsService: $this->createMock(SettingsService::class),
				anonymiser: $this->createMock(AnonymisationBackendService::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			rules: new EntityRecognitionRules(fileSettings: $fileSettings)
		);
	}
}
