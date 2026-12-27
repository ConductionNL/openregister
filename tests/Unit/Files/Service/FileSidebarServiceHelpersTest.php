<?php

/**
 * Characterisation tests for FileSidebarService's static helpers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Service\FileSidebarRows;
use OCA\OpenRegister\Files\Service\FileSidebarService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The title, file-column and archive-report helpers behave as before they were split out.
 */
class FileSidebarServiceHelpersTest extends TestCase {

	/**
	 * Call a private static helper.
	 *
	 * @param string $name The helper.
	 * @param array  $args Its named arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $name, array $args): mixed {
		// The schema and row helpers live in FileSidebarRows since the class complexity split.
		$class = FileSidebarService::class;
		if (method_exists(FileSidebarRows::class, $name) === true) {
			$class = FileSidebarRows::class;
		}

		$method = new ReflectionMethod($class, $name);

		return $method->invoke(null, ...$args);
	}

	/**
	 * Rows and the title-like column they show.
	 *
	 * @return array<string, array{0: array, 1: string|null}>
	 */
	public static function titleRows(): array {
		return [
			'title first'        => [['name' => 'n', 'title' => 't'], 't'],
			'empty title skipped' => [['title' => '', 'label' => 'l'], 'l'],
			'non-string skipped' => [['title' => 5, 'subject' => 's'], 's'],
			'null skipped'       => [['name' => null, 'description' => 'd'], 'd'],
			'none'               => [['uuid' => 'u-1'], null],
		];
	}

	/**
	 * The first non-empty string among the title-like columns, in their order.
	 *
	 * @param array       $row      The row.
	 * @param string|null $expected The title.
	 *
	 * @return void
	 */
	#[DataProvider('titleRows')]
	public function testPreferredTitle(array $row, ?string $expected): void {
		$this->assertSame($expected, self::call('preferredTitle', ['row' => $row]));
	}

	/**
	 * A property is a file property for `file` and for an array of `file`, nothing else.
	 *
	 * @return void
	 */
	public function testIsFileProperty(): void {
		$this->assertTrue(self::call('isFileProperty', ['config' => ['type' => 'file']]));
		$this->assertTrue(self::call('isFileProperty', ['config' => ['type' => 'array', 'items' => ['type' => 'file']]]));
		$this->assertFalse(self::call('isFileProperty', ['config' => ['type' => 'array', 'items' => ['type' => 'string']]]));
		$this->assertFalse(self::call('isFileProperty', ['config' => ['type' => 'string']]));
		$this->assertFalse(self::call('isFileProperty', ['config' => 'file']));
	}

	/**
	 * Column names follow the magic mapper: camelCase to snake_case, other characters to one underscore.
	 *
	 * @return void
	 */
	public function testColumnName(): void {
		$this->assertSame('signed_contract', self::call('columnName', ['name' => 'signedContract']));
		$this->assertSame('pdf2_file', self::call('columnName', ['name' => 'pdf2File']));
		$this->assertSame('bijlage_a', self::call('columnName', ['name' => 'bijlage--a!']));
	}

	/**
	 * Only an index -1 chunk with an array `archive` reference carries a report.
	 *
	 * @return void
	 */
	public function testArchiveOf(): void {
		$summary = new Chunk();
		$summary->setChunkIndex(-1);
		$summary->setPositionReference(['archive' => ['members' => 2]]);
		$this->assertSame(['members' => 2], self::call('archiveOf', ['chunk' => $summary]));

		$text = new Chunk();
		$text->setChunkIndex(0);
		$text->setPositionReference(['archive' => ['members' => 2]]);
		$this->assertNull(self::call('archiveOf', ['chunk' => $text]));

		$plain = new Chunk();
		$plain->setChunkIndex(-1);
		$plain->setPositionReference(['archive' => 'x']);
		$this->assertNull(self::call('archiveOf', ['chunk' => $plain]));
		$this->assertNull(self::call('archiveOf', ['chunk' => 'not a chunk']));
	}
}
