<?php

/**
 * FlowTemplateExpressionCheck: expressions in OpenRegister node templates are refused at save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowTemplateExpressionCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTemplateExpressionCheck::class)]
final class FlowTemplateExpressionCheckTest extends TestCase {

	/**
	 * Expressions the placeholder renderer would leave as literal text.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function expressions(): array {
		return [
			'ternary'     => ["{{ fields.done ? 'closed' : 'open' }}"],
			'filter'      => ['{{ fields.summary|upper }}'],
			'call'        => ['{{ date(fields.created) }}'],
			'comparison'  => ['{{ fields.points == 3 }}'],
			'concatenate' => ["{{ fields.key ~ '-x' }}"],
			'block tag'   => ['{% if fields.done %}closed{% endif %}'],
			'comment tag' => ['{# note #}'],
		];
	}//end expressions()

	/**
	 * An expression in an OpenRegister node's config is refused, naming the node and the key.
	 *
	 * @param string $template The configured value.
	 *
	 * @return void
	 */
	#[DataProvider('expressions')]
	public function testAnExpressionIsRefusedNamingNodeAndKey(string $template): void {
		$nodes = [
			['id' => 'n1', 'type' => 'openregister.object-write', 'config' => ['fields' => ['status' => $template]]],
		];

		try {
			(new FlowTemplateExpressionCheck())->check(nodes: $nodes);
			$this->fail('an expression must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString(needle: '"n1" (openregister.object-write)', haystack: $e->getMessage());
			$this->assertStringContainsString(needle: 'config "fields.status"', haystack: $e->getMessage());
		}
	}//end testAnExpressionIsRefusedNamingNodeAndKey()

	/**
	 * Plain paths, inline or whole, and text without placeholders pass.
	 *
	 * @return void
	 */
	public function testPlainPathsPass(): void {
		$nodes = [
			[
				'id'     => 'n1',
				'type'   => 'openregister.object-write',
				'config' => [
					'fields' => ['title' => '{{ fields.summary }}', 'key' => 'JIRA-{{key}}', 'n' => 3, 'none' => null],
					'note'   => 'Is this done? Yes (mostly).',
					'meta'   => ['@self' => '{{ @self.id }}'],
				],
			],
		];

		(new FlowTemplateExpressionCheck())->check(nodes: $nodes);
		$this->addToAssertionCount(count: 1);
	}//end testPlainPathsPass()

	/**
	 * Other apps' nodes and the code node are not checked: their config is not rendered by this engine.
	 *
	 * @return void
	 */
	public function testOtherAppsAndTheCodeNodeAreNotChecked(): void {
		$nodes = [
			['id' => 'a', 'type' => 'openconnector.source-call', 'config' => ['body' => "{{ a ? 'x' : 'y' }}"]],
			['id' => 'b', 'type' => 'openregister.code', 'config' => ['source' => 'return x == 1 ? "{{(a)}}" : 0;']],
			'not a node',
			['id' => 'c'],
		];

		(new FlowTemplateExpressionCheck())->check(nodes: $nodes);
		$this->addToAssertionCount(count: 1);
	}//end testOtherAppsAndTheCodeNodeAreNotChecked()
}//end class
