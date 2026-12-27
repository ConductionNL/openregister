<?php

/**
 * PresidioDetectorTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeCall;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEntityMapping;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeServiceClient;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Files\Service\TextExtraction\PresidioDetector;
use OCA\OpenRegister\Files\Service\TextExtraction\RegexEntityDetector;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the Presidio detection that EntityRecognitionHandler hands to PresidioDetector.
 */
class PresidioDetectorTest extends TestCase {

	/**
	 * The settings the detector reads.
	 *
	 * @var FileSettingsReaderInterface&MockObject
	 */
	private FileSettingsReaderInterface $settings;

	/**
	 * The client the detector posts through.
	 *
	 * @var AnalyzeServiceClient&MockObject
	 */
	private AnalyzeServiceClient $client;

	/**
	 * Build the detector over mocked settings and client.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(FileSettingsReaderInterface::class);
		$this->client   = $this->createMock(AnalyzeServiceClient::class);
	}//end setUp()

	/**
	 * Build the detector under test.
	 *
	 * @return PresidioDetector
	 */
	private function detector(): PresidioDetector {
		return new PresidioDetector(
			backends: new EntityRecognitionBackends(settingsService: $this->settings, anonymiser: $this->createMock(AnonymisationInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
			client: $this->client,
			mapping: new AnalyzeEntityMapping(),
			regex: new RegexEntityDetector()
		);
	}//end detector()

	/**
	 * Types of the entities a detection found.
	 *
	 * @param array $entities The entities.
	 *
	 * @return array<int, string>
	 */
	private function typesOf(array $entities): array {
		return array_values(array_map(fn ($entity) => $entity['type'], $entities));
	}//end typesOf()

	/**
	 * Without an endpoint the regex patterns answer and Presidio is never called.
	 *
	 * @return void
	 */
	public function testNoEndpointFallsBackToRegex(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['presidioApiEndpoint' => '  ']);
		$this->client->expects($this->never())->method('post');

		$result = $this->detector()->detect(query: new EntityDetectionQuery('Mail jan@example.nl', null, 0.5));

		$this->assertContains('EMAIL', $this->typesOf($result));
	}//end testNoEndpointFallsBackToRegex()

	/**
	 * A failed post (null) falls back to the regex patterns, and the endpoint loses its trailing slash.
	 *
	 * @return void
	 */
	public function testFailedPostFallsBackToRegexOnTheAnalyzeUrl(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['presidioApiEndpoint' => 'http://presidio.test/']);
		$this->client->expects($this->once())->method('post')
			->with($this->callback(fn (AnalyzeCall $call) => $call->url === 'http://presidio.test/analyze'))
			->willReturn(null);

		$result = $this->detector()->detect(query: new EntityDetectionQuery('Mail jan@example.nl', null, 0.5));

		$this->assertContains('EMAIL', $this->typesOf($result));
	}//end testFailedPostFallsBackToRegexOnTheAnalyzeUrl()

	/**
	 * Presidio's answer is mapped to our entities, dropping what is under the threshold.
	 *
	 * @return void
	 */
	public function testPresidioResultsAreMappedAndFilteredByConfidence(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['presidioApiEndpoint' => 'http://presidio.test']);
		$this->client->method('post')->willReturn(
			[
				['entity_type' => 'EMAIL_ADDRESS', 'start' => 5, 'end' => 19, 'score' => 0.95],
				['entity_type' => 'EMAIL_ADDRESS', 'start' => 0, 'end' => 4, 'score' => 0.1],
			]
		);

		$result = array_values($this->detector()->detect(query: new EntityDetectionQuery('Mail jan@example.nl', null, 0.5)));

		$this->assertCount(1, $result);
		$this->assertSame('jan@example.nl', $result[0]['value']);
		$this->assertSame(0.95, $result[0]['confidence']);
	}//end testPresidioResultsAreMappedAndFilteredByConfidence()

}//end class
