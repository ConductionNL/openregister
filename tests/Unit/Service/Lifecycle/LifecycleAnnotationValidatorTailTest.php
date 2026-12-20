<?php

/**
 * LifecycleAnnotationValidatorTailTest: createStates that are not a list.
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

use OCA\OpenRegister\Service\Lifecycle\LifecycleAnnotationValidator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphValidator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStateValidator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionOptionsValidator;
use OCA\OpenRegister\Service\Lifecycle\StateDeclarationScope;
use OCA\OpenRegister\Service\Lifecycle\StateFieldBlockValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The createStates shape check.
 */
#[CoversClass(LifecycleAnnotationValidator::class)]
#[UsesClass(LifecycleDeclarationForms::class)]
#[UsesClass(LifecycleGraphValidator::class)]
#[UsesClass(LifecycleStateValidator::class)]
#[UsesClass(StateFieldBlockValidator::class)]
#[UsesClass(LifecycleTransitionOptionsValidator::class)]
#[UsesClass(StateDeclarationScope::class)]
class LifecycleAnnotationValidatorTailTest extends TestCase {

	/**
	 * createStates values that are not a list of states.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformed(): array {
		return [
			'a string' => ['open'],
			'a map' => [['first' => 'open']],
		];
	}//end malformed()

	/**
	 * A createStates that is not a list is refused as malformed.
	 *
	 * @param mixed $createStates The declared createStates.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testCreateStatesThatAreNotAListAreRefused(mixed $createStates): void {
		$errors = (new LifecycleAnnotationValidator())->validate(
			[
				'x-openregister-lifecycle' => [
					'field' => 'status',
					'initial' => 'draft',
					'transitions' => ['open' => ['from' => ['draft'], 'to' => 'open']],
					'createStates' => $createStates,
				],
				'properties' => ['status' => ['type' => 'string', 'enum' => ['draft', 'open']]],
			]
		);

		$this->assertContains('lifecycle-create-states-malformed', array_column($errors, 'code'));
	}//end testCreateStatesThatAreNotAListAreRefused()
}//end class
