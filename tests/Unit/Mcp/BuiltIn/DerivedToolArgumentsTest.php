<?php

/**
 * The arguments of a schema-derived MCP tool: the page window, the field projection, the declared filters and required parameters.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use InvalidArgumentException;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedSearchPage;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolArguments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/ai-mcp/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedSearchPage::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolArguments::class)]
final class DerivedToolArgumentsTest extends TestCase {

	private DerivedToolArguments $arguments;

	/**
	 * Set up the subject; it has no collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->arguments = new DerivedToolArguments();
	}//end setUp()

	/**
	 * Arguments and the page and page size they give.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: int, 2: int}>
	 */
	public static function pages(): array {
		return [
			'defaults' => [[], 1, 20],
			'given' => [['page' => 3, 'pageSize' => 50], 3, 50],
			'numeric strings' => [['page' => '2', 'pageSize' => '10'], 2, 10],
			'page below one' => [['page' => 0, 'pageSize' => 5], 1, 5],
			'negative page' => [['page' => -4], 1, 20],
			'size below one' => [['pageSize' => 0], 1, 20],
			'size over maximum' => [['pageSize' => 500], 1, 100],
			'size at maximum' => [['pageSize' => 100], 1, 100],
		];
	}//end pages()

	/**
	 * The page is at least 1; the size defaults to 20 and is capped at 100.
	 *
	 * @param array<string, mixed> $arguments The tool arguments.
	 * @param int $page The expected page.
	 * @param int $pageSize The expected page size.
	 *
	 * @return void
	 */
	#[DataProvider('pages')]
	public function testThePageIsAtLeastOneAndTheSizeIsCapped(array $arguments, int $page, int $pageSize): void {
		$window = $this->arguments->page(arguments: $arguments);

		$this->assertSame([$page, $pageSize], [$window->page, $window->pageSize]);
	}//end testThePageIsAtLeastOneAndTheSizeIsCapped()

	/**
	 * The window config carries the limit, the offset, the filters and the calculations extension.
	 *
	 * @return void
	 */
	public function testWindowConfig(): void {
		$config = $this->arguments->windowConfig(window: new DerivedSearchPage(page: 3, pageSize: 25), filters: ['status' => 'open']);

		$this->assertSame(['limit' => 25, 'offset' => 50, 'filters' => ['status' => 'open'], 'extend' => ['calculations']], $config);
	}//end testWindowConfig()

	/**
	 * Only a non-empty field list is projected.
	 *
	 * @return void
	 */
	public function testFieldsProjection(): void {
		$this->assertSame(['fields' => ['name', 'id']], $this->arguments->fieldsProjection(arguments: ['fields' => ['name', 'id']]));
		$this->assertSame([], $this->arguments->fieldsProjection(arguments: ['fields' => []]));
		$this->assertSame([], $this->arguments->fieldsProjection(arguments: ['fields' => 'name']));
		$this->assertSame([], $this->arguments->fieldsProjection(arguments: []));
	}//end testFieldsProjection()

	/**
	 * Declared filters pass through; none is an empty set.
	 *
	 * @return void
	 */
	public function testDeclaredFiltersPass(): void {
		$this->assertSame(['status' => 'open'], $this->arguments->filters(declared: ['status', 'type'], arguments: ['filters' => ['status' => 'open']]));
		$this->assertSame([], $this->arguments->filters(declared: ['status'], arguments: []));
	}//end testDeclaredFiltersPass()

	/**
	 * An undeclared filter is refused, naming it and the declared ones.
	 *
	 * @return void
	 */
	public function testUndeclaredFilterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Undeclared search filter "owner". Declared filters: [status, type].');

		$this->arguments->filters(declared: ['status', 'type'], arguments: ['filters' => ['status' => 'open', 'owner' => 'me']]);
	}//end testUndeclaredFilterIsRefused()

	/**
	 * Filters that are not an object are refused.
	 *
	 * @return void
	 */
	public function testFiltersMustBeAnObject(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`filters` must be an object.');

		$this->arguments->filters(declared: ['status'], arguments: ['filters' => 'status=open']);
	}//end testFiltersMustBeAnObject()

	/**
	 * A present parameter passes; a missing or null one is refused by name.
	 *
	 * @return void
	 */
	public function testRequireParam(): void {
		$this->arguments->requireParam(arguments: ['id' => 'x'], param: 'id');

		try {
			$this->arguments->requireParam(arguments: ['id' => null], param: 'id');
			$this->fail('A null parameter was accepted.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('Missing required parameter: id', $e->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$this->arguments->requireParam(arguments: [], param: 'uuid');
	}//end testRequireParam()
}//end class
