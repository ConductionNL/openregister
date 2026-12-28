<?php

/**
 * SearchedSchema carries the schema and the register a search is made over.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SearchedSchema;
use PHPUnit\Framework\TestCase;

/**
 * The two references of one search.
 */
class SearchedSchemaTest extends TestCase {

	/**
	 * The schema and the register are kept as given, whatever their shape.
	 *
	 * @return void
	 */
	public function testTheReferencesAreKeptAsGiven(): void {
		$searched = new SearchedSchema(schema: ['a', 'b'], register: 'zaken');

		$this->assertSame(['a', 'b'], $searched->schema);
		$this->assertSame('zaken', $searched->register);
	}//end testTheReferencesAreKeptAsGiven()

	/**
	 * A search over no schema and no register holds two nulls.
	 *
	 * @return void
	 */
	public function testASearchOverNothingHoldsTwoNulls(): void {
		$searched = new SearchedSchema(schema: null, register: null);

		$this->assertNull($searched->schema);
		$this->assertNull($searched->register);
	}//end testASearchOverNothingHoldsTwoNulls()
}//end class
