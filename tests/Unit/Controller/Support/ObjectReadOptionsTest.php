<?php

/**
 * Unit test for ObjectReadOptions: the render options of one object read, from the request parameters
 * and the caller's role.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectReadOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for ObjectReadOptions.
 */
#[CoversClass(ObjectReadOptions::class)]
class ObjectReadOptionsTest extends TestCase {

	/**
	 * Comma-separated filter, fields and unset values become lists.
	 *
	 * @return void
	 */
	public function testCommaSeparatedValuesBecomeLists(): void {
		$options = new ObjectReadOptions(
			params: ['filter' => 'a,b', 'fields' => 'name,age', 'unset' => 'secret'],
			admin: false
		);

		$this->assertSame(['a', 'b'], $options->filter);
		$this->assertSame(['name', 'age'], $options->fields);
		$this->assertSame(['secret'], $options->unset);
	}//end testCommaSeparatedValuesBecomeLists()

	/**
	 * The underscore-prefixed names are read when the plain name is absent, and the plain name wins.
	 *
	 * @return void
	 */
	public function testUnderscoreAliasesAreReadAndThePlainNameWins(): void {
		$aliased = new ObjectReadOptions(
			params: ['_filter' => 'x', '_fields' => 'y', '_unset' => 'z'],
			admin: false
		);
		$this->assertSame(['x'], $aliased->filter);
		$this->assertSame(['y'], $aliased->fields);
		$this->assertSame(['z'], $aliased->unset);

		$both = new ObjectReadOptions(params: ['fields' => 'plain', '_fields' => 'aliased'], admin: false);
		$this->assertSame(['plain'], $both->fields);
	}//end testUnderscoreAliasesAreReadAndThePlainNameWins()

	/**
	 * Arrays pass through untouched and absent parameters stay null.
	 *
	 * @return void
	 */
	public function testArraysPassThroughAndAbsentParametersStayNull(): void {
		$options = new ObjectReadOptions(params: ['filter' => ['p', 'q']], admin: false);

		$this->assertSame(['p', 'q'], $options->filter);
		$this->assertNull($options->fields);
		$this->assertNull($options->unset);
		$this->assertNull($options->extend);
	}//end testArraysPassThroughAndAbsentParametersStayNull()

	/**
	 * The extensions asked for are read as a list from either spelling.
	 *
	 * @return void
	 */
	public function testExtendIsReadAsAListFromEitherSpelling(): void {
		$plain   = new ObjectReadOptions(params: ['extend' => 'owner,tags'], admin: false);
		$aliased = new ObjectReadOptions(params: ['_extend' => ['owner']], admin: false);

		$this->assertCount(2, $plain->extend);
		$this->assertCount(1, $aliased->extend);
	}//end testExtendIsReadAsAListFromEitherSpelling()

	/**
	 * RBAC and multitenancy scope applies to everyone but an admin.
	 *
	 * @return void
	 */
	public function testScopeAppliesToEveryoneButAnAdmin(): void {
		$this->assertTrue((new ObjectReadOptions(params: [], admin: false))->scoped);
		$this->assertFalse((new ObjectReadOptions(params: [], admin: true))->scoped);
	}//end testScopeAppliesToEveryoneButAnAdmin()
}//end class
