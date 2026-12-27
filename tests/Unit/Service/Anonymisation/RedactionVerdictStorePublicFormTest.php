<?php

/**
 * The form of a verification result that may leave the engine.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use PHPUnit\Framework\TestCase;

/**
 * RedactionVerdictStore::publicForm.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
 */
class RedactionVerdictStorePublicFormTest extends TestCase {

	public function testFindingsKeepOnlyRouteAndCountAndSkipWhatIsNotAFinding(): void {
		$form = RedactionVerdictStore::publicForm(
			[
				'verdict' => RedactionIrreversibilityVerifier::CLEAN,
				'mayBePublished' => true,
				'outputMode' => 'pdf',
				'routesChecked' => ['text', 7],
				'findings' => [['route' => 'text', 'count' => '2', 'match' => 'secret'], 'noise', ['count' => 1]],
			]
		);

		$this->assertSame(
			[
				'verdict' => RedactionIrreversibilityVerifier::CLEAN,
				'mayBePublished' => true,
				'outputMode' => 'pdf',
				'routesChecked' => ['text', '7'],
				'findings' => [['route' => 'text', 'count' => 2], ['route' => '', 'count' => 1]],
			],
			$form
		);
	}

	public function testAnEmptyResultIsUnverifiableAndNeverPublishable(): void {
		$form = RedactionVerdictStore::publicForm([]);

		$this->assertSame(RedactionIrreversibilityVerifier::UNVERIFIABLE, $form['verdict']);
		$this->assertFalse($form['mayBePublished']);
		$this->assertSame([], $form['findings']);
		$this->assertSame([], $form['routesChecked']);
	}

	public function testOnlyACleanVerdictMayBePublished(): void {
		$form = RedactionVerdictStore::publicForm(['verdict' => 'leaky', 'mayBePublished' => true]);

		$this->assertFalse($form['mayBePublished']);
	}
}//end class
