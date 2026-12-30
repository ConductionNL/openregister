<?php

/**
 * The halt request: the trimmed form a halt stores and the node-type prefix it stops.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Oversight
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Oversight;

use OCA\OpenRegister\Service\Flow\Oversight\HaltRequest;
use PHPUnit\Framework\TestCase;

/**
 * A halt stops "<app>." unless it names a prefix, and stores every value trimmed.
 */
class HaltRequestTest extends TestCase {

	/**
	 * Without a declared prefix the halt stops every node type of the app.
	 *
	 * @return void
	 */
	public function testThePrefixDefaultsToTheAppWithADot(): void {
		$request = new HaltRequest(organisation: 'org-1', app: 'hermiq', reason: 'audit');

		$this->assertSame('hermiq.', $request->prefix());
	}//end testThePrefixDefaultsToTheAppWithADot()

	/**
	 * A declared prefix wins over the app default.
	 *
	 * @return void
	 */
	public function testADeclaredPrefixIsUsedAsGiven(): void {
		$request = new HaltRequest(organisation: 'org-1', app: 'hermiq', reason: 'audit', nodeTypePrefix: 'hermiq.agent.');

		$this->assertSame('hermiq.agent.', $request->prefix());
	}//end testADeclaredPrefixIsUsedAsGiven()

	/**
	 * Trimming strips the whitespace of all four values and leaves the original untouched.
	 *
	 * @return void
	 */
	public function testTrimmedStripsEveryValueAndKeepsTheOriginal(): void {
		$request = new HaltRequest(organisation: " org-1\n", app: ' hermiq ', reason: "\tlegal hold ", nodeTypePrefix: ' hermiq.agent. ');

		$trimmed = $request->trimmed();

		$this->assertSame('org-1', $trimmed->organisation);
		$this->assertSame('hermiq', $trimmed->app);
		$this->assertSame('legal hold', $trimmed->reason);
		$this->assertSame('hermiq.agent.', $trimmed->nodeTypePrefix);
		$this->assertSame(" org-1\n", $request->organisation);
	}//end testTrimmedStripsEveryValueAndKeepsTheOriginal()

	/**
	 * A prefix that is only whitespace counts as undeclared once trimmed.
	 *
	 * @return void
	 */
	public function testABlankPrefixFallsBackToTheAppAfterTrimming(): void {
		$request = new HaltRequest(organisation: 'org-1', app: ' hermiq ', reason: 'audit', nodeTypePrefix: '   ');

		$this->assertSame('hermiq.', $request->trimmed()->prefix());
	}//end testABlankPrefixFallsBackToTheAppAfterTrimming()
}//end class
