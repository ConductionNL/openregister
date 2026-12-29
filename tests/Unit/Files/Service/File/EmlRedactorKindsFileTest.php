<?php

/**
 * The attachment kinds EmlRedactor reads from eml-redactor-kinds.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\EmlRedactor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Text attachments are recognised by type, or by extension only behind a generic type; documents
 * by either; and the two kinds never overlap.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\EmlRedactor::class)]
class EmlRedactorKindsFileTest extends TestCase {
	private static function is(string $kind, string $mimeType, string $extension): bool {
		return (new ReflectionMethod(EmlRedactor::class, $kind))->invoke(null, $mimeType, $extension);
	}

	/**
	 * @return array<string, array{string, string, string, bool}>
	 */
	public static function cases(): array {
		return [
			'plain text'                => ['isText', 'text/plain', 'bin', true],
			'markdown'                  => ['isText', 'text/markdown', '', true],
			'csv behind octet stream'   => ['isText', 'application/octet-stream', 'csv', true],
			'htm behind octet stream'   => ['isText', 'application/octet-stream', 'htm', true],
			'md behind another type'    => ['isText', 'application/zip', 'md', false],
			'xml is not text here'      => ['isText', 'text/xml', 'xml', false],
			'pdf by type'               => ['isDocument', 'application/pdf', '', true],
			'docx by type'              => ['isDocument', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', '', true],
			'doc by extension'          => ['isDocument', 'application/octet-stream', 'doc', true],
			'odt is not a document here' => ['isDocument', 'application/vnd.oasis.opendocument.text', 'odt', false],
		];
	}

	#[DataProvider('cases')]
	public function testTheKindIsRecognisedAsBefore(string $kind, string $mimeType, string $extension, bool $expected): void {
		$this->assertSame($expected, self::is($kind, $mimeType, $extension));
	}

	public function testTheKindsHoldTheListsTheConstantsHeld(): void {
		$kinds = (new ReflectionMethod(EmlRedactor::class, 'kinds'))->invoke(null);

		$this->assertSame(['text/plain', 'text/csv', 'text/html', 'text/markdown'], $kinds['text']['types']);
		$this->assertSame(['txt', 'csv', 'html', 'htm', 'md'], $kinds['text']['extensions']);
		$this->assertSame(['doc', 'docx', 'pdf'], $kinds['document']['extensions']);
		$this->assertSame(
			['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
			$kinds['document']['types']
		);
		$this->assertSame([], array_intersect($kinds['text']['extensions'], $kinds['document']['extensions']));
	}
}
