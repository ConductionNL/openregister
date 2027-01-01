<?php

/**
 * Direct test of how an MCP tool's docblock is read into lines, a summary and parameter descriptions.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\ToolDocblock;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins ToolDocblock::lines(), summary(), params() and cleanLine().
 */
class ToolDocblockTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A docblock is cut into clean lines, inner blanks kept, trailing blanks dropped.
	 *
	 * @return void
	 */
	public function testLines(): void {
		$doc = "/**\n     * List the objects.\n     *\n     * @param string \$register The register.\n     *\n     */";
		$this->assertSame(['', 'List the objects.', '', '@param string $register The register.'], ToolDocblock::lines($doc));
	}//end testLines()

	/**
	 * Windows and old Mac line ends split the same way.
	 *
	 * @return void
	 */
	public function testLineEnds(): void {
		$this->assertSame(['', 'One.', 'Two.', 'Three.'], ToolDocblock::lines("/**\r\n * One.\r * Two.\n * Three.\n */"));
	}//end testLineEnds()

	/**
	 * No docblock, or a blank one, has no lines.
	 *
	 * @return void
	 */
	public function testNoDocblock(): void {
		$this->assertSame([], ToolDocblock::lines(false));
		$this->assertSame([], ToolDocblock::lines("  \n "));
		$this->assertSame([], ToolDocblock::lines('/** */'));
	}//end testNoDocblock()

	/**
	 * Raw lines and what is left of them.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function rawLines(): array {
		return [
			'opening' => ['/**', ''],
			'opening with text' => ['/** Get one object.', 'Get one object.'],
			'closing' => [' */', ''],
			'text and closing' => ['* Get one. */', 'Get one.'],
			'starred' => ['     * Get one.   ', 'Get one.'],
			'double star' => ['** bold', 'bold'],
			'no star' => ['plain', 'plain'],
		];
	}//end rawLines()

	/**
	 * The comment markers, stars and surrounding space are cut away.
	 *
	 * @param string $raw   The raw line.
	 * @param string $clean The clean line.
	 *
	 * @return void
	 */
	#[DataProvider('rawLines')]
	public function testCleanLine(string $raw, string $clean): void {
		$this->assertSame($clean, ToolDocblock::cleanLine($raw));
	}//end testCleanLine()

	/**
	 * The summary is the first non-blank line, unless that is already a tag.
	 *
	 * @return void
	 */
	public function testSummary(): void {
		$this->assertSame('List the objects.', ToolDocblock::summary(['', 'List the objects.', 'More.']));
		$this->assertNull(ToolDocblock::summary(['', '@param string $a A.', 'Late text.']));
		$this->assertNull(ToolDocblock::summary(['', '']));
		$this->assertNull(ToolDocblock::summary([]));
	}//end testSummary()

	/**
	 * A type with spaces in it (generics, shapes, unions, callables) still names its parameter.
	 *
	 * @return void
	 */
	public function testATypeWithSpacesKeepsItsParameter(): void {
		$this->assertSame(
			expected: [
				'data' => 'The object data.',
				'shape' => 'The shape.',
				'either' => 'One or the other.',
				'callback' => '',
				'price' => 'Costs $5.',
			],
			actual: ToolDocblock::params(docLines: [
				'@param array<string, mixed> $data The object data.',
				'@param array{id: int, name: string} $shape The shape.',
				'@param int | string $either One or the other.',
				'@param callable(string, int): bool $callback',
				'@param string $price Costs $5.',
			])
		);
	}//end testATypeWithSpacesKeepsItsParameter()

	/**
	 * Each @param gives its name and description; a missing description is empty.
	 *
	 * @return void
	 */
	public function testParams(): void {
		$this->assertSame(
			['register' => 'The register slug.', 'limit' => '', 'ids' => 'The ids to fetch.'],
			ToolDocblock::params([
				'Fetch objects.',
				'@param string $register The register slug.',
				'@param int $limit',
				'@param array<int,string> $ids   The ids to fetch.  ',
				'@param $broken Without a type.',
				'@return array The objects.',
			])
		);
		$this->assertSame([], ToolDocblock::params([]));
	}//end testParams()

	/**
	 * Read end to end: summary and params of a real docblock.
	 *
	 * @return void
	 */
	public function testEndToEnd(): void {
		$lines = ToolDocblock::lines("/**\n * Count objects.\n *\n * @param string \$schema The schema.\n * @return int\n */");
		$this->assertSame('Count objects.', ToolDocblock::summary($lines));
		$this->assertSame(['schema' => 'The schema.'], ToolDocblock::params($lines));
	}//end testEndToEnd()

	/**
	 * A docblock the line splitter refuses has no lines, rather than one unsplit line.
	 *
	 * @return void
	 */
	public function testADocblockThatCannotBeSplitHasNoLines(): void {
		FunctionShadow::override('preg_split', static fn (array $args, callable $real): false => false);

		$this->assertSame([], ToolDocblock::lines("/**\n * List the objects.\n */"));
	}//end testADocblockThatCannotBeSplitHasNoLines()
}//end class
