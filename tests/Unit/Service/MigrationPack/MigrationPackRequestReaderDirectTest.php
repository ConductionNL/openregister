<?php

/**
 * Direct tests for MigrationPackRequestReader's route id, uploaded definition and preview input.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\MigrationPack;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\MigrationPackRequestException;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReader;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\PackDefinitionValidator;
use OCA\OpenRegister\Tests\Unit\Support\MergingRequestFake;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\MigrationPack\PackDefinitionValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\MigrationPack\PackTransformValidator::class)]
#[UsesClass(\OCA\OpenRegister\Exception\MigrationPackRequestException::class)]
final class MigrationPackRequestReaderDirectTest extends TestCase {

	/**
	 * Temporary upload files to remove.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary uploads.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}

	/**
	 * A digit-only route id wins; a non-numeric one, or no route parameters at all, falls back to the
	 * dispatched id.
	 *
	 * @return void
	 */
	public function testRouteIdPrefersADigitRouteParameter(): void {
		$reader = $this->reader();

		$this->assertSame(42, $reader->routeId(new MergingRequestFake(['id' => '42'], []), 7));
		$this->assertSame(7, $reader->routeId(new MergingRequestFake(['id' => 'abc'], []), 7));
		$this->assertSame(7, $reader->routeId(new MergingRequestFake(['id' => '-3'], []), 7));
		$this->assertSame(7, $reader->routeId(new MergingRequestFake([], []), 7));
		$this->assertSame(7, $reader->routeId($this->createMock(IRequest::class), 7));
	}

	/**
	 * An uploaded JSON object is decoded to an array.
	 *
	 * @return void
	 */
	public function testUploadedDefinitionDecodesTheFile(): void {
		$request = $this->upload(['tmp_name' => $this->tmp('{"name":"Import","steps":[1]}')]);

		$this->assertSame(['name' => 'Import', 'steps' => [1]], $this->reader()->uploadedDefinition($request));
	}

	/**
	 * No upload, or one without a temporary file, is refused as no file uploaded.
	 *
	 * @return void
	 */
	public function testUploadedDefinitionWithoutAFile(): void {
		foreach ([null, 'x', [], ['tmp_name' => ''], ['name' => 'a.json']] as $upload) {
			$this->assertRefused(
				fn () => $this->reader()->uploadedDefinition($this->upload($upload)),
				'invalid-request',
				'No file uploaded'
			);
		}
	}

	/**
	 * A file that is not JSON, or JSON that is not an object or list, is refused.
	 *
	 * @return void
	 */
	public function testUploadedDefinitionThatIsNotAJsonObject(): void {
		foreach (['{nope', '"tekst"', '12', 'null'] as $content) {
			$this->assertRefused(
				fn () => $this->reader()->uploadedDefinition($this->upload(['tmp_name' => $this->tmp($content)])),
				'invalid-request',
				'Uploaded file is not a valid JSON object'
			);
		}
	}

	/**
	 * A definition with list rows is handed back; rows default to none.
	 *
	 * @return void
	 */
	public function testPreviewInputTakesDefinitionAndRows(): void {
		$reader = $this->reader();
		$rows   = [['a' => 1], ['a' => 2]];

		$this->assertSame(
			['definition' => ['name' => 'x'], 'rows' => $rows],
			$reader->previewInput(new MergingRequestFake([], ['definition' => ['name' => 'x'], 'rows' => $rows]))
		);
		$this->assertSame(
			['definition' => ['name' => 'x'], 'rows' => []],
			$reader->previewInput(new MergingRequestFake([], ['definition' => ['name' => 'x']]))
		);
	}

	/**
	 * A preview without a definition object is refused.
	 *
	 * @return void
	 */
	public function testPreviewInputNeedsADefinition(): void {
		foreach ([[], ['definition' => 'x']] as $body) {
			$this->assertRefused(
				fn () => $this->reader()->previewInput(new MergingRequestFake([], $body)),
				'invalid-request',
				'The request must contain a pack definition object'
			);
		}
	}

	/**
	 * Rows that are not a list of objects are refused.
	 *
	 * @return void
	 */
	public function testPreviewRowsMustBeAListOfObjects(): void {
		foreach (['x', ['a' => ['b' => 1]], [['a' => 1], 'b']] as $rows) {
			$this->assertRefused(
				fn () => $this->reader()->previewInput(new MergingRequestFake([], ['definition' => [], 'rows' => $rows])),
				'invalid-request',
				'Sample rows must be a list of objects'
			);
		}
	}

	/**
	 * Only an envelope with a non-null expectedUpdatedAt names a version; it must be an ATOM date-time.
	 *
	 * @return void
	 */
	public function testExpectedUpdatedAtIsReadFromTheEnvelopeOnly(): void {
		$reader = $this->reader();

		$this->assertNull($reader->expectedUpdatedAt(new MergingRequestFake([], ['expectedUpdatedAt' => '2026-10-12T10:00:00+00:00'])));
		$this->assertNull($reader->expectedUpdatedAt(new MergingRequestFake([], ['definition' => []])));
		$this->assertNull($reader->expectedUpdatedAt(new MergingRequestFake([], ['definition' => [], 'expectedUpdatedAt' => null])));
		$this->assertSame(
			'2026-10-12T10:00:00+00:00',
			$reader->expectedUpdatedAt(new MergingRequestFake([], ['definition' => [], 'expectedUpdatedAt' => '2026-10-12T10:00:00+00:00']))?->format(DATE_ATOM)
		);

		foreach (['yesterday', 1760263200] as $expected) {
			$this->assertRefused(
				fn () => $reader->expectedUpdatedAt(new MergingRequestFake([], ['definition' => [], 'expectedUpdatedAt' => $expected])),
				'invalid-request',
				'The expected update time must be the updatedAt of the pack as it was read'
			);
		}
	}

	/**
	 * Twenty rows pass; twenty-one are too many.
	 *
	 * @return void
	 */
	public function testPreviewRowsAreBounded(): void {
		$max = MigrationPackRequestReaderInterface::MAX_PREVIEW_ROWS;
		$ok  = array_fill(0, $max, ['a' => 1]);

		$this->assertCount($max, $this->reader()->previewInput(new MergingRequestFake([], ['definition' => [], 'rows' => $ok]))['rows']);
		$this->assertRefused(
			fn () => $this->reader()->previewInput(new MergingRequestFake([], ['definition' => [], 'rows' => array_fill(0, $max + 1, ['a' => 1])])),
			'too-many-rows',
			'A preview takes at most %s sample rows'
		);
	}

	/**
	 * A definition and rows together over the byte bound are refused; just under it they pass.
	 *
	 * @return void
	 */
	public function testPreviewIsBoundedInBytes(): void {
		$max      = MigrationPackRequestReaderInterface::MAX_PREVIEW_BYTES;
		$overhead = strlen((string)json_encode([['d' => ''], []]));

		$fits = ['d' => str_repeat('x', $max - $overhead)];
		$this->assertSame($fits, $this->reader()->previewInput(new MergingRequestFake([], ['definition' => $fits]))['definition']);

		$this->assertRefused(
			fn () => $this->reader()->previewInput(new MergingRequestFake([], ['definition' => ['d' => str_repeat('x', $max - $overhead + 1)]])),
			'invalid-request',
			'The preview request is too large'
		);
	}

	/**
	 * Assert a call is refused with the code and message.
	 *
	 * @param callable $call    The call.
	 * @param string   $code    The error code.
	 * @param string   $message The untranslated user message.
	 *
	 * @return void
	 */
	private function assertRefused(callable $call, string $code, string $message): void {
		try {
			$call();
			$this->fail('expected a refusal: '.$message);
		} catch (MigrationPackRequestException $e) {
			$this->assertSame($code, $e->getErrorCode());
			$this->assertSame($message, $e->getUserMessage());
		}
	}

	/**
	 * A request whose `file` upload is the given value.
	 *
	 * @param mixed $upload The upload.
	 *
	 * @return IRequest
	 */
	private function upload(mixed $upload): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn($upload);

		return $request;
	}

	/**
	 * A temporary file with the content.
	 *
	 * @param string $content The content.
	 *
	 * @return string The path.
	 */
	private function tmp(string $content): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'pack');
		file_put_contents($path, $content);
		$this->files[] = $path;

		return $path;
	}

	/**
	 * A reader whose translator returns the text unchanged.
	 *
	 * @return MigrationPackRequestReader
	 */
	private function reader(): MigrationPackRequestReader {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new MigrationPackRequestReader(new PackDefinitionValidator($l10n), $l10n);
	}
}
