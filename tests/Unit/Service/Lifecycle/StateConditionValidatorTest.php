<?php

/**
 * A lifecycle state's entry, exit and condition: non-empty objects reading only declared properties.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\StateConditionSite;
use OCA\OpenRegister\Service\Lifecycle\StateConditionValidator;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for StateConditionValidator.
 */
class StateConditionValidatorTest extends TestCase {

	/**
	 * A condition reading only declared properties passes, in every reference spelling.
	 *
	 * @return void
	 */
	public function testDeclaredReferencesPass(): void {
		$condition = [
			'and' => [
				['==' => [['var' => 'status'], 'open']],
				['>' => [['var' => ['object.bedrag', 0]], 100]],
				['!=' => [['prop' => 'status'], null]],
				['==' => [['var' => 'user.uid'], ['var' => 'previous.status']]],
				['!' => ['var' => '@self.owner']],
				['!' => ['var' => '_created']],
			],
		];

		$this->assertSame(expected: [], actual: (new StateConditionValidator())->validate(condition: $condition, site: $this->site()));
	}//end testDeclaredReferencesPass()

	/**
	 * Every undeclared property read is refused once, naming the state, the label and the property.
	 *
	 * @return void
	 */
	public function testEachUndeclaredPropertyIsRefusedOnce(): void {
		$condition = ['or' => [['var' => 'zaaktype'], ['var' => 'zaaktype.code'], ['var' => 'object.mandaat'], ['var' => 'status']]];

		$errors = (new StateConditionValidator())->validate(condition: $condition, site: $this->site());

		$this->assertSame(
			expected: [
				'x-openregister-lifecycle.states."besloten" condition reads property "zaaktype", which is not declared in `properties`.',
				'x-openregister-lifecycle.states."besloten" condition reads property "mandaat", which is not declared in `properties`.',
			],
			actual: array_column($errors, 'message')
		);
		$this->assertSame(expected: 'lifecycle-state-condition-property-missing', actual: $errors[0]['code']);
	}//end testEachUndeclaredPropertyIsRefusedOnce()

	/**
	 * A scalar or empty condition is refused as malformed.
	 *
	 * @return void
	 */
	public function testAScalarOrEmptyConditionIsMalformed(): void {
		foreach ([true, 'status == open', [], null] as $condition) {
			$errors = (new StateConditionValidator())->validate(condition: $condition, site: $this->site());

			$this->assertSame(expected: ['lifecycle-state-condition-malformed'], actual: array_column($errors, 'code'));
			$this->assertStringContainsString(needle: '"besloten" condition must be a non-empty condition object.', haystack: $errors[0]['message']);
		}
	}//end testAScalarOrEmptyConditionIsMalformed()

	/**
	 * A block checks entry, exit and condition under their own label, unwrapping a nested condition or when.
	 *
	 * @return void
	 */
	public function testABlockChecksEachKeyUnderItsLabel(): void {
		$block = [
			'entry' => ['condition' => ['var' => 'onbekend']],
			'exit' => ['when' => ['var' => 'status']],
			'condition' => 'altijd',
			'label' => 'Besloten',
		];

		$errors = (new StateConditionValidator())->validateBlock(block: $block, site: $this->site());

		$this->assertCount(expectedCount: 2, haystack: $errors);
		$this->assertSame(
			expected: 'x-openregister-lifecycle.states."besloten" entry reads property "onbekend", which is not declared in `properties`.',
			actual: $errors[0]['message']
		);
		$this->assertStringContainsString(needle: '"besloten" condition must be a non-empty condition object.', haystack: $errors[1]['message']);
	}//end testABlockChecksEachKeyUnderItsLabel()

	/**
	 * A block without conditions has nothing to refuse.
	 *
	 * @return void
	 */
	public function testABlockWithoutConditionsPasses(): void {
		$this->assertSame(expected: [], actual: (new StateConditionValidator())->validateBlock(block: ['label' => 'Besloten'], site: $this->site()));
	}//end testABlockWithoutConditionsPasses()

	/**
	 * The site of state `besloten` on a schema declaring status and bedrag.
	 *
	 * @return StateConditionSite
	 */
	private function site(): StateConditionSite {
		$properties = ['status' => ['type' => 'string'], 'bedrag' => ['type' => 'number']];

		return new StateConditionSite(state: 'besloten', label: 'condition', properties: $properties);
	}//end site()
}//end class
