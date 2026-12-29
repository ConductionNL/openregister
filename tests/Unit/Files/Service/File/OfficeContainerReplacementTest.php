<?php

/**
 * OfficeContainerReplacementTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use Exception;
use OCA\OpenRegister\Files\Service\File\DocumentReplacement;
use OCA\OpenRegister\Files\Service\File\OfficeContainerReplacement;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * Tests the in-place replacement of words in a sanitised Office container.
 */
class OfficeContainerReplacementTest extends TestCase {

	/**
	 * Temporary containers to remove after the test.
	 *
	 * @var array<int, string>
	 */
	private array $paths = [];

	/**
	 * Remove the temporary containers.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	/**
	 * Write a container with the given parts.
	 *
	 * @param array<string, string> $parts The part name and its content.
	 *
	 * @return string The container path.
	 */
	private function container(array $parts): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'ocr_');
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		foreach ($parts as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
		$this->paths[] = $path;

		return $path;
	}//end container()

	/**
	 * Build the replacement, recording which jobs had their existing output cleared.
	 *
	 * @param array<int, string> $cleared Receives the cleared output names.
	 *
	 * @return OfficeContainerReplacement
	 */
	private function replacement(array &$cleared): OfficeContainerReplacement {
		return new OfficeContainerReplacement(
			removeExistingOutput: function (DocumentReplacement $job) use (&$cleared): void {
				$cleared[] = $job->outputName;
			},
			logger: new NullLogger()
		);
	}//end replacement()

	/**
	 * Build a job whose source folder records the written content.
	 *
	 * @param string $path    The sanitised container.
	 * @param File   $written The file the folder hands back.
	 *
	 * @return DocumentReplacement
	 */
	private function job(string $path, File $written): DocumentReplacement {
		$folder = $this->createMock(Folder::class);
		$folder->method('newFile')->willReturn($written);
		$node = $this->createMock(File::class);
		$node->method('getParent')->willReturn($folder);

		return (new DocumentReplacement(node: $node, replacements: ['Jan' => '[PERSON: 1]'], outputName: 'brief_anonymized.odt'))
			->withSanitizedSource($path);
	}//end job()

	/**
	 * Text parts take the replacements case-insensitively, other parts stay, the old output is cleared.
	 *
	 * @return void
	 */
	public function testTextPartsAreRewrittenAndOtherPartsStay(): void {
		$path = $this->container(
			[
				'content.xml'   => '<text>jan woont hier, JAN ook</text>',
				'meta.xml'      => '<meta>Jan</meta>',
				'xl/sharedStrings.xml' => '<si>Jan</si>',
			]
		);
		$written = $this->createMock(File::class);
		$cleared = [];

		$result = $this->replacement($cleared)->replace(job: $this->job($path, $written));

		$this->assertSame($written, $result);
		$this->assertSame(['brief_anonymized.odt'], $cleared);
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::RDONLY);
		$this->assertSame('<text>[PERSON: 1] woont hier, [PERSON: 1] ook</text>', $zip->getFromName('content.xml'));
		$this->assertSame('<si>[PERSON: 1]</si>', $zip->getFromName('xl/sharedStrings.xml'));
		$this->assertSame('<meta>Jan</meta>', $zip->getFromName('meta.xml'));
		$zip->close();
	}//end testTextPartsAreRewrittenAndOtherPartsStay()

	/**
	 * Sheets and slides count as text parts; a look-alike name does not.
	 *
	 * @return void
	 */
	public function testSheetsAndSlidesAreTextParts(): void {
		$path = $this->container(
			[
				'xl/worksheets/sheet12.xml' => '<c>Jan</c>',
				'ppt/slides/slide3.xml'     => '<a>Jan</a>',
				'ppt/slides/slideX.xml'     => '<a>Jan</a>',
			]
		);
		$cleared = [];

		$this->replacement($cleared)->replace(job: $this->job($path, $this->createMock(File::class)));

		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::RDONLY);
		$this->assertSame('<c>[PERSON: 1]</c>', $zip->getFromName('xl/worksheets/sheet12.xml'));
		$this->assertSame('<a>[PERSON: 1]</a>', $zip->getFromName('ppt/slides/slide3.xml'));
		$this->assertSame('<a>Jan</a>', $zip->getFromName('ppt/slides/slideX.xml'));
		$zip->close();
	}//end testSheetsAndSlidesAreTextParts()

	/**
	 * A container that cannot be opened fails the run before anything is cleared or written.
	 *
	 * @return void
	 */
	public function testAnUnopenableContainerFailsBeforeAnythingIsWritten(): void {
		$path = (string) tempnam(sys_get_temp_dir(), 'ocr_');
		file_put_contents($path, 'not a zip');
		$this->paths[] = $path;
		$cleared = [];

		try {
			$this->replacement($cleared)->replace(job: $this->job($path, $this->createMock(File::class)));
			$this->fail('An unopenable container must fail.');
		} catch (Exception $e) {
			$this->assertSame('Failed to open sanitised Office container', $e->getMessage());
			$this->assertSame([], $cleared);
		}
	}//end testAnUnopenableContainerFailsBeforeAnythingIsWritten()

}//end class
