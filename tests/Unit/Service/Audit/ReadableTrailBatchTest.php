<?php

/**
 * ReadableTrailBatch: a batch of candidate audit rows, redacted per object on first need.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\Audit\ReadableTrailBatch;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */
class ReadableTrailBatchTest extends TestCase {

	/**
	 * The objects the redaction was asked about, in order.
	 *
	 * @var list<string>
	 */
	private array $redacted = [];

	private function entry(?string $objectUuid, string $uuid): AuditTrail {
		$entry = new AuditTrail();
		$entry->setUuid($uuid);
		$entry->setObjectUuid($objectUuid);

		return $entry;
	}

	/**
	 * A batch of rows a, b, a, c (c not located), plus one without an object.
	 */
	private function batch(): ReadableTrailBatch {
		$batch = [
			0 => $this->entry(objectUuid: 'a', uuid: 'a1'),
			1 => $this->entry(objectUuid: 'b', uuid: 'b1'),
			2 => $this->entry(objectUuid: 'a', uuid: 'a2'),
			3 => $this->entry(objectUuid: 'c', uuid: 'c1'),
			4 => $this->entry(objectUuid: null, uuid: 'n1'),
		];

		return new ReadableTrailBatch(
			batch: $batch,
			groups: ['a' => [0, 2], 'b' => [1], 'c' => [3]],
			located: ['a' => 'object-a', 'b' => 'object-b'],
			redact: function (mixed $object, array $entries): array {
				$this->redacted[] = $object;
				return array_map(fn (AuditTrail $entry): array => ['row' => $entry->getUuid(), 'of' => $object], $entries);
			}
		);
	}

	public function testNothingIsRedactedBeforeARowIsAsked(): void {
		$this->batch();

		$this->assertSame([], $this->redacted);
	}

	public function testARowRedactsOnlyItsOwnObjectWithAllItsRowsOfTheBatch(): void {
		$batch = $this->batch();

		$this->assertSame(['row' => 'a1', 'of' => 'object-a'], $batch->row(index: 0));
		$this->assertSame(['object-a'], $this->redacted);
		$this->assertSame(['row' => 'a2', 'of' => 'object-a'], $batch->row(index: 2));
		$this->assertSame(['object-a'], $this->redacted, 'The second row of an object redacted it again.');
	}

	public function testEachObjectIsRedactedOnceWhicheverRowIsAskedFirst(): void {
		$batch = $this->batch();

		$batch->row(index: 2);
		$batch->row(index: 1);
		$batch->row(index: 0);
		$batch->row(index: 1);

		$this->assertSame(['object-a', 'object-b'], $this->redacted);
	}

	public function testAnObjectThatWasNotLocatedIsUnreadableWithoutARedaction(): void {
		$batch = $this->batch();

		$this->assertNull($batch->row(index: 3));
		$this->assertSame([], $this->redacted);
	}

	public function testARowWithoutAnObjectOrOutsideTheBatchIsUnreadable(): void {
		$batch = $this->batch();

		$this->assertNull($batch->row(index: 4));
		$this->assertNull($batch->row(index: 9));
		$this->assertSame([], $this->redacted);
	}

	public function testARedactionThatHidesTheObjectsRowsLeavesThemUnreadable(): void {
		$batch = new ReadableTrailBatch(
			batch: [0 => $this->entry(objectUuid: 'a', uuid: 'a1')],
			groups: ['a' => [0]],
			located: ['a' => 'object-a'],
			redact: fn (mixed $object, array $entries): array => []
		);

		$this->assertNull($batch->row(index: 0));
	}
}
