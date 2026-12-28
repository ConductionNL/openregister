<?php

/**
 * FileSettingsParts: the parts of the file settings with their own rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use LogicException;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use OCA\OpenRegister\Service\Settings\FileSettingsParts;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Settings\FileSettingsParts
 */
final class FileSettingsPartsTest extends TestCase {

	/**
	 * The default ceiling is the extraction ceiling's own default.
	 *
	 * @return void
	 */
	public function testTheDefaultCeilingIsTheExtractionDefault(): void {
		$this->assertSame(ExtractionCeiling::DEFAULT_BYTES, FileSettingsParts::DEFAULT_CEILING_BYTES);
	}//end testTheDefaultCeilingIsTheExtractionDefault()

	/**
	 * The given rules come back; none at all is refused.
	 *
	 * @return void
	 */
	public function testRequiredRulesReturnsTheRulesAndRefusesNone(): void {
		$rules = $this->createMock(FileSettingRulesInterface::class);
		$this->assertSame($rules, (new FileSettingsParts())->requiredRules(rules: $rules));

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('FileSettingsHandler needs the file setting rules (FileSettingRulesInterface).');
		(new FileSettingsParts())->requiredRules(rules: null);
	}//end testRequiredRulesReturnsTheRulesAndRefusesNone()

	/**
	 * A legacy megabyte ceiling is read as bytes and the legacy keys are dropped.
	 *
	 * @return void
	 */
	public function testWithCeilingReadsLegacyMegabytesAndDropsTheLegacyKeys(): void {
		$settings = ['maxFileSizeMB' => 2, 'maxFileSize' => 9, 'textExtraction' => 'broken', 'other' => 'kept'];

		$result = (new FileSettingsParts())->withCeiling(fileSettings: $settings, source: $settings);

		$this->assertSame(['textExtraction' => ['maxBytes' => 2 * 1024 * 1024], 'other' => 'kept'], $result);
	}//end testWithCeilingReadsLegacyMegabytesAndDropsTheLegacyKeys()

	/**
	 * The ceiling is read from the source, and other text extraction keys stay.
	 *
	 * @return void
	 */
	public function testWithCeilingTakesTheSourceCeilingAndKeepsOtherKeys(): void {
		$settings = ['textExtraction' => ['maxBytes' => 5, 'mode' => 'x']];

		$result = (new FileSettingsParts())->withCeiling(fileSettings: $settings, source: ['textExtraction' => ['maxBytes' => 700]]);

		$this->assertSame(['textExtraction' => ['maxBytes' => 700, 'mode' => 'x']], $result);
	}//end testWithCeilingTakesTheSourceCeilingAndKeepsOtherKeys()

	/**
	 * Nothing stored reads as the upload defaults, and a save stores what it sends.
	 *
	 * @return void
	 */
	public function testUploadReadsDefaultsAndStoresTheSubmittedPartSize(): void {
		$parts = new FileSettingsParts();

		$readable = $parts->readableUpload(stored: null);
		$this->assertArrayHasKey('partSizeBytes', $readable);
		$this->assertArrayHasKey('sessionTtl', $readable);

		$stored = $parts->uploadToStore(fileData: ['upload' => ['partSizeBytes' => 8 * 1024 * 1024]], stored: []);
		$this->assertSame(8 * 1024 * 1024, $stored['partSizeBytes']);
	}//end testUploadReadsDefaultsAndStoresTheSubmittedPartSize()

	/**
	 * A save without the review key keeps the stored declaration, or null when it is not a list.
	 *
	 * @return void
	 */
	public function testWithReviewDefaultKeepsTheStoredDeclaration(): void {
		$parts = new FileSettingsParts();

		$kept = $parts->withReviewDefault(
			fileConfig: ['a' => 1],
			fileData: [],
			stored: ['anonymisationReview' => ['owner' => 'x']],
			container: null
		);
		$this->assertSame(['a' => 1, 'anonymisationReview' => ['owner' => 'x']], $kept);

		$none = $parts->withReviewDefault(fileConfig: [], fileData: [], stored: ['anonymisationReview' => 'odd'], container: null);
		$this->assertSame(['anonymisationReview' => null], $none);
	}//end testWithReviewDefaultKeepsTheStoredDeclaration()

	/**
	 * A submitted declaration is normalised by the review policy; an explicit null clears it.
	 *
	 * @return void
	 */
	public function testWithReviewDefaultNormalisesASubmittedDeclaration(): void {
		$policy = $this->createMock(ReviewPolicySettingsInterface::class);
		$policy->expects($this->once())->method('normalise')->with(['owner' => 'raw'])->willReturn(['owner' => 'clean']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ReviewPolicySettingsInterface::class)->willReturn($policy);
		$parts = new FileSettingsParts();

		$result = $parts->withReviewDefault(
			fileConfig: [],
			fileData: ['anonymisationReview' => ['owner' => 'raw']],
			stored: ['anonymisationReview' => ['owner' => 'old']],
			container: $container
		);
		$this->assertSame(['anonymisationReview' => ['owner' => 'clean']], $result);

		$cleared = $parts->withReviewDefault(
			fileConfig: [],
			fileData: ['anonymisationReview' => null],
			stored: ['anonymisationReview' => ['owner' => 'old']],
			container: null
		);
		$this->assertSame(['anonymisationReview' => null], $cleared);
	}//end testWithReviewDefaultNormalisesASubmittedDeclaration()

	/**
	 * A refused value is a refusal; a storage failure is not.
	 *
	 * @return void
	 */
	public function testIsUpdateRefusalTellsARefusalFromAFailure(): void {
		$parts   = new FileSettingsParts();
		$refusal = (new \ReflectionClass(UnknownPatternSetException::class))->newInstanceWithoutConstructor();

		$this->assertTrue($parts->isUpdateRefusal(exception: $refusal));
		$this->assertFalse($parts->isUpdateRefusal(exception: new RuntimeException('disk full')));
	}//end testIsUpdateRefusalTellsARefusalFromAFailure()

	/**
	 * The retention reads as the normaliser reads it.
	 *
	 * @return void
	 */
	public function testNormaliseRetentionKeepsAValidDuration(): void {
		$this->assertSame('P90D', (new FileSettingsParts())->normaliseRetention(value: 'P90D'));
	}//end testNormaliseRetentionKeepsAValidDuration()

	/**
	 * A batch size reads between 1 and 500, whatever was submitted or stored.
	 *
	 * @return void
	 */
	public function testBoundedBatchSizeStaysBetweenOneAndFiveHundred(): void {
		$parts = new FileSettingsParts();

		$this->assertSame(25, $parts->boundedBatchSize(batchSize: 25));
		$this->assertSame(1, $parts->boundedBatchSize(batchSize: 0));
		$this->assertSame(1, $parts->boundedBatchSize(batchSize: -3));
		$this->assertSame(500, $parts->boundedBatchSize(batchSize: 9000));
		$this->assertSame(40, $parts->boundedBatchSize(batchSize: '40'));
	}//end testBoundedBatchSizeStaysBetweenOneAndFiveHundred()
}//end class
