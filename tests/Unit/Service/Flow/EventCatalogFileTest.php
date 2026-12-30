<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\EventCatalogService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The trigger catalog EventCatalogService reads from event-catalog.json: unique ids
 * in display order, each with a label and a group, and the three legacy aliases.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\EventCatalogService::class)]
class EventCatalogFileTest extends TestCase {

	/**
	 * @return array<int, array<string, string>>
	 */
	private static function catalog(): array {
		return (new ReflectionMethod(EventCatalogService::class, 'catalog'))->invoke(null);
	}

	public function testEveryEntryHasAUniqueIdALabelAndAKnownGroup(): void {
		$ids = array_column(self::catalog(), 'id');

		$this->assertCount(22, $ids);
		$this->assertSame($ids, array_values(array_unique($ids)));
		$this->assertSame('object.created', $ids[0]);
		foreach (self::catalog() as $entry) {
			$this->assertNotSame('', $entry['label'], $entry['id']);
			$this->assertContains($entry['group'], ['Object', 'File', 'User', 'Share', 'Tag', 'Case'], $entry['id']);
		}
	}

	public function testOnlyTheThreeObjectEventsKeepALegacyAlias(): void {
		$legacy = array_column(self::catalog(), 'legacy', 'id');

		$this->assertSame(['object.created' => 'created', 'object.updated' => 'updated', 'object.deleted' => 'deleted'], $legacy);
	}
}
