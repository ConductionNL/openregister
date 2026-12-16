<?php

/**
 * FileService: the stem/extension split of a copy name and the mask forms a
 * redaction profile sets.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class FileServiceCopyNameAndMaskFormsTest extends TestCase {

	/**
	 * Call one private method of a constructor-less service.
	 */
	private function call(string $name, array $args): mixed {
		$service = (new ReflectionClass(FileService::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(FileService::class, $name))->invokeArgs($service, $args);
	}//end call()

	/**
	 * A folder that holds the given names.
	 */
	private function folderWith(array $names): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(static fn (string $name): bool => in_array($name, $names, true));

		return $folder;
	}//end folderWith()

	public function testAFreeNameIsKept(): void {
		$this->assertSame('a.txt', $this->call('resolveCopyTargetName', [$this->folderWith([]), 'a.txt']));
	}//end testAFreeNameIsKept()

	public function testTheSuffixGoesBeforeTheLastExtension(): void {
		$folder = $this->folderWith(['a.tar.gz', 'a.tar (1).gz']);

		$this->assertSame('a.tar (2).gz', $this->call('resolveCopyTargetName', [$folder, 'a.tar.gz']));
	}//end testTheSuffixGoesBeforeTheLastExtension()

	public function testAHiddenFileOrANameWithoutExtensionIsSuffixedWhole(): void {
		$this->assertSame('.env (1)', $this->call('resolveCopyTargetName', [$this->folderWith(['.env']), '.env']));
		$this->assertSame('README (1)', $this->call('resolveCopyTargetName', [$this->folderWith(['README']), 'README']));
	}//end testAHiddenFileOrANameWithoutExtensionIsSuffixedWhole()

	public function testAThousandConflictsAreRefused(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(true);

		$this->expectException(Exception::class);
		$this->call('resolveCopyTargetName', [$folder, 'a.txt']);
	}//end testAThousandConflictsAreRefused()

	public function testOnlyAMaskProfileWithFormsSetsMaskForms(): void {
		$this->assertNull($this->call('profileMaskForms', [null]));
		$this->assertNull($this->call('profileMaskForms', [['method' => 'replace', 'maskForms' => ['IBAN' => 'last4']]]));
		$this->assertNull($this->call('profileMaskForms', [['method' => 'mask']]));
		$this->assertNull($this->call('profileMaskForms', [['method' => 'mask', 'maskForms' => 'last4']]));
		$this->assertSame(['IBAN' => 'last4'], $this->call('profileMaskForms', [['method' => 'mask', 'maskForms' => ['IBAN' => 'last4']]]));
	}//end testOnlyAMaskProfileWithFormsSetsMaskForms()
}//end class
