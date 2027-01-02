<?php

/**
 * TimelineEntriesJson: the list response of the timeline endpoints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use JsonSerializable;
use OCA\OpenRegister\Notifications\Controller\Support\TimelineEntriesJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimelineEntriesJson::class)]
final class TimelineEntriesJsonTest extends TestCase {

	/**
	 * An entry that serialises to the given array.
	 *
	 * @param array $data The serialised form
	 *
	 * @return JsonSerializable
	 */
	private static function entry(array $data): JsonSerializable {
		return new class($data) implements JsonSerializable {
			public function __construct(private array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entry()

	/**
	 * Each entry is serialised, in order.
	 *
	 * @return void
	 */
	public function testSerialisedKeepsOrder(): void {
		$json = new TimelineEntriesJson();

		$this->assertSame(
			[['id' => 'a'], ['id' => 'b']],
			$json->serialised(entries: [self::entry(['id' => 'a']), self::entry(['id' => 'b'])])
		);
		$this->assertSame([], $json->serialised(entries: []));
	}//end testSerialisedKeepsOrder()

	/**
	 * The list response is the results, their count, then the metadata.
	 *
	 * @return void
	 */
	public function testListedCarriesResultsTotalAndMeta(): void {
		$response = (new TimelineEntriesJson())->listed(
			entries: new \ArrayIterator([self::entry(['id' => 'a']), self::entry(['id' => 'b'])]),
			meta: ['visibility' => 'public', 'canManage' => false]
		);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['results' => [['id' => 'a'], ['id' => 'b']], 'total' => 2, 'visibility' => 'public', 'canManage' => false],
			$response->getData()
		);
	}//end testListedCarriesResultsTotalAndMeta()
}//end class
