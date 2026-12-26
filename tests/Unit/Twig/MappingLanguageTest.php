<?php

/**
 * The mapping language parts on a real Twig environment: ?? (MappingNullCoalesce, MappingNullCoalesceBinary), is defined (MappingDefinedTest), the loop key (MappingLoopKeyVisitor), the escapes (MappingLexer) and fail() (MappingRejected).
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

use OCA\OpenRegister\Twig\MappingDefinedTest;
use OCA\OpenRegister\Twig\MappingLanguageExtension;
use OCA\OpenRegister\Twig\MappingLexer;
use OCA\OpenRegister\Twig\MappingLoopKeyVisitor;
use OCA\OpenRegister\Twig\MappingNullCoalesce;
use OCA\OpenRegister\Twig\MappingNullCoalesceBinary;
use OCA\OpenRegister\Twig\MappingRejected;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;

/**
 * Renders templates the way MappingService builds its environment, without the sandbox.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md#requirement-the-mapping-language-closes-twigs-traps
 */
class MappingLanguageTest extends TestCase {

	private Environment $twig;

	protected function setUp(): void {
		$this->twig = new Environment(new ArrayLoader([]), ['autoescape' => false]);
		$this->twig->addExtension(new MappingLanguageExtension());
		$this->twig->setLexer(new MappingLexer(env: $this->twig));
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function render(string $template, array $context = []): string {
		return $this->twig->createTemplate($template)->render($context);
	}

	public function testTheExtensionRegistersTheMappingParsers(): void {
		$extension = new MappingLanguageExtension();

		$this->assertInstanceOf(MappingNullCoalesce::class, $extension->getExpressionParsers()[0]);
		$this->assertInstanceOf(MappingLoopKeyVisitor::class, $extension->getNodeVisitors()[0]);
		$this->assertSame(MappingDefinedTest::class, $extension->getTests()[0]->getNodeClass());
	}

	public function testTheCoalesceParserKeepsTwigsPrecedenceAndName(): void {
		$parser = new MappingNullCoalesce();

		$this->assertSame('??', $parser->getName());
		$this->assertSame(300, $parser->getPrecedence());
		$this->assertSame(\Twig\ExpressionParser\InfixAssociativity::Right, $parser->getAssociativity());
	}

	public function testCoalesceOnAMissingNameOrNullPathTakesTheDefault(): void {
		$this->assertSame('d', $this->render("{{ missing ?? 'd' }}"));
		$this->assertSame('d', $this->render("{{ a.b ?? 'd' }}", ['a' => ['b' => null]]));
	}

	public function testCoalesceOnAnExpressionUsesPhpNullCoalescing(): void {
		// A filter call is no name: the left side goes through MappingNullCoalesceBinary (PHP ??).
		$this->assertSame('d', $this->render("{{ ([null]|first) ?? 'd' }}"));
		$this->assertSame('ab', $this->render("{{ ('a' ~ 'b') ?? 'd' }}"));
		$this->assertSame('0', $this->render("{{ ([0]|first) ?? 'd' }}"));
	}

	public function testIsDefinedOnANameAsksWhetherItIsSet(): void {
		$this->assertSame('n', $this->render("{{ missing is defined ? 'y' : 'n' }}"));
		$this->assertSame('y', $this->render("{{ x is defined ? 'y' : 'n' }}", ['x' => null]));
	}

	public function testIsDefinedOnAnExpressionAsksWhetherItIsNotNull(): void {
		$this->assertSame('n', $this->render("{{ ([null]|first) is defined ? 'y' : 'n' }}"));
		$this->assertSame('y', $this->render("{{ ([1]|first) is defined ? 'y' : 'n' }}"));
		$this->assertSame('y', $this->render("{{ ('a' ~ 'b') is defined ? 'y' : 'n' }}"));
	}

	public function testALoopOverUnderscoreKeyStoresTheKeyAsTheMappingLoopKey(): void {
		$items = ['p' => 1, 'q' => 2];

		$this->assertSame('=1;=2;', $this->render('{% for _key, v in items %}{{ _key }}={{ v }};{% endfor %}', ['items' => $items]));
		$this->assertSame('p=1;q=2;', $this->render('{% for _key, v in items %}{{ ' . MappingLoopKeyVisitor::LOOP_KEY . ' }}={{ v }};{% endfor %}', ['items' => $items]));
	}

	public function testALoopWithItsOwnKeyNameIsLeftAlone(): void {
		$this->assertSame('p=1;', $this->render('{% for k, v in items %}{{ k }}={{ v }};{% endfor %}', ['items' => ['p' => 1]]));
	}

	public function testTheLexerKeepsAnUnknownEscapeAndDecodesKnownOnes(): void {
		$this->assertSame('a\\d', $this->render("{{ 'a\\d' }}"));
		$this->assertSame('a\\8', $this->render("{{ 'a\\8' }}"));
		$this->assertSame('a\\xg', $this->render("{{ 'a\\xg' }}"));
		$this->assertSame('aA', $this->render("{{ 'a\\101' }}"));
		$this->assertSame('aA', $this->render("{{ 'a\\x41' }}"));
		$this->assertSame("a\nb", $this->render("{{ 'a\\nb' }}"));
	}

	public function testFailRejectsWithItsReasonInsideTwigsError(): void {
		try {
			$this->render("{{ fail('no id') }}");
			$this->fail('fail() did not throw');
		} catch (RuntimeError $error) {
			$this->assertSame('no id', MappingRejected::foundIn($error)?->reason);
		}
	}

	public function testFailWithoutAUsableReasonUsesTheDefaultReason(): void {
		foreach (['', '   ', ['x']] as $reason) {
			try {
				MappingLanguageExtension::fail($reason);
			} catch (MappingRejected $rejected) {
				$this->assertSame('rejected by the mapping', $rejected->reason);
				$this->assertSame('Mapping rejected the item: rejected by the mapping', $rejected->getMessage());
			}
		}
	}

	public function testFoundInWalksThePreviousChainAndAnswersNullWithoutARejection(): void {
		$rejected = new MappingRejected(reason: 'deep');
		$wrapped  = new RuntimeException('outer', 0, new RuntimeException('middle', 0, $rejected));

		$this->assertSame($rejected, MappingRejected::foundIn($wrapped));
		$this->assertSame($rejected, MappingRejected::foundIn($rejected));
		$this->assertNull(MappingRejected::foundIn(new RuntimeException('plain')));
	}

	public function testMergeJoinsListsAndReplacesMappings(): void {
		$this->assertSame([1, 2, 3], MappingLanguageExtension::merge([1], [2, 3]));
		$this->assertSame(['a' => 2, 'b' => 3], MappingLanguageExtension::merge(['a' => 1], ['a' => 2, 'b' => 3]));
		$this->assertSame([1], MappingLanguageExtension::merge(null, new \ArrayIterator([1])));
	}

	public function testMergeRefusesAScalar(): void {
		$this->expectException(RuntimeError::class);
		MappingLanguageExtension::merge('text', []);
	}

	public function testTheBinaryCompilesToPhpNullCoalescing(): void {
		$twig = new Environment(new ArrayLoader(['binary' => "{{ ([0]|first) ?? 'd' }}"]));
		$twig->addExtension(new MappingLanguageExtension());

		$compiled = $twig->compileSource($twig->getLoader()->getSourceContext('binary'));

		// MappingNullCoalesceBinary emits a bare PHP ??, not Twig's defined-test ternary.
		$this->assertStringContainsString('[0]) ?? "d")', $compiled);
	}
}
