<?php

/**
 * MappingTemplateEscapes::keepUnknown: which backslashes in a template survive Twig's string lexer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Twig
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

namespace OCA\OpenRegister\Tests\Unit\Twig;

use OCA\OpenRegister\Twig\MappingTemplateEscapes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each case is a template before and after keepUnknown().
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md#requirement-the-mapping-language-closes-twigs-traps
 */
class MappingTemplateEscapesTest extends TestCase {

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function templates(): array {
		return [
			'no backslash'               => ['plain {{ x }}', 'plain {{ x }}'],
			'text outside tags'          => ['a\\d {{ x }}', 'a\\d {{ x }}'],
			'comment'                    => ['{# a\\d #}x\\d', '{# a\\d #}x\\d'],
			'unterminated comment'       => ['{# open \\d', '{# open \\d'],
			'unknown in single quotes'   => ["{{ 'a\\d' }}", "{{ 'a\\\\d' }}"],
			'unknown in double quotes'   => ['{{ "a\\d" }}', '{{ "a\\\\d" }}'],
			'unknown in a block tag'     => ["{% set x = 'a\\d' %}", "{% set x = 'a\\\\d' %}"],
			'octal'                      => ["{{ 'q\\101' }}", "{{ 'q\\101' }}"],
			'eight is not octal'         => ["{{ 'q\\8' }}", "{{ 'q\\\\8' }}"],
			'hex'                        => ["{{ 'q\\x4f' }}", "{{ 'q\\x4f' }}"],
			'x without hex digit'        => ["{{ 'q\\xg' }}", "{{ 'q\\\\xg' }}"],
			'control letters'            => ["{{ 'a\\n\\t\\r\\f\\v' }}", "{{ 'a\\n\\t\\r\\f\\v' }}"],
			'escaped quote'              => ["{{ 'a\\'b\\d' }}", "{{ 'a\\'b\\\\d' }}"],
			'escaped backslash'          => ["{{ 'a\\\\d' }}", "{{ 'a\\\\d' }}"],
			'interpolation escape'       => ['{{ "a\\#{b}" }}', '{{ "a\\#{b}" }}'],
			'hash without brace'         => ["{{ 'a\\#x' }}", "{{ 'a\\\\#x' }}"],
			'backslash at the very end'  => ["{{ 'a\\", "{{ 'a\\"],
			'string closes, code again'  => ["{{ 'a' ~ x\\y }}", "{{ 'a' ~ x\\y }}"],
			'two tags'                   => ["{{ 'a\\d' }} {{ 'b\\e' }}", "{{ 'a\\\\d' }} {{ 'b\\\\e' }}"],
		];
	}

	#[DataProvider('templates')]
	public function testKeepUnknown(string $template, string $expected): void {
		$this->assertSame($expected, MappingTemplateEscapes::keepUnknown(code: $template));
	}
}
