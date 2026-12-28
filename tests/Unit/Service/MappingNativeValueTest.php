<?php

/**
 * MappingNativeValue: a single-expression rule's value is captured in its native type.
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

use ArrayObject;
use JsonSerializable;
use OCA\OpenRegister\Service\MappingNativeValue;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

/**
 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
class MappingNativeValueTest extends TestCase {

	private MappingNativeValue $native;

	private Environment $twig;

	protected function setUp(): void {
		$this->native = new MappingNativeValue();
		$this->twig   = new Environment(new ArrayLoader([]), ['autoescape' => false]);
		$this->twig->addFunction($this->native->captureFunction());
		$this->twig->addFunction(new TwigFunction('boom', static function (): never {
			throw new RuntimeException('boom');
		}));
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function evaluate(string $rule, array $context, bool $keepScalars = true): mixed {
		$expression = $this->native->expressionOf($this->twig, $rule);
		$this->assertNotNull($expression, $rule.' is one expression');
		$template = $this->twig->createTemplate($this->native->capturingTemplate($expression));

		$value = $this->native->evaluate($template, $context);
		if ($keepScalars === true) {
			return $value;
		}

		return $this->native->scalarsAsText($value);
	}

	public function testTheCapturingTemplateWrapsTheExpression(): void {
		$this->assertSame('{{ __mapping_value(a.b) }}', $this->native->capturingTemplate('a.b'));
		$this->assertSame(MappingNativeValue::CAPTURE_FUNCTION, $this->native->captureFunction()->getName());
		$this->assertNull($this->native->expressionOf($this->twig, 'Hi {{ a }}'));
	}

	public function testAListAndANumberKeepTheirType(): void {
		$this->assertSame([1, 2], $this->evaluate('{{ items }}', ['items' => [1, 2]]));
		$this->assertSame(5, $this->evaluate('{{ n }}', ['n' => 5]));
		$this->assertTrue($this->evaluate('{{ flag }}', ['flag' => true]));
		$this->assertNull($this->evaluate('{{ none }}', ['none' => null]));
	}

	public function testScalarsAsTextKeepsAnArrayAndTextualisesAScalar(): void {
		$this->assertSame(['a' => [1]], $this->native->scalarsAsText(['a' => [1]]));
		$this->assertSame('2.5', $this->native->scalarsAsText(2.5));
		$this->assertSame('', $this->native->scalarsAsText(null));
	}

	public function testWithoutKeepingScalarsAScalarBecomesItsText(): void {
		$this->assertSame('5', $this->evaluate('{{ n }}', ['n' => 5], false));
		$this->assertSame('1', $this->evaluate('{{ flag }}', ['flag' => true], false));
		$this->assertSame('', $this->evaluate('{{ flag }}', ['flag' => false], false));
		$this->assertSame('', $this->evaluate('{{ none }}', ['none' => null], false));
		$this->assertSame(['a'], $this->evaluate('{{ items }}', ['items' => ['a']], false));
	}

	public function testTextHasItsEntitiesDecoded(): void {
		$this->assertSame('a & b', $this->evaluate('{{ t }}', ['t' => 'a &amp; b']));
	}

	public function testAJsonSerializableOrPlainObjectBecomesItsArray(): void {
		$serializable = new class implements JsonSerializable {
			public function jsonSerialize(): mixed {
				return ['id' => 7];
			}
		};

		$this->assertSame(['id' => 7], $this->evaluate('{{ o }}', ['o' => $serializable]));
		$this->assertSame(['x' => 1], $this->evaluate('{{ o }}', ['o' => (object)['x' => 1]]));
	}

	public function testAnyOtherObjectIsRefused(): void {
		$this->expectException(\UnexpectedValueException::class);
		$this->expectExceptionMessage('The expression returned a ArrayObject object');

		$this->evaluate('{{ o }}', ['o' => new ArrayObject([])]);
	}

	public function testAFailingRenderLeavesNoCaptureBehind(): void {
		$throws = $this->twig->createTemplate('{{ boom() }}');

		try {
			$this->native->evaluate($throws, [], true);
			$this->fail('the render did not throw');
		} catch (RuntimeError) {
			$this->addToAssertionCount(1);
		}

		$this->assertSame([1], $this->evaluate('{{ items }}', ['items' => [1]]));
	}

	public function testACaptureOutsideAnEvaluationIsIgnored(): void {
		$this->assertSame('', $this->native->capture('stray'));
		$this->assertSame(3, $this->evaluate('{{ n }}', ['n' => 3]));
	}

	public function testOnlyStructuredOfSomethingIsExplicit(): void {
		$this->assertTrue($this->native->isExplicit('structured(items)'));
		$this->assertTrue($this->native->isExplicit('structured (items)'));
		$this->assertFalse($this->native->isExplicit('items'));
		$this->assertFalse($this->native->isExplicit('unstructured(items)'));
	}
}
