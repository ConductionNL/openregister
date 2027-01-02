<?php

/**
 * MergeSourceLinks snapshots the loser's source links and merges them into the survivor's.
 *
 * Without a sourceLinkField there is nothing to snapshot or merge. The snapshot
 * maps each source uuid (a string entry, or a record's id or uuid) to the loser;
 * the merge appends the loser's links to the survivor's without duplicates and
 * counts the loser's links.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeSourceLinks;
use PHPUnit\Framework\TestCase;

final class MergeSourceLinksTest extends TestCase {

	private function object(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end object()

	public function testTheSnapshotMapsEachSourceToTheLoser(): void {
		$from = $this->object('from-uuid', ['sources' => ['s1', ['id' => 's2'], ['uuid' => 's3'], 42, []]]);

		$links = (new MergeSourceLinks())->snapshotSourceLinks($from, ['sourceLinkField' => 'sources']);

		$this->assertSame(['s1' => 'from-uuid', 's2' => 'from-uuid', 's3' => 'from-uuid'], $links);
		$this->assertSame([], (new MergeSourceLinks())->snapshotSourceLinks($from, []));
	}//end testTheSnapshotMapsEachSourceToTheLoser()

	public function testTheLosersLinksAreAddedToTheSurvivorsWithoutDuplicates(): void {
		$pair = new MergePair(
			$this->object('from-uuid', ['sources' => ['s2', 's3']]),
			$this->object('into-uuid', ['name' => 'B', 'sources' => ['s1', 's2']]),
			null,
			['sourceLinkField' => 'sources']
		);

		$result = (new MergeSourceLinks())->relinkSourceRecords($pair);

		$this->assertSame(['s1', 's2', 's3'], $result['intoData']['sources']);
		$this->assertSame('B', $result['intoData']['name']);
		$this->assertSame(2, $result['count']);
	}//end testTheLosersLinksAreAddedToTheSurvivorsWithoutDuplicates()

	public function testWithoutALinkFieldNothingIsMerged(): void {
		$pair = new MergePair($this->object('from-uuid', ['sources' => ['s2']]), $this->object('into-uuid', ['sources' => ['s1']]), null, []);

		$result = (new MergeSourceLinks())->relinkSourceRecords($pair);

		$this->assertSame(['s1'], $result['intoData']['sources']);
		$this->assertSame(0, $result['count']);
	}//end testWithoutALinkFieldNothingIsMerged()
}//end class
