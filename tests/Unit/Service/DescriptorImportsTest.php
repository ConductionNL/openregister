<?php

/**
 * Characterisation of the forced re-import of a register descriptor file.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing service; no requirement owns the descriptor re-import report shape
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCA\OpenRegister\Service\AppRegisterImportRunner;
use OCA\OpenRegister\Service\CountedRegisterImport;
use OCA\OpenRegister\Service\DescriptorImports;
use OCA\OpenRegister\Service\RegisterDescriptorService;
use OCA\OpenRegister\Service\RegisterImporters;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * A descriptor file is imported with force, and the outcome is reported either way.
 */
final class DescriptorImportsTest extends TestCase {

	/**
	 * The imports over an importer that answers, or throws.
	 *
	 * @param array|RuntimeException $answer   What the importer returns, or the failure it throws.
	 * @param array                  $received Collects the AppImport the importer was given.
	 * @param LoggerInterface|null   $logger   The log.
	 *
	 * @return DescriptorImports The imports.
	 */
	private function imports(array|RuntimeException $answer, array &$received, ?LoggerInterface $logger=null): DescriptorImports {
		$importer = $this->createMock(originalClassName: AppConfigurationImporterInterface::class);
		$importer->method('importApp')->willReturnCallback(
			static function (AppImport $import) use ($answer, &$received): array {
				$received[] = $import;
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			}
		);

		$importers = new RegisterImporters(
			configurationService: $importer,
			counted: (new ReflectionClass(objectOrClass: CountedRegisterImport::class))->newInstanceWithoutConstructor(),
			importRunner: (new ReflectionClass(objectOrClass: AppRegisterImportRunner::class))->newInstanceWithoutConstructor()
		);

		return new DescriptorImports(
			importers: $importers,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end imports()

	/**
	 * A descriptor with a file name and a version.
	 *
	 * @param string|null $version The info version, when it has one.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function descriptor(?string $version='2.4.1'): array {
		$info = [];
		if ($version !== null) {
			$info['version'] = $version;
		}

		return [
			'file' => 'demo_register.json',
			'data' => ['info' => $info],
		];
	}//end descriptor()

	/**
	 * A successful import forces the import and reports the job id.
	 *
	 * @return void
	 */
	public function testAFileImportIsForcedAndReportsItsJob(): void {
		$received = [];
		$imports  = $this->imports(answer: ['importJobId' => 'job-7'], received: $received);

		$report = $imports->file(appId: 'demoapp', descriptor: $this->descriptor());

		$this->assertTrue(condition: $report['success']);
		$this->assertSame(expected: RegisterDescriptorService::PATH_DESCRIPTOR, actual: $report['path']);
		$this->assertSame(expected: 'OpenRegister (lib/Settings/demo_register.json)', actual: $report['via']);
		$this->assertSame(expected: '', actual: $report['message']);
		$this->assertSame(expected: 'job-7', actual: $report['importJobId']);
		$this->assertSame(expected: 'demoapp', actual: $report['importAppId']);
		$this->assertCount(expectedCount: 1, haystack: $received);
		$this->assertTrue(condition: $received[0]->force);
		$this->assertSame(expected: '2.4.1', actual: $received[0]->version);
	}//end testAFileImportIsForcedAndReportsItsJob()

	/**
	 * An answer without a usable job id reports none, and a descriptor without a version imports as 0.0.1.
	 *
	 * @return void
	 */
	public function testAMissingJobIdAndVersionFallBack(): void {
		$received = [];
		$imports  = $this->imports(answer: ['importJobId' => ''], received: $received);

		$report = $imports->file(appId: 'demoapp', descriptor: $this->descriptor(version: null));

		$this->assertTrue(condition: $report['success']);
		$this->assertNull(actual: $report['importJobId']);
		$this->assertSame(expected: '0.0.1', actual: $received[0]->version);
	}//end testAMissingJobIdAndVersionFallBack()

	/**
	 * A failing import is reported with its message and logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailedFileImportIsReportedAndLogged(): void {
		$received = [];
		$logger   = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'schema invalid')
		);
		$imports = $this->imports(answer: new RuntimeException('schema invalid'), received: $received, logger: $logger);

		$report = $imports->file(appId: 'demoapp', descriptor: $this->descriptor());

		$this->assertFalse(condition: $report['success']);
		$this->assertSame(expected: 'schema invalid', actual: $report['message']);
		$this->assertNull(actual: $report['importJobId']);
		$this->assertSame(expected: 'demoapp', actual: $report['importAppId']);
	}//end testAFailedFileImportIsReportedAndLogged()

	/**
	 * An attempt answers its result, or its failure message.
	 *
	 * @return void
	 */
	public function testAnAttemptAnswersItsResultOrItsFailure(): void {
		$received = [];
		$result   = $this->imports(answer: ['importJobId' => 'job-1'], received: $received)
			->attempt(configId: 'demoapp', descriptor: $this->descriptor());
		$this->assertSame(expected: ['result' => ['importJobId' => 'job-1']], actual: $result);

		$failed = $this->imports(answer: new RuntimeException('boom'), received: $received)
			->attempt(configId: 'demoapp', descriptor: $this->descriptor());
		$this->assertSame(expected: ['failure' => 'boom'], actual: $failed);
	}//end testAnAttemptAnswersItsResultOrItsFailure()
}//end class
