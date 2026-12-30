<?php

/**
 * RedactionIrreversibilityVerifier: an unnamed output mode, values that are no
 * text, a malformed routes list, and a reader that leaves routes unexamined.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionLeakRoute;
use OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RedactionIrreversibilityVerifierEdgesTest extends TestCase {

	/**
	 * Without an output mode the copy is unverifiable, named as no known mode.
	 *
	 * @return void
	 */
	public function testAnUnnamedOutputModeIsUnverifiableAsAnyKnownMode(): void {
		$result = (new RedactionIrreversibilityVerifier())->verify('some bytes', ['Jansen'], '');

		$this->assertSame(RedactionIrreversibilityVerifier::UNVERIFIABLE, $result['verdict']);
		$this->assertSame('the written copy could not be read as any known output mode', $result['reason']);
		$this->assertFalse($result['mayBePublished']);
	}//end testAnUnnamedOutputModeIsUnverifiableAsAnyKnownMode()

	/**
	 * Values that are no text are not looked for; the text ones still are.
	 *
	 * @return void
	 */
	public function testNonScalarValuesAreSkippedAndTheRestFound(): void {
		$result = (new RedactionIrreversibilityVerifier())->verify('dossier van Jansen', [['Jansen'], 'jansen'], RedactionOutputMode::TEXT);

		$this->assertSame(RedactionIrreversibilityVerifier::LEAKING, $result['verdict']);
		$this->assertSame(1, $result['findings'][0]['count']);

		$onlyNested = (new RedactionIrreversibilityVerifier())->verify('dossier van Jansen', [['Jansen']], RedactionOutputMode::TEXT);
		$this->assertSame(RedactionIrreversibilityVerifier::UNVERIFIABLE, $onlyNested['verdict']);
	}//end testNonScalarValuesAreSkippedAndTheRestFound()

	/**
	 * A result whose routes list is no list gets a list with only the text route.
	 *
	 * @return void
	 */
	public function testAMalformedRoutesListBecomesTheTextRoute(): void {
		$result = (new RedactionIrreversibilityVerifier())->withResiduals(['routesChecked' => 'everything', 'outputMode' => 'pdf'], 2);

		$this->assertSame([RedactionLeakRoute::TEXT_UNDER_MARK], $result['routesChecked']);
		$this->assertSame(RedactionIrreversibilityVerifier::LEAKING, $result['verdict']);
		$this->assertSame(2, $result['findings'][0]['count']);
	}//end testAMalformedRoutesListBecomesTheTextRoute()

	/**
	 * Regions that leave routes out, with nothing found, are unverifiable and name the routes left.
	 *
	 * @return void
	 */
	public function testRoutesLeftUnexaminedMakeACleanScanUnverifiable(): void {
		$verifier = new RedactionIrreversibilityVerifier();
		$examined = (new ReflectionMethod($verifier, 'examine'))->invoke(
			$verifier,
			[RedactionLeakRoute::TEXT_UNDER_MARK => 'nothing to see'],
			['jansen' => ['jansen']]
		);
		$result   = (new ReflectionMethod($verifier, 'resultFor'))->invoke($verifier, $examined, 'pdf');

		$unchecked = array_values(array_diff(RedactionLeakRoute::ALL, [RedactionLeakRoute::TEXT_UNDER_MARK]));
		$this->assertSame(RedactionIrreversibilityVerifier::UNVERIFIABLE, $result['verdict']);
		$this->assertSame([RedactionLeakRoute::TEXT_UNDER_MARK], $result['routesChecked']);
		$this->assertSame('not every route could be examined: '.implode(', ', $unchecked), $result['reason']);
	}//end testRoutesLeftUnexaminedMakeACleanScanUnverifiable()
}//end class
