<?php

/**
 * A bulk-written row without a `created` field gets the current date-time as `_created`.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/datetime-input-handling/spec.md#scenario-absent-created-field-unchanged
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The `_created` column of a prepared bulk row: now when absent, the given moment when present.
 */
final class MagicBulkRowPreparerCreatedTest extends TestCase {

	/**
	 * The `_created` column the preparer writes for one object.
	 *
	 * @param array<string, mixed> $object The object payload.
	 *
	 * @return string The `_created` column value.
	 */
	private function createdColumn(array $object): string {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties([]);

		$rows = (new MagicBulkRowPreparer(dateTimeNormalizer: new DateTimeNormalizer(logger: new NullLogger())))
			->prepareObjectsForDynamicTable(objects: [$object], register: $register, schema: $schema);

		return (string)$rows[0]['_created'];
	}//end createdColumn()

	/**
	 * An object written without `created` is stamped with the current date-time.
	 *
	 * @return void
	 */
	public function testAnAbsentCreatedIsTheCurrentDateTime(): void {
		$before = new DateTimeImmutable('now');
		$created = $this->createdColumn(object: ['@self' => ['uuid' => 'a1b2c3d4-0000-4000-8000-000000000001'], 'title' => 'Melding']);
		$after = new DateTimeImmutable('now');

		$stamped = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $created, $before->getTimezone());
		$this->assertNotFalse(condition: $stamped, message: 'the column holds a Y-m-d H:i:s date-time, got '.$created);
		$this->assertGreaterThanOrEqual(expected: $before->getTimestamp() - 1, actual: $stamped->getTimestamp());
		$this->assertLessThanOrEqual(expected: $after->getTimestamp() + 1, actual: $stamped->getTimestamp());
	}//end testAnAbsentCreatedIsTheCurrentDateTime()

	/**
	 * A given `created` is kept, so the default applies only when the field is absent.
	 *
	 * @return void
	 */
	public function testAGivenCreatedIsKept(): void {
		$created = $this->createdColumn(
			object: ['@self' => ['uuid' => 'a1b2c3d4-0000-4000-8000-000000000002', 'created' => '2025-03-04T05:06:07+00:00']]
		);

		$kept = new DateTimeImmutable('2025-03-04T05:06:07+00:00');
		$this->assertSame(expected: $kept->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'), actual: $created);
	}//end testAGivenCreatedIsKept()
}//end class
