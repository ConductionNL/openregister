<?php

/**
 * Unit test for UploadDeclarationReader.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use OCA\OpenRegister\Files\Controller\Support\FileActionRefusal;
use OCA\OpenRegister\Service\File\UploadDeclarationReader;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\File\UploadDeclarationReader::class)]
class UploadDeclarationReaderTest extends TestCase {

	private const DIGEST = 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789';

	/**
	 * The reader under test.
	 *
	 * @var UploadDeclarationReader
	 */
	private UploadDeclarationReader $reader;

	protected function setUp(): void {
		$this->reader = new UploadDeclarationReader();
	}

	public function testAValidDeclarationIsTrimmedAndLowercased(): void {
		$checked = $this->reader->check(declared: ['name' => '  report.pdf ', 'size' => '2048', 'sha256' => strtoupper(self::DIGEST)]);

		self::assertSame(expected: ['name' => 'report.pdf', 'size' => 2048, 'sha256' => self::DIGEST], actual: $checked);
	}

	public function testAnIntegerSizeIsAccepted(): void {
		$checked = $this->reader->check(declared: ['name' => 'a', 'size' => 5, 'sha256' => self::DIGEST]);

		self::assertSame(expected: 5, actual: $checked['size']);
	}

	/**
	 * A bad declaration is refused with a 400 naming the first fault.
	 *
	 * @param array  $declared The declaration.
	 * @param string $message  The refusal message.
	 *
	 * @return void
	 */
	#[DataProvider('badDeclarations')]
	public function testABadDeclarationIsRefusedWith400(array $declared, string $message): void {
		try {
			$this->reader->check(declared: $declared);
			self::fail(message: 'Expected a refusal');
		} catch (FileActionRefusal $e) {
			self::assertSame(expected: 400, actual: $e->getCode());
			self::assertSame(expected: $message, actual: $e->getMessage());
		}
	}

	/**
	 * Declarations with one fault each.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function badDeclarations(): array {
		$name = 'A file name without a slash is required';
		$size = 'size must be a positive whole number of bytes';
		$hash = 'sha256 must be the 64 hex digit SHA-256 of the file';

		return [
			'no name'         => [['size' => 1, 'sha256' => self::DIGEST], $name],
			'slash in name'   => [['name' => 'a/b', 'size' => 1, 'sha256' => self::DIGEST], $name],
			'zero size'       => [['name' => 'a', 'size' => 0, 'sha256' => self::DIGEST], $size],
			'negative string' => [['name' => 'a', 'size' => '-3', 'sha256' => self::DIGEST], $size],
			'float size'      => [['name' => 'a', 'size' => 1.5, 'sha256' => self::DIGEST], $size],
			'short digest'    => [['name' => 'a', 'size' => 1, 'sha256' => 'abc'], $hash],
			'non hex digest'  => [['name' => 'a', 'size' => 1, 'sha256' => str_repeat('g', 64)], $hash],
			'faults in order' => [['name' => '', 'size' => 0, 'sha256' => ''], $name],
		];
	}
}
