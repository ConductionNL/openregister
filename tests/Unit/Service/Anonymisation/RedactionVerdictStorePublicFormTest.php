<?php

/**
 * The public form of a redaction verification: the verdict, whether it may be published, the checked routes and the findings.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use PHPUnit\Framework\TestCase;

/**
 * Characterisation of RedactionVerdictStore::publicForm().
 */
class RedactionVerdictStorePublicFormTest extends TestCase {

	/**
	 * An empty verification is unverifiable and may not be published.
	 *
	 * @return void
	 */
	public function testAnEmptyVerificationIsUnverifiable(): void {
		self::assertSame(
			[
				'verdict' => RedactionIrreversibilityVerifier::UNVERIFIABLE,
				'mayBePublished' => false,
				'outputMode' => '',
				'routesChecked' => [],
				'findings' => [],
			],
			RedactionVerdictStore::publicForm([])
		);
	}//end testAnEmptyVerificationIsUnverifiable()

	/**
	 * Findings keep their route and count and drop anything else; entries that are not arrays are dropped.
	 *
	 * @return void
	 */
	public function testFindingsKeepOnlyTheirRouteAndCount(): void {
		$form = RedactionVerdictStore::publicForm(
			[
				'verdict' => 'leaky',
				'findings' => [['route' => 'text-layer', 'count' => '3', 'secret' => 'x'], 'junk', ['count' => 1]],
				'routesChecked' => ['text-layer', 7],
				'outputMode' => 'flatten',
			]
		);

		self::assertSame([['route' => 'text-layer', 'count' => 3], ['route' => '', 'count' => 1]], $form['findings']);
		self::assertSame(['text-layer', '7'], $form['routesChecked']);
		self::assertSame('flatten', $form['outputMode']);
	}//end testFindingsKeepOnlyTheirRouteAndCount()

	/**
	 * Only a clean verdict that says so may be published.
	 *
	 * @return void
	 */
	public function testOnlyACleanVerdictMayBePublished(): void {
		$clean = RedactionVerdictStore::publicForm(['verdict' => RedactionIrreversibilityVerifier::CLEAN, 'mayBePublished' => true]);
		$leaky = RedactionVerdictStore::publicForm(['verdict' => 'leaky', 'mayBePublished' => true]);
		$unsaid = RedactionVerdictStore::publicForm(['verdict' => RedactionIrreversibilityVerifier::CLEAN]);

		self::assertTrue($clean['mayBePublished']);
		self::assertFalse($leaky['mayBePublished']);
		self::assertFalse($unsaid['mayBePublished']);
	}//end testOnlyACleanVerdictMayBePublished()
}//end class
