<?php

/**
 * Direct tests for ToolDeclarationCheck::unrecognised(): the first unknown scope, reach or annotation of an #[McpTool].
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCA\OpenRegister\Mcp\AttributeToolScanner;
use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator;
use OCA\OpenRegister\Mcp\ToolDeclarationCheck;
use OCA\OpenRegister\Service\Capability\ToolReachLevels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Mcp\ToolDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Attribute\McpTool::class)]
final class ToolDeclarationCheckTest extends TestCase {

	/**
	 * Declarations with nothing unknown.
	 *
	 * @return array<string, array{0: McpTool}>
	 */
	public static function recognised(): array {
		return [
			'nothing declared' => [new McpTool()],
			'every scope'      => [new McpTool(scope: 'delete')],
			'a reach'          => [new McpTool(scope: 'read', reach: ToolReachLevels::ORDER[0])],
			'free annotations' => [new McpTool(annotations: ['category' => 'zaken', 'weight' => 3, 'beta' => true, 'ratio' => 0.5])],
		];
	}//end recognised()

	/**
	 * A declaration with only known values has nothing unrecognised.
	 *
	 * @param McpTool $tool The declaration.
	 *
	 * @return void
	 */
	#[DataProvider('recognised')]
	public function testAKnownDeclarationHasNothingUnrecognised(McpTool $tool): void {
		$this->assertNull(ToolDeclarationCheck::unrecognised($tool));
	}//end testAKnownDeclarationHasNothingUnrecognised()

	/**
	 * An unknown scope is named with the allowed scopes, ahead of a bad reach.
	 *
	 * @return void
	 */
	public function testAnUnknownScopeComesFirst(): void {
		$this->assertSame(
			['key' => 'scope', 'value' => 'Read', 'allowed' => McpAnnotationValidator::SCOPES],
			ToolDeclarationCheck::unrecognised(new McpTool(scope: 'Read', reach: 'galaxy', annotations: ['' => 1]))
		);
	}//end testAnUnknownScopeComesFirst()

	/**
	 * An unknown reach is named with the allowed reach levels, ahead of a bad annotation.
	 *
	 * @return void
	 */
	public function testAnUnknownReachComesSecond(): void {
		$this->assertSame(
			['key' => 'reach', 'value' => 'galaxy', 'allowed' => ToolReachLevels::ORDER],
			ToolDeclarationCheck::unrecognised(new McpTool(scope: 'read', reach: 'galaxy', annotations: ['' => 1]))
		);
	}//end testAnUnknownReachComesSecond()

	/**
	 * Malformed annotation entries and the key each is reported under.
	 *
	 * @return array<string, array{0: array<mixed>, 1: string}>
	 */
	public static function malformedAnnotations(): array {
		return [
			'integer key'               => [[0 => 'x'], '0'],
			'blank key'                 => [['  ' => 'x'], '  '],
			'array value'               => [['tags' => ['a']], 'tags'],
			'null value'                => [['note' => null], 'note'],
			'reserved hint key'         => [['readOnlyHint' => true], 'readOnlyHint'],
			'reserved key, other case'  => [['TITLE' => 'x'], 'TITLE'],
			'reserved key, padded'      => [[' openWorldHint ' => false], ' openWorldHint '],
			'first bad one is reported' => [['ok' => 1, 'bad' => [], 'title' => 'x'], 'bad'],
		];
	}//end malformedAnnotations()

	/**
	 * A malformed annotation is reported by its key with a description of what is allowed.
	 *
	 * @param array<mixed> $annotations The declared annotations.
	 * @param string       $key         The key reported.
	 *
	 * @return void
	 */
	#[DataProvider('malformedAnnotations')]
	public function testAMalformedAnnotationIsReported(array $annotations, string $key): void {
		$this->assertSame(
			[
				'key'     => 'annotations',
				'value'   => $key,
				'allowed' => [
					'non-empty string key => scalar value, other than the MCP hint keys '
					. implode(', ', AttributeToolScanner::RESERVED_ANNOTATION_KEYS),
				],
			],
			ToolDeclarationCheck::unrecognised(new McpTool(annotations: $annotations))
		);
	}//end testAMalformedAnnotationIsReported()
}//end class
