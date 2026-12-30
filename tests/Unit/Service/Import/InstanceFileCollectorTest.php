<?php

/**
 * InstanceFileCollector carries the objects' files into the set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Import\InstanceAppConfigReader;
use OCA\OpenRegister\Service\Import\InstanceFileCollector;
use OCA\OpenRegister\Service\Import\InstanceSecretFilter;
use OCA\OpenRegister\Service\Import\InstanceSetObjectReaders;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCP\Files\File;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The serialised set carries the files (REQ-IPC-005).
 */
final class InstanceFileCollectorTest extends TestCase {

	private function file(string $name, string $content, ?int $size=null): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn($size ?? strlen($content));
		$file->method('getContent')->willReturn($content);
		return $file;
	}

	private function collector(): InstanceFileCollector {
		$files = $this->createMock(ObjectFileCarrierInterface::class);
		$files->method('filesOf')->willReturnCallback(
			fn (string $uuid): array => match ($uuid) {
				'u-1' => [
					$this->file('rapport.pdf', '%PDF-'),
					$this->file('scan.tiff', '', InstanceFileCollector::MAX_FILE_BYTES + 1),
				],
				'u-2' => throw new RuntimeException('no folder'),
				default => [],
			}
		);

		return new InstanceFileCollector($files);
	}

	public function testEachFileIsCarriedEncodedWithItsOutcome(): void {
		[$files, $outcome] = $this->collector()->collect(
			[['@self' => ['id' => 'u-1']], ['@self' => ['id' => 'u-2']], ['@self' => ['id' => 'u-3']], ['naam' => 'zonder id']],
			'school'
		);

		$this->assertSame(
			['u-1' => [['name' => 'rapport.pdf', 'mimeType' => 'application/pdf', 'size' => 5, 'content' => base64_encode('%PDF-')]]],
			$files
		);
		$this->assertSame(
			[
				['register' => 'school', 'object' => 'u-1', 'file' => 'rapport.pdf', 'status' => 'exported'],
				['register' => 'school', 'object' => 'u-1', 'file' => 'scan.tiff', 'status' => 'skipped', 'reason' => 'larger than '.InstanceFileCollector::MAX_FILE_BYTES.' bytes'],
				['register' => 'school', 'object' => 'u-2', 'status' => 'failed', 'error' => 'no folder'],
			],
			$outcome
		);
	}

	public function testAnObjectListedTwiceKeepsTheFilesOfBothListings(): void {
		[$files, $outcome] = $this->collector()->collect([['@self' => ['id' => 'u-1']], ['@self' => ['id' => 'u-1']]], 'school');

		$this->assertCount(2, $files['u-1']);
		$this->assertSame(['rapport.pdf', 'rapport.pdf'], array_column($files['u-1'], 'name'));
		$this->assertCount(4, $outcome);
	}

	public function testAFileThatCannotBeReadIsReportedFailedAndLeftOut(): void {
		$broken = $this->createMock(File::class);
		$broken->method('getName')->willReturn('kapot.pdf');
		$broken->method('getSize')->willReturn(10);
		$broken->method('getContent')->willThrowException(new RuntimeException('storage offline'));
		$files = $this->createMock(ObjectFileCarrierInterface::class);
		$files->method('filesOf')->willReturn([$broken]);

		[$collected, $outcome] = (new InstanceFileCollector($files))->collect([['@self' => ['id' => 'u-9']]], 'school');

		$this->assertSame([], $collected);
		$this->assertSame([['register' => 'school', 'object' => 'u-9', 'file' => 'kapot.pdf', 'status' => 'failed', 'error' => 'storage offline']], $outcome);
	}

	public function testTheSerialisedSetCarriesTheFilesByRegister(): void {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('school');
		$mapper = $this->createMock(RegisterMapperInterface::class);
		$mapper->method('findAll')->willReturn([$register]);
		$handler = $this->createMock(ExportHandler::class);
		$handler->method('exportConfig')->willReturn(['components' => ['objects' => [['@self' => ['id' => 'u-1']]]]]);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getAllValues')->willReturn([]);
		$filter = new InstanceSecretFilter();

		$readers = new InstanceSetObjectReaders(files: $this->collector());
		$set     = (new InstanceSetSerialiser($mapper, $handler, new InstanceAppConfigReader($appConfig, $filter), $readers))->serialise();

		$this->assertSame(['school'], array_keys($set['files']));
		$this->assertSame('rapport.pdf', $set['files']['school']['u-1'][0]['name']);
		$this->assertCount(2, $set['fileOutcome']);
	}
}
