<?php

/**
 * LifecycleEdgesValidatorTailTest: an edges block without a keys map.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesOptionsCheck;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The optional keys map of an edges block.
 */
#[CoversClass(LifecycleEdgesValidator::class)]
#[UsesClass(LifecycleEdgesOptionsCheck::class)]
class LifecycleEdgesValidatorTailTest extends TestCase {

	/**
	 * Leaving the keys map out is valid: the default edge keys apply.
	 *
	 * @return void
	 */
	public function testAnEdgesBlockWithoutKeysIsAccepted(): void {
		$errors = (new LifecycleEdgesValidator())->validate(
			annotation: ['field' => 'status', 'edges' => ['schema' => 'workflowTemplate', 'match' => ['caseType' => 'caseType'], 'list' => 'transitions']]
		);

		$this->assertSame([], $errors);
	}//end testAnEdgesBlockWithoutKeysIsAccepted()
}//end class
