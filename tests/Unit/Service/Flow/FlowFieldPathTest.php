<?php

/**
 * FlowFieldPathTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Flow\FlowFieldPath::assign}:
 * a bare key is written at the top level, a dotted path creates the missing
 * branches, a scalar in the way is replaced by a branch, and siblings stay.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use PHPUnit\Framework\TestCase;

/**
 * Writes of one value at a dotted path.
 *
 * @covers \OCA\OpenRegister\Service\Flow\FlowFieldPath
 * @uses   \OCA\OpenRegister\Service\Flow\FieldAssignment
 */
final class FlowFieldPathTest extends TestCase {

	/**
	 * A key without a dot is written at the top level, a dot-free key is never split.
	 *
	 * @return void
	 */
	public function testBareKeyIsWrittenAtTheTopLevel(): void {
		$json = ['status' => 'open', 'title' => 'Aanvraag'];

		FlowFieldPath::assign($json, new FieldAssignment(path: 'status', value: 'closed'));

		$this->assertSame(['status' => 'closed', 'title' => 'Aanvraag'], $json);
	}//end testBareKeyIsWrittenAtTheTopLevel()

	/**
	 * A dotted path creates every branch it needs.
	 *
	 * @return void
	 */
	public function testDottedPathCreatesMissingBranches(): void {
		$json = [];

		FlowFieldPath::assign($json, new FieldAssignment(path: 'address.city.name', value: 'Zuiddrecht'));

		$this->assertSame(['address' => ['city' => ['name' => 'Zuiddrecht']]], $json);
	}//end testDottedPathCreatesMissingBranches()

	/**
	 * Siblings in an existing branch are kept.
	 *
	 * @return void
	 */
	public function testExistingBranchKeepsItsSiblings(): void {
		$json = ['address' => ['street' => 'Kerkstraat', 'city' => 'Oud']];

		FlowFieldPath::assign($json, new FieldAssignment(path: 'address.city', value: 'Zuiddrecht'));

		$this->assertSame(['address' => ['street' => 'Kerkstraat', 'city' => 'Zuiddrecht']], $json);
	}//end testExistingBranchKeepsItsSiblings()

	/**
	 * A scalar where a branch is needed is replaced by that branch.
	 *
	 * @return void
	 */
	public function testScalarInTheWayBecomesABranch(): void {
		$json = ['address' => 'Kerkstraat 1', 'title' => 'Aanvraag'];

		FlowFieldPath::assign($json, new FieldAssignment(path: 'address.street', value: 'Kerkstraat'));

		$this->assertSame(['address' => ['street' => 'Kerkstraat'], 'title' => 'Aanvraag'], $json);
	}//end testScalarInTheWayBecomesABranch()

	/**
	 * The value is written as given, null and arrays included.
	 *
	 * @return void
	 */
	public function testValueIsWrittenAsGiven(): void {
		$json = ['meta' => ['tags' => ['a']]];

		FlowFieldPath::assign($json, new FieldAssignment(path: 'meta.tags', value: ['b', 'c']));
		FlowFieldPath::assign($json, new FieldAssignment(path: 'meta.owner', value: null));

		$this->assertSame(['meta' => ['tags' => ['b', 'c'], 'owner' => null]], $json);
	}//end testValueIsWrittenAsGiven()
}//end class
