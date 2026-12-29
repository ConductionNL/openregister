<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use JsonException;
use OCA\OpenRegister\Support\NameList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * A name-list file is returned in file order, read once per request, and refused unless it is a JSON array of strings.
 * The classes that keep their names in such a file find them there.
 *
 * @spec exclude Refactoring helper without behaviour of its own (#19399).
 */
#[CoversClass(\OCA\OpenRegister\Support\NameList::class)]
class NameListTest extends TestCase {
	/**
	 * Temporary files written by a test.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}

	private function writeFile(string $contents): string {
		$base = tempnam(sys_get_temp_dir(), 'name-list-');
		$file = $base . '.json';
		file_put_contents($file, $contents);
		$this->files[] = $base;
		$this->files[] = $file;

		return $file;
	}

	public function testItReturnsTheNamesInFileOrder(): void {
		$file = $this->writeFile('["_limit", "limit", "cursor"]');

		$this->assertSame(['_limit', 'limit', 'cursor'], NameList::read(file: $file));
	}

	public function testItReadsAFileOncePerRequest(): void {
		$file  = $this->writeFile('["first"]');
		$first = NameList::read(file: $file);
		file_put_contents($file, '["second"]');

		$this->assertSame($first, NameList::read(file: $file));
	}

	public function testItRefusesAFileThatIsNotJson(): void {
		$file = $this->writeFile('["unterminated"');

		$this->expectException(JsonException::class);
		NameList::read(file: $file);
	}

	/**
	 * @return array<string, array{0: string, 1: class-string<\Throwable>}>
	 */
	public static function notAList(): array {
		return [
			'an object'       => ['{"a": "b"}', UnexpectedValueException::class],
			'a number in it'  => ['["a", 1]', UnexpectedValueException::class],
			'a single string' => ['"a"', UnexpectedValueException::class],
			'a nested list'   => ['["a", ["b"]]', JsonException::class],
		];
	}

	/**
	 * @param string                    $contents  The file contents.
	 * @param class-string<\Throwable> $exception The refusal expected.
	 *
	 * @return void
	 */
	#[DataProvider('notAList')]
	public function testItRefusesAFileThatIsNotAListOfNames(string $contents, string $exception): void {
		$file = $this->writeFile($contents);

		$this->expectException($exception);
		NameList::read(file: $file);
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function listFiles(): array {
		return [
			'audit non-filter params'     => ['Controller/Support/audit-non-filter-params.json', '_route'],
			'search trail filter columns' => ['Db/search-trail-filter-columns.json', 'search_term'],
			'OAS property keywords'       => ['Service/Oas/oas-property-keywords.json', 'type'],
			'twig reserved words'         => ['Service/Object/SaveObject/twig-reserved-words.json', 'true'],
			'schema validation fields'    => ['Db/schema-property-validation-fields.json', 'minLength'],
			'schema metadata fields'      => ['Db/schema-property-metadata-fields.json', 'title'],
			'export admin metadata'       => ['Service/export-admin-metadata-fields.json', 'owner'],
			'filecache columns'           => ['Files/Db/filecache-columns.json', 'fc.fileid'],
			'common facet fields'         => ['Db/SchemaMapper/common-facet-fields.json', 'status'],
			'JSON Schema keywords'        => ['Mcp/BuiltIn/json-schema-keywords.json', 'type'],
			'error message keywords'      => ['Service/Schemas/error-message-keywords.json', 'required'],
			'MDTO sequence'               => ['Service/Edepot/mdto-sequence.json', 'identificatie'],
		];
	}

	/**
	 * @param string $path     The file under lib/.
	 * @param string $expected A name the list must hold.
	 *
	 * @return void
	 */
	#[DataProvider('listFiles')]
	public function testEachShippedListHoldsItsNames(string $path, string $expected): void {
		$names = NameList::read(file: dirname(__DIR__, 3) . '/lib/' . $path);

		$this->assertContains($expected, $names);
		$this->assertSame(array_values(array_unique($names)), $names);
	}
}
