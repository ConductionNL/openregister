<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Rbac\PersonValueQuery}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\PersonMatch;
use OCA\OpenRegister\Service\Rbac\PersonValueQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A person-value query carries its property and its person match as given.
 */
#[CoversClass(PersonValueQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\PersonMatch::class)]
final class PersonValueQueryTest extends TestCase {

	public function testItCarriesThePropertyAndTheMatchAsGiven(): void {
		$who   = new PersonMatch(field: 'uid', userId: 'ines');
		$query = new PersonValueQuery(property: 'department', who: $who);

		self::assertSame(expected: 'department', actual: $query->property);
		self::assertSame(expected: $who, actual: $query->who);
	}//end testItCarriesThePropertyAndTheMatchAsGiven()
}//end class
