<?php

/**
 * Tests for the values an erasure looks for
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\SubjectMatch;
use PHPUnit\Framework\TestCase;

/**
 * The subject's identifier and its matched values, lower-cased, once each, without empty hits.
 */
class SubjectMatchTest extends TestCase {
	/**
	 * The identifier leads; matched values follow lower-cased; duplicates and empty values drop out.
	 *
	 * @return void
	 */
	public function testValuesForListsTheIdentifierAndTheMatchedValuesOnce(): void {
		$match = new SubjectMatch(
			object: new ObjectEntity(),
			matched: [['value' => 'Jane@Example.org'], ['value' => ''], ['type' => 'bsn'], ['value' => 'BURGER-123'], ['value' => 'jane@example.org']]
		);

		$this->assertSame(expected: ['burger-123', 'jane@example.org'], actual: $match->valuesFor(subjectId: 'Burger-123'));
	}//end testValuesForListsTheIdentifierAndTheMatchedValuesOnce()
}//end class
