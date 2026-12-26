<?php

/**
 * MappingRuleShape: which rule templates are one expression whose native value a rule keeps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\MappingRuleShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
class MappingRuleShapeTest extends TestCase {

	/**
	 * @return array<string, array{string, ?string}>
	 */
	public static function rules(): array {
		return [
			'a name'                    => ['{{ items }}', 'items'],
			'a dotted path'             => ['{{ order.lines.0.price }}', 'order.lines.0.price'],
			'a bracket path'            => ["{{ order['total'] }}", "order['total']"],
			'a numeric bracket'         => ['{{ lines[0] }}', 'lines[0]'],
			'trim markers and padding'  => ['  {{- items -}}  ', 'items'],
			'a whole function call'     => ['{{ json_decode(raw) }}', 'json_decode(raw)'],
			'a nested call'             => ['{{ f(g(x), y) }}', 'f(g(x), y)'],
			'a call then more'          => ['{{ f(x) ~ "s" }}', null],
			'a call never closed'       => ['{{ f(x }}', null],
			'text around it'            => ['Hi {{ name }}', null],
			'two expressions'           => ['{{ a }}{{ b }}', null],
			'a block tag'               => ['{{ a }}{% if b %}{% endif %}', null],
			'a filter'                  => ['{{ name|upper }}', null],
			'a literal'                 => ['{{ "text" }}', null],
			'a number'                  => ['{{ 3 }}', null],
			'an operator'               => ['{{ a + b }}', null],
			'a path ending on a dot'    => ['{{ a. }}', null],
			'a bracket on a name'       => ['{{ a[b] }}', null],
			'an unclosed bracket'       => ["{{ a['b' }}", null],
			'plain text'                => ['plain', null],
			'a syntax error'            => ['{{ "open }}', null],
			'an empty expression'       => ['{{ }}', null],
		];
	}

	#[DataProvider('rules')]
	public function testExpressionOf(string $template, ?string $expected): void {
		$this->assertSame($expected, (new MappingRuleShape())->expressionOf(new Environment(new ArrayLoader([])), $template));
	}

	public function testTheAnswerIsRememberedPerTemplate(): void {
		$shape = new MappingRuleShape();
		$twig  = $this->getMockBuilder(Environment::class)->setConstructorArgs([new ArrayLoader([])])->onlyMethods(['tokenize'])->getMock();
		$twig->expects($this->once())->method('tokenize')->willReturnCallback(
			static fn ($source) => (new Environment(new ArrayLoader([])))->tokenize($source)
		);

		$this->assertSame('a', $shape->expressionOf($twig, '{{ a }}'));
		$this->assertSame('a', $shape->expressionOf($twig, '{{ a }}'));
	}
}
