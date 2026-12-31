<?php

/**
 * Tests for the descriptor keys an author declares on #[McpTool].
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCA\OpenRegister\Mcp\Attribute\McpToolTitle;
use OCA\OpenRegister\Mcp\ToolDescriptorExtras;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Methods carrying, or not carrying, a declared tool title.
 */
final class ToolDescriptorExtrasFixture {

	/**
	 * A tool with a human title.
	 *
	 * @return void
	 */
	#[McpToolTitle(title: '  List cases  ')]
	public function titled(): void {
	}//end titled()

	/**
	 * A tool with a blank title.
	 *
	 * @return void
	 */
	#[McpToolTitle(title: '   ')]
	public function blank(): void {
	}//end blank()

	/**
	 * A tool without a title.
	 *
	 * @return void
	 */
	public function untitled(): void {
	}//end untitled()
}//end class

/**
 * Only what the author declared is forwarded, in descriptor order; nothing is inferred.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
#[CoversClass(ToolDescriptorExtras::class)]
#[UsesClass(McpTool::class)]
#[UsesClass(McpToolTitle::class)]
final class ToolDescriptorExtrasTest extends TestCase {

	/**
	 * One of the fixture's methods.
	 *
	 * @param string $name The method name.
	 *
	 * @return ReflectionMethod The method.
	 */
	private static function method(string $name): ReflectionMethod {
		return new ReflectionMethod(ToolDescriptorExtrasFixture::class, $name);
	}//end method()

	/**
	 * An attribute that declares nothing forwards nothing: no hint, scope, taxonomy or title is invented.
	 *
	 * @return void
	 */
	public function testNothingDeclaredForwardsNothing(): void {
		self::assertSame([], ToolDescriptorExtras::of(new McpTool(), self::method('untitled')));
	}//end testNothingDeclaredForwardsNothing()

	/**
	 * Every declared key is forwarded in descriptor order: hints, scope, subject, reach, action, annotations, title.
	 *
	 * @return void
	 */
	public function testEveryDeclaredKeyIsForwardedInDescriptorOrder(): void {
		$attribute = new McpTool(
			readOnlyHint: true,
			destructiveHint: false,
			idempotentHint: true,
			scope: 'objects:read',
			subject: 'case',
			action: 'list',
			reach: 'own',
			annotations: ['audience' => 'staff']
		);

		$extras = ToolDescriptorExtras::of($attribute, self::method('titled'));

		self::assertSame(
			[
				'readOnlyHint' => true,
				'destructiveHint' => false,
				'idempotentHint' => true,
				'scope' => 'objects:read',
				'subject' => 'case',
				'reach' => 'own',
				'action' => 'list',
				'annotations' => ['audience' => 'staff'],
				'title' => 'List cases',
			],
			$extras
		);
	}//end testEveryDeclaredKeyIsForwardedInDescriptorOrder()

	/**
	 * A false hint is a declaration and is kept; an unset one is left out.
	 *
	 * @return void
	 */
	public function testAFalseHintIsKeptAndAnUnsetOneLeftOut(): void {
		self::assertSame(['destructiveHint' => false], ToolDescriptorExtras::of(new McpTool(destructiveHint: false), self::method('untitled')));
	}//end testAFalseHintIsKeptAndAnUnsetOneLeftOut()

	/**
	 * A blank subject, action or title is no declaration; an empty scope is still a declared scope.
	 *
	 * @return void
	 */
	public function testBlankTextIsNoDeclarationButAnEmptyScopeIs(): void {
		$extras = ToolDescriptorExtras::of(new McpTool(scope: '', subject: '  ', action: ''), self::method('blank'));

		self::assertSame(['scope' => ''], $extras);
	}//end testBlankTextIsNoDeclarationButAnEmptyScopeIs()
}//end class
