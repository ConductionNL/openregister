<?php

/**
 * Tests for the forced descriptor imports of the register descriptor admin.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCA\OpenRegister\Service\AppRegisterImportRunner;
use OCA\OpenRegister\Service\Configuration\DescriptorConfigIds;
use OCA\OpenRegister\Service\CountedRegisterImport;
use OCA\OpenRegister\Service\DescriptorImports;
use OCA\OpenRegister\Service\DescriptorImportTarget;
use OCA\OpenRegister\Service\RegisterImporters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A descriptor re-import is forced, runs under the configuration id its install-time import uses,
 * and reports a failure instead of swallowing it.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
#[CoversClass(DescriptorImports::class)]
#[UsesClass(DescriptorConfigIds::class)]
#[UsesClass(DescriptorImportTarget::class)]
#[UsesClass(AppImport::class)]
#[UsesClass(RegisterImporters::class)]
final class DescriptorImportsTest extends TestCase {

	/**
	 * The configuration importer.
	 *
	 * @var AppConfigurationImporterInterface&MockObject
	 */
	private AppConfigurationImporterInterface&MockObject $importer;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The imports under test.
	 *
	 * @var DescriptorImports
	 */
	private DescriptorImports $imports;

	/**
	 * Build the imports over a mocked configuration importer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->importer = $this->createMock(AppConfigurationImporterInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->imports  = new DescriptorImports(
			importers: new RegisterImporters(
				configurationService: $this->importer,
				counted: $this->createMock(CountedRegisterImport::class),
				importRunner: $this->createMock(AppRegisterImportRunner::class)
			),
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * A descriptor as the discovery hands it over.
	 *
	 * @param string               $file The file name.
	 * @param array<string, mixed> $info The OpenAPI info block.
	 *
	 * @return array{file: string, data: array<string, mixed>, registers: array<string, mixed>}
	 */
	private static function descriptor(string $file, array $info=['version' => '1.4.0']): array {
		return ['file' => $file, 'data' => ['info' => $info, 'components' => ['registers' => ['r' => []]]], 'registers' => ['r' => []]];
	}//end descriptor()

	/**
	 * The import is forced, under the given id, at the version the descriptor ships, with its data.
	 *
	 * @return void
	 */
	public function testForcedImportsAtTheShippedVersionPastTheGate(): void {
		$descriptor = self::descriptor(file: 'cases.json');
		$this->importer->expects($this->once())->method('importApp')
			->with(
				$this->callback(
					static fn (AppImport $import): bool => $import->appId === 'myapp' && $import->version === '1.4.0'
						&& $import->force === true && $import->data === $descriptor['data']
				)
			)
			->willReturn(['importJobId' => 'job-1']);

		self::assertSame(['importJobId' => 'job-1'], $this->imports->forced(configId: 'myapp', descriptor: $descriptor));
	}//end testForcedImportsAtTheShippedVersionPastTheGate()

	/**
	 * A descriptor without an info version is imported as 0.0.1.
	 *
	 * @return void
	 */
	public function testADescriptorWithoutAVersionImportsAsTheFirstVersion(): void {
		$this->importer->expects($this->once())->method('importApp')
			->with($this->callback(static fn (AppImport $import): bool => $import->version === '0.0.1'))
			->willReturn([]);

		$this->imports->forced(configId: 'myapp', descriptor: self::descriptor(file: 'cases.json', info: []));
	}//end testADescriptorWithoutAVersionImportsAsTheFirstVersion()

	/**
	 * One of OpenRegister's own descriptors with an id of its own imports under that id, not the shared one.
	 *
	 * @return void
	 */
	public function testOpenRegistersOwnDescriptorImportsUnderItsDedicatedId(): void {
		$this->importer->expects($this->once())->method('importApp')
			->with($this->callback(static fn (AppImport $import): bool => $import->appId === 'openregister.decision-tables'))
			->willReturn(['importJobId' => 'job-9']);

		$result = $this->imports->file(appId: 'openregister', descriptor: self::descriptor(file: 'decision_table_register.json'));

		self::assertSame(
			[
				'success' => true,
				'path' => 'descriptor',
				'via' => 'OpenRegister (lib/Settings/decision_table_register.json)',
				'message' => '',
				'importJobId' => 'job-9',
				'importAppId' => 'openregister.decision-tables',
			],
			$result
		);
	}//end testOpenRegistersOwnDescriptorImportsUnderItsDedicatedId()

	/**
	 * Another app's descriptor imports under the app's own id, whatever the file is called.
	 *
	 * @return void
	 */
	public function testAnotherAppsDescriptorImportsUnderTheAppsId(): void {
		$this->importer->expects($this->once())->method('importApp')
			->with($this->callback(static fn (AppImport $import): bool => $import->appId === 'myapp'))
			->willReturn([]);

		$result = $this->imports->file(appId: 'myapp', descriptor: self::descriptor(file: 'decision_table_register.json'));

		self::assertSame('myapp', $result['importAppId']);
	}//end testAnotherAppsDescriptorImportsUnderTheAppsId()

	/**
	 * An import that recorded no job id, an empty one or a non-string one reports null.
	 *
	 * @return void
	 */
	public function testAMissingOrBlankJobIdReportsNull(): void {
		$this->importer->method('importApp')->willReturnOnConsecutiveCalls([], ['importJobId' => ''], ['importJobId' => 12]);

		foreach ([1, 2, 3] as $attempt) {
			$result = $this->imports->file(appId: 'myapp', descriptor: self::descriptor(file: 'cases.json'));
			self::assertTrue($result['success'], 'attempt ' . $attempt);
			self::assertNull($result['importJobId'], 'attempt ' . $attempt);
		}
	}//end testAMissingOrBlankJobIdReportsNull()

	/**
	 * A failed file import is logged and reported as a failure with its message, never thrown.
	 *
	 * @return void
	 */
	public function testAFailedFileImportIsLoggedAndReported(): void {
		$this->importer->method('importApp')->willThrowException(new RuntimeException('schema clash'));
		$this->logger->expects($this->once())->method('warning')->with('[RegisterDescriptorService] re-import failed: schema clash');

		$result = $this->imports->file(appId: 'myapp', descriptor: self::descriptor(file: 'cases.json'));

		self::assertSame(
			[
				'success' => false,
				'path' => 'descriptor',
				'via' => 'OpenRegister (lib/Settings/cases.json)',
				'message' => 'schema clash',
				'importJobId' => null,
				'importAppId' => 'myapp',
			],
			$result
		);
	}//end testAFailedFileImportIsLoggedAndReported()

	/**
	 * An attempt hands back the import's result, or its logged failure message.
	 *
	 * @return void
	 */
	public function testAttemptHandsBackTheResultOrTheFailure(): void {
		$this->importer->expects($this->exactly(2))->method('importApp')
			->willReturnOnConsecutiveCalls(['importJobId' => 'job-2'], $this->throwException(new RuntimeException('locked')));
		$this->logger->expects($this->once())->method('warning')->with('[RegisterDescriptorService] re-import failed: locked');

		$descriptor = self::descriptor(file: 'a.json');

		self::assertSame(['result' => ['importJobId' => 'job-2']], $this->imports->attempt(configId: 'myapp', descriptor: $descriptor));
		self::assertSame(['failure' => 'locked'], $this->imports->attempt(configId: 'myapp', descriptor: $descriptor));
	}//end testAttemptHandsBackTheResultOrTheFailure()
}//end class
