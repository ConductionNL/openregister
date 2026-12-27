<?php

/**
 * The mapping engine traps of finding 23, one regression per trap, and fail().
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

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Twig\MappingTemplateEscapes;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each test names the trap it closes; each failed on the engine before the fix.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
class MappingServiceEngineTrapsTest extends TestCase {

	private MappingService $service;

	protected function setUp(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$this->service = new MappingService($this->createMock(MappingMapperInterface::class), $factory, $this->createMock(LoggerInterface::class));
	}

	/**
	 * @param array<string, mixed> $rules
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $cast
	 *
	 * @return array<string, mixed>
	 */
	private function map(array $rules, array $input, array $cast = []): array {
		$mapping = new Mapping();
		$mapping->setName('traps');
		$mapping->setSlug('traps');
		$mapping->setMapping($rules);
		$mapping->setUnset([]);
		$mapping->setCast($cast);
		$mapping->setPassThrough(false);

		return $this->service->executeMapping($mapping, $input);
	}

	/**
	 * One rule's rendered value.
	 *
	 * @param string               $template The rule.
	 * @param array<string, mixed> $input    The input.
	 *
	 * @return mixed The value.
	 */
	private function render(string $template, array $input): mixed {
		return $this->map(['v' => $template], $input)['v'] ?? null;
	}

	public function testANestedListLiteralIsAValueNotAPath(): void {
		$out = $this->map(['labels' => [['name' => 'bug'], ['name' => 'p1']], 'flags' => ['a', ['b']]], ['name' => 'x']);

		$this->assertSame([['name' => 'bug'], ['name' => 'p1']], $out['labels']);
		$this->assertSame(['a', ['b']], $out['flags']);
	}

	public function testAStringRuleThatIsAPathStillReadsTheInput(): void {
		$this->assertSame('Delft', $this->map(['city' => 'address.city'], ['address' => ['city' => 'Delft']])['city']);
	}

	public function testRenderedTextKeepsItsEntities(): void {
		$this->assertSame('R&amp;D, 1 &lt; 2', $this->render('{{ title }}, 1 &lt; 2', ['title' => 'R&amp;D']));
	}

	public function testDecodingEntitiesIsOptInThroughTheHtmlDecodeCast(): void {
		$out = $this->map(['t' => '{{ title }} rules'], ['title' => 'R&amp;D'], ['t' => 'htmlDecode']);

		$this->assertSame('R&D rules', $out['t']);
	}

	public function testJsonToArrayKeepsEntitiesInsideValidJson(): void {
		$out = $this->map(['body' => 'raw'], ['raw' => '{"text":"Tom &amp; Jerry"}'], ['body' => 'jsonToArray']);

		$this->assertSame(['text' => 'Tom &amp; Jerry'], $out['body']);
	}

	public function testJsonToArrayStillReadsEntityEncodedJson(): void {
		$out = $this->map(['body' => 'raw'], ['raw' => '{&quot;a&quot;:1}'], ['body' => 'jsonToArray']);

		$this->assertSame(['a' => 1], $out['body']);
	}

	public function testRenderTemplateStringKeepsEntities(): void {
		$this->assertSame('/search?q=a&amp;b', $this->service->renderTemplateString('/search?q={{ q }}', ['q' => 'a&amp;b']));
	}

	public function testIsDefinedWorksOnAFilteredExpression(): void {
		$template = '{{ (labels|first) is defined ? "yes" : "no" }}|{{ (missing|default(null)) is defined ? "yes" : "no" }}';

		$this->assertSame('yes|no', $this->render($template, ['labels' => ['bug']]));
	}

	public function testIsDefinedStillWorksOnAPlainVariable(): void {
		$this->assertSame('yes|no', $this->render('{{ a is defined ? "yes" : "no" }}|{{ b is defined ? "yes" : "no" }}', ['a' => null]));
	}

	public function testNullCoalesceWorksOnAComplexLeftSide(): void {
		$template = '{{ (labels|first) ?? "none" }}|{{ (missing|default(null)) ?? "none" }}|{{ ("a" ~ "b") ?? "none" }}';

		$this->assertSame('bug|none|ab', $this->render($template, ['labels' => ['bug']]));
	}

	public function testNullCoalesceOnAPlainVariableIsUnchanged(): void {
		$this->assertSame('x|fallback|fallback', $this->render('{{ a ?? "fallback" }}|{{ b ?? "fallback" }}|{{ c.d ?? "fallback" }}', ['a' => 'x']));
	}

	public function testMergeKeepsNumericKeysOfAMap(): void {
		$this->assertSame(
			['10' => 'a', '20' => 'b', '30' => 'c'],
			$this->map(['v' => '{{ structured(ids|merge({"30": "c"})) }}'], ['ids' => ['10' => 'a', '20' => 'b']])['v']
		);
	}

	public function testMergeStillAppendsTwoLists(): void {
		$this->assertSame(['a', 'b', 'c'], $this->map(['v' => '{{ structured(["a", "b"]|merge(["c"])) }}'], [])['v']);
	}

	public function testMergeOverwritesAKeyFromTheRight(): void {
		$this->assertSame(['a' => 1, 'b' => 3], $this->map(['v' => '{{ structured({"a": 1, "b": 2}|merge({"b": 3})) }}'], [])['v']);
	}

	public function testThereAreStringAndNumberTests(): void {
		$template = '{{ s is string ? 1 : 0 }}{{ n is string ? 1 : 0 }}{{ n is number ? 1 : 0 }}{{ f is number ? 1 : 0 }}{{ s is number ? 1 : 0 }}';

		$this->assertSame('10110', $this->render($template, ['s' => '12', 'n' => 12, 'f' => 1.5]));
	}

	public function testMatchesKeepsTheBackslashesOfItsPattern(): void {
		$template = '{{ code matches "/^\d+\.\d+$/" ? "version" : "other" }}|{{ other matches \'/^\d+$/\' ? "digits" : "other" }}';

		$this->assertSame('version|other', $this->render($template, ['code' => '12.5', 'other' => 'ddd']));
	}

	public function testKnownEscapesKeepTheirMeaning(): void {
		$this->assertSame("a\tb\\c", $this->render('{{ "a\tb\\\\c" }}', []));
	}

	public function testTheEscapeRewriteLeavesTextOutsideBlocksAlone(): void {
		$this->assertSame('\d {{ "\\\\d" }} {# \d #}', MappingTemplateEscapes::keepUnknown('\d {{ "\d" }} {# \d #}'));
	}

	public function testAnInputKeyFieldSurvivesALoop(): void {
		$template = '{{ _key }}:{% for v in list %}{{ _key }}{% endfor %}:{% for k, v in list %}{{ k }}{% endfor %}';

		$this->assertSame('K-7:K-7K-7:01', $this->render($template, ['_key' => 'K-7', 'list' => ['a', 'b']]));
	}

	public function testFailRejectsTheItemWithItsReason(): void {
		$out = $this->map(
			['id' => 'id', 'status' => '{% if status not in ["open", "closed"] %}{{ fail("unknown status " ~ status) }}{% endif %}{{ status }}'],
			['id' => 7, 'status' => 'weird']
		);

		$this->assertSame([MappingService::REJECTED => ['reason' => 'unknown status weird', 'mapping' => 'traps']], $out);
	}

	public function testFailInASingleExpressionRuleRejectsAsWell(): void {
		$out = $this->map(['v' => '{{ fail("no project") }}'], []);

		$this->assertSame('no project', $out[MappingService::REJECTED]['reason']);
	}

	public function testAnItemThatPassesIsMappedAsUsual(): void {
		$out = $this->map(['status' => '{% if status not in ["open"] %}{{ fail("no") }}{% endif %}{{ status }}'], ['status' => 'open']);

		$this->assertSame(['status' => 'open'], $out);
	}

	public function testFailWithoutAReasonStillSaysItRejected(): void {
		$this->assertSame('rejected by the mapping', $this->map(['v' => '{{ fail() }}'], [])[MappingService::REJECTED]['reason']);
	}

	public function testAListMappingRejectsOnlyTheFailingItems(): void {
		$mapping = new Mapping();
		$mapping->setName('list');
		$mapping->setMapping(['n' => '{% if n > 1 %}{{ fail("too big") }}{% endif %}{{ n }}']);
		$mapping->setUnset([]);
		$mapping->setCast([]);
		$mapping->setPassThrough(false);

		$out = $this->service->executeListMapping($mapping, [['n' => 1], ['n' => 2]]);

		$this->assertSame(['n' => '1'], $out[0]);
		$this->assertSame('too big', $out[1][MappingService::REJECTED]['reason']);
	}
}
