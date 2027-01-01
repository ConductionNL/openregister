<?php

/**
 * The presence row says who has an object open and since when, and nothing else.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Notifications\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/realtime-updates/spec.md#requirement-an-object-knows-who-has-it-open
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

use DateTime;
use OCA\OpenRegister\Notifications\Db\ObjectPresence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectPresence::class)]
class ObjectPresenceTest extends TestCase {

	public function testARowSerialisesToWhoWhereAndWhen(): void {
		$row = new ObjectPresence();
		$row->setUserId('anna');
		$row->setObjectUuid('obj-1');
		$row->setArrivedAt(new DateTime('2026-12-28T10:00:00+00:00'));
		$row->setLastSeen(new DateTime('2026-12-28T10:05:30+00:00'));

		$this->assertSame(
			[
				'user' => 'anna',
				'object' => 'obj-1',
				'arrivedAt' => '2026-12-28T10:00:00+00:00',
				'lastSeen' => '2026-12-28T10:05:30+00:00',
			],
			$row->jsonSerialize()
		);
	}

	public function testTheRowDisclosesNothingBeyondTheFourFields(): void {
		$row = new ObjectPresence();
		$row->setUserId('anna');

		$this->assertSame(['user', 'object', 'arrivedAt', 'lastSeen'], array_keys($row->jsonSerialize()));
	}

	public function testAnEmptyRowSerialisesNullsInsteadOfFailing(): void {
		$this->assertSame(
			['user' => null, 'object' => null, 'arrivedAt' => null, 'lastSeen' => null],
			(new ObjectPresence())->jsonSerialize()
		);
	}

	public function testArrivalAndLastSeenAreIndependentWhenTheHeartbeatMovesLastSeen(): void {
		$row = new ObjectPresence();
		$row->setArrivedAt(new DateTime('2026-12-28T09:00:00+00:00'));
		$row->setLastSeen(new DateTime('2026-12-28T09:00:10+00:00'));
		$row->setLastSeen(new DateTime('2026-12-28T10:00:00+00:00'));

		$serialised = $row->jsonSerialize();

		$this->assertSame('2026-12-28T09:00:00+00:00', $serialised['arrivedAt']);
		$this->assertSame('2026-12-28T10:00:00+00:00', $serialised['lastSeen']);
	}

	public function testTheEntityDeclaresTheFieldTypesItReadsBack(): void {
		$row = new ObjectPresence();
		$types = $row->getFieldTypes();

		$this->assertSame('string', $types['userId']);
		$this->assertSame('string', $types['objectUuid']);
		$this->assertSame('datetime', $types['arrivedAt']);
		$this->assertSame('datetime', $types['lastSeen']);
	}
}
