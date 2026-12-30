<?php

/**
 * The CI lint configuration (.spectral.yml) agrees with {@see \OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A deviation is declared in the catalogue and nowhere else (design D-4).
 *
 * The CI lint turns a vendored ruleset rule off only where the catalogue
 * declares a deviation for it, and every declared deviation is off in the
 * lint, so the two can never disagree about which rules Open Register breaks
 * on purpose. The rules main does not pass yet are warnings, never off.
 *
 * @spec openspec/changes/archive/2026-11-30-api-nl-design-rules-conformance/tasks.md#task-6.1
 */
#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
class SpectralRulesetAgreesWithCatalogueTest extends TestCase {

	/**
	 * Which vendored Spectral rules implement each rule the catalogue declares a deviation for.
	 *
	 * @var array<string, list<string>>
	 */
	private const DEVIATION_RULES = [
		'/core/uri-version'           => ['nlgov:include-major-version-in-uri'],
		'/core/query-keys-camel-case' => ['nlgov:query-keys-camel-case'],
	];

	/**
	 * The vendored ruleset, relative to the repository root.
	 */
	private const VENDORED_RULESET = 'tests/oas/adr-ruleset-2.2.1.yaml';

	/**
	 * The repository root.
	 *
	 * @return string The absolute path.
	 */
	private function root(): string {
		return dirname(__DIR__, 4);
	}//end root()

	/**
	 * The parsed .spectral.yml.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private function spectral(): array {
		$parsed = Yaml::parseFile($this->root().'/.spectral.yml');
		$this->assertIsArray($parsed);

		return $parsed;
	}//end spectral()

	/**
	 * The names of the rules .spectral.yml sets to the given severity.
	 *
	 * @param string $severity The severity, such as "off" or "warn".
	 *
	 * @return list<string> The rule names.
	 */
	private function rulesAt(string $severity): array {
		$rules = $this->spectral()['rules'] ?? [];
		$this->assertIsArray($rules);

		$names = [];
		foreach ($rules as $name => $value) {
			if ($value === $severity) {
				$names[] = (string) $name;
			}
		}

		sort($names);

		return $names;
	}//end rulesAt()

	/**
	 * The catalogue rule ids that carry a declared deviation.
	 *
	 * @return list<string> The rule ids.
	 */
	private function declaredDeviations(): array {
		$ids = [];
		foreach (NlGovRuleCatalogue::rules() as $rule) {
			if ($rule['deviation'] !== null) {
				$ids[] = $rule['id'];
			}
		}

		sort($ids);

		return $ids;
	}//end declaredDeviations()

	/**
	 * The lint extends Spectral's own rules and the vendored ruleset, in that order.
	 *
	 * The vendored ruleset must come last: extending spectral:oas after it would
	 * reset its errors (path-keys-no-trailing-slash among them) to Spectral's
	 * default warnings.
	 *
	 * @return void
	 */
	public function testTheLintExtendsTheVendoredRulesetLast(): void {
		$this->assertSame(['spectral:oas', './'.self::VENDORED_RULESET], $this->spectral()['extends'] ?? null);
		$this->assertFileExists($this->root().'/'.self::VENDORED_RULESET);
	}//end testTheLintExtendsTheVendoredRulesetLast()

	/**
	 * The vendored file is the ruleset version the catalogue is pinned to.
	 *
	 * @return void
	 */
	public function testTheVendoredRulesetIsTheCataloguesVersion(): void {
		$text = (string) file_get_contents($this->root().'/'.self::VENDORED_RULESET);

		$this->assertStringContainsString(
			'/publicatie/api/adr/'.NlGovRuleCatalogue::RULESET_VERSION.'/media/linter.yaml',
			$text
		);
		$this->assertStringEndsWith(NlGovRuleCatalogue::RULESET_VERSION.'.yaml', self::VENDORED_RULESET);
	}//end testTheVendoredRulesetIsTheCataloguesVersion()

	/**
	 * Every deviation the catalogue declares has its Spectral rules named here.
	 *
	 * A new deviation in the catalogue fails this until its rules are mapped and
	 * turned off in the lint; a removed one fails it until the lint turns them on.
	 *
	 * @return void
	 */
	public function testEveryDeclaredDeviationIsMapped(): void {
		$mapped = array_keys(self::DEVIATION_RULES);
		sort($mapped);

		$this->assertSame($this->declaredDeviations(), $mapped);
	}//end testEveryDeclaredDeviationIsMapped()

	/**
	 * The lint turns off exactly the rules of the declared deviations, and nothing else.
	 *
	 * @return void
	 */
	public function testOnlyTheDeclaredDeviationsAreOff(): void {
		$expected = array_merge(...array_values(self::DEVIATION_RULES));
		sort($expected);

		$this->assertSame($expected, $this->rulesAt(severity: 'off'));
	}//end testOnlyTheDeclaredDeviationsAreOff()

	/**
	 * Each mapped rule exists in the vendored ruleset, directly under the comment naming its rule id.
	 *
	 * @return void
	 */
	public function testEachMappedRuleImplementsItsRuleId(): void {
		$lines = file($this->root().'/'.self::VENDORED_RULESET, FILE_IGNORE_NEW_LINES);
		$this->assertIsArray($lines);

		foreach (self::DEVIATION_RULES as $ruleId => $spectralRules) {
			foreach ($spectralRules as $spectralRule) {
				$at = array_search('  '.$spectralRule.':', $lines, true);
				$this->assertIsInt($at, $spectralRule.' is not a rule of the vendored ruleset');
				$this->assertSame('  #'.$ruleId, ($lines[$at - 1] ?? ''), $spectralRule.' does not implement '.$ruleId);
			}
		}
	}//end testEachMappedRuleImplementsItsRuleId()

	/**
	 * A rule lowered to a warning is a rule of the vendored ruleset and never a declared deviation.
	 *
	 * @return void
	 */
	public function testAWarnedRuleIsAKnownFailureNotADeviation(): void {
		$text       = (string) file_get_contents($this->root().'/'.self::VENDORED_RULESET);
		$deviations = array_merge(...array_values(self::DEVIATION_RULES));

		$warned = $this->rulesAt(severity: 'warn');
		$this->assertNotSame([], $warned);
		foreach ($warned as $rule) {
			$this->assertStringContainsString("\n  ".$rule.':', $text, $rule.' is not a rule of the vendored ruleset');
			$this->assertNotContains($rule, $deviations);
		}
	}//end testAWarnedRuleIsAKnownFailureNotADeviation()

	/**
	 * The trailing-slash rule stays an error: it is what the CI step exists to catch.
	 *
	 * @return void
	 */
	public function testTheTrailingSlashRuleIsAnError(): void {
		$vendored = Yaml::parseFile($this->root().'/'.self::VENDORED_RULESET);
		$this->assertIsArray($vendored);

		$this->assertSame('error', $vendored['rules']['path-keys-no-trailing-slash'] ?? null);
		$this->assertArrayNotHasKey('path-keys-no-trailing-slash', $this->spectral()['rules'] ?? []);
	}//end testTheTrailingSlashRuleIsAnError()
}//end class
