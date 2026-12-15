<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SetupController;
use OCA\OpenRegister\Controller\Support\SetupControllerServices;
use OCA\OpenRegister\Controller\Support\SetupStatusReader;
use OCA\OpenRegister\Service\DemoDataServiceInterface;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

class SetupStatusReaderTest extends TestCase {
	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function answers(): array {
		return [
			'nothing answered'   => ['', '', false],
			'declined'           => ['dismissed', '', true],
			'picked, not loaded' => ['', 'gemeente', true],
			'loaded'             => ['installed', 'gemeente', true],
		];
	}

	#[DataProvider('answers')]
	public function testTheDemoStepIsDoneOnceAnswered(string $decided, string $picked, bool $done): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap([
			['openregister', SetupStatusReader::DEMO_DECIDED_KEY, '', false, $decided],
			['openregister', SetupStatusReader::DATASET_KEY, '', false, $picked],
		]);
		$demo = $this->createMock(DemoDataServiceInterface::class);
		$demo->method('listChoices')->willReturn([]);

		$status = (new SetupStatusReader($appConfig, $demo))->read();

		$this->assertSame($done, $status['steps']['demo-data']['done']);
		$this->assertTrue($status['completed']);
		$this->assertSame(SetupStatusReader::SETUP_VERSION, $status['version']);
		$this->assertSame(['welcome', 'demo-data', 'example-sets', 'done'], array_keys($status['steps']));
	}

	/**
	 * The page and the endpoint must report the same document (the controller
	 * may not reference the reader across areas, so this test holds them together).
	 */
	#[DataProvider('answers')]
	public function testThePageCarriesExactlyWhatTheEndpointAnswers(string $decided, string $picked, bool $done): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap([
			['openregister', SetupStatusReader::DEMO_DECIDED_KEY, '', false, $decided],
			['openregister', SetupStatusReader::DATASET_KEY, '', false, $picked],
		]);
		$demo = $this->createMock(DemoDataServiceInterface::class);
		$demo->method('listChoices')->willReturn([['id' => 'gemeente', 'label' => 'Gemeente', 'description' => 'Voorbeeld']]);
		$controller = new SetupController(
			$this->createMock(IRequest::class),
			new SetupControllerServices($appConfig, $this->createMock(LoggerInterface::class), $demo)
		);

		// The endpoint adds the example sets on top of the shared document; none
		// are wired in here, so it answers an empty list.
		$answer = $controller->status()->getData();
		$this->assertSame([], $answer['exampleSets']);
		unset($answer['exampleSets']);

		$this->assertSame($answer, (new SetupStatusReader($appConfig, $demo))->read());
	}
}
