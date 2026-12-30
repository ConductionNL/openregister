<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of SearchIndexState over an in-memory app config (enabled
 * spellings, covered/cut/synced sets with their lazy flags, cursor shape),
 * FlowGraph places, joins, edge lookups and endpoint normalising, and the
 * DocxSanitizationRun tallies.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Sanitizer\DocxSanitizationRun;
use OCA\OpenRegister\Service\Flow\EdgeArrival;
use OCA\OpenRegister\Service\Flow\FlowGraph;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowGraph::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\DocxSanitizationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\EdgeArrival::class)]
final class IndexStateFlowGraphAndDocxRunTest extends TestCase {

	/**
	 * Stored values keyed by "<key>|<lazy>", so a read with the wrong lazy flag misses.
	 *
	 * @var array<string, string>
	 */
	private array $store = [];

	private function state(): SearchIndexState {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '', bool $lazy = false): string {
				$this->assertSame('openregister', $app);
				return ($this->store[$key . '|' . (int) $lazy] ?? $default);
			}
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false): bool {
				$this->assertSame('openregister', $app);
				$this->store[$key . '|' . (int) $lazy] = $value;
				return true;
			}
		);
		return new SearchIndexState($config);
	}//end state()

	public function testEnabledAcceptsTheTruthySpellingsOnly(): void {
		$state = $this->state();
		$this->assertFalse($state->enabled());

		foreach ([' TRUE ', '1', 'yes', 'On'] as $on) {
			$this->store[SearchIndexState::KEY_ENABLED . '|0'] = $on;
			$this->assertTrue($state->enabled(), $on);
		}

		foreach (['0', 'false', 'enabled', ''] as $off) {
			$this->store[SearchIndexState::KEY_ENABLED . '|0'] = $off;
			$this->assertFalse($state->enabled(), $off);
		}
	}//end testEnabledAcceptsTheTruthySpellingsOnly()

	public function testCoveredAndCutAreEagerIntegerSets(): void {
		$state = $this->state();
		$this->assertSame([], $state->coveredSchemas());

		$state->setCoveredSchemas(['3', 3, 5, '7']);
		$this->assertSame('[3,5,7]', $this->store[SearchIndexState::KEY_COVERED . '|0']);
		$this->assertSame([3, 5, 7], $state->coveredSchemas());

		$state->markCut(4);
		$state->markCut(9);
		$state->markCut(4);
		$this->assertSame('[4,9]', $this->store[SearchIndexState::KEY_CUT . '|0']);
		$this->assertSame([4, 9], $state->cutSchemas());
	}//end testCoveredAndCutAreEagerIntegerSets()

	public function testSyncedAndCursorAreLazy(): void {
		$state = $this->state();

		$state->setSyncedTables(['oc_a' => '12', 'oc_b' => 3]);
		$this->assertArrayHasKey(SearchIndexState::KEY_SYNCED . '|1', $this->store);
		$this->assertSame(['oc_a' => 12, 'oc_b' => 3], $state->syncedTables());

		$this->assertNull($state->cursor());
		$state->setCursor(['table' => 'oc_a', 'lastId' => '40', 'startedAt' => '1700000000']);
		$this->assertArrayHasKey(SearchIndexState::KEY_CURSOR . '|1', $this->store);
		$this->assertSame(['table' => 'oc_a', 'lastId' => 40, 'startedAt' => 1700000000], $state->cursor());

		$state->setCursor(null);
		$this->assertSame('[]', $this->store[SearchIndexState::KEY_CURSOR . '|1']);
		$this->assertNull($state->cursor());
	}//end testSyncedAndCursorAreLazy()

	public function testIncompleteCursorAndBrokenJsonReadAsEmpty(): void {
		$state = $this->state();

		$this->store[SearchIndexState::KEY_CURSOR . '|1'] = '{"table":"oc_a","lastId":4}';
		$this->assertNull($state->cursor());

		$this->store[SearchIndexState::KEY_COVERED . '|0'] = '{broken';
		$this->assertSame([], $state->coveredSchemas());
		$this->store[SearchIndexState::KEY_CUT . '|0'] = '"text"';
		$this->assertSame([], $state->cutSchemas());
	}//end testIncompleteCursorAndBrokenJsonReadAsEmpty()

	public function testPlacesAndJoins(): void {
		$graph = new FlowGraph();
		$nodes = ['a' => ['join' => true], 'b' => ['join' => 'yes'], 'c' => []];

		$this->assertSame('a', $graph->inPlace('a'));
		$this->assertSame('a#e1', $graph->joinPlace('a', 'e1'));
		$this->assertSame('a#e1', $graph->targetPlace(new EdgeArrival('a', 'e1'), $nodes));
		$this->assertSame('b', $graph->targetPlace(new EdgeArrival('b', 'e2'), $nodes));
		$this->assertSame('c', $graph->targetPlace(new EdgeArrival('c', 'e3'), $nodes));
		$this->assertSame('z', $graph->targetPlace(new EdgeArrival('z', 'e4'), $nodes));
		$this->assertTrue($graph->isJoin(['join' => true]));
		$this->assertFalse($graph->isJoin(['join' => 1]));
		$this->assertFalse($graph->isJoin([]));
	}//end testPlacesAndJoins()

	public function testIncomingOutgoingAndEndpoints(): void {
		$graph = new FlowGraph();
		$edges = [
			'e1' => ['from' => ['a'], 'to' => ['b', 'c']],
			'e2' => ['from' => ['b'], 'to' => ['c']],
		];

		$this->assertSame([$edges['e1'], $edges['e2']], $graph->incoming('c', $edges));
		$this->assertSame([$edges['e1']], $graph->incoming('b', $edges));
		$this->assertSame([$edges['e2']], $graph->outgoing('b', $edges));
		$this->assertSame([], $graph->outgoing('c', $edges));

		$this->assertSame([], $graph->normaliseEndpoints(null));
		$this->assertSame(['a'], $graph->normaliseEndpoints(' a '));
		$this->assertSame(['a', 'b', '0'], $graph->normaliseEndpoints(['a', ' ', 'b ', '', 0]));
	}//end testIncomingOutgoingAndEndpoints()

	public function testDocxRunTalliesAndDropLists(): void {
		$run = new DocxSanitizationRun(new ZipArchive());

		$categories = [
			'commentsRemoved',
			'trackedChangesAccepted',
			'trackedChangesDropped',
			'revisionAttributesStripped',
			'hyperlinksFlattened',
			'metadataFieldsScrubbed',
			'customXmlPartsDropped',
			'fieldCodesStripped',
		];
		$this->assertSame(array_fill_keys($categories, 0), $run->counts());

		$run->count('commentsRemoved');
		$run->count('commentsRemoved', 3);
		$run->count('fieldCodesStripped', 2);
		$this->assertSame(4, $run->counts()['commentsRemoved']);
		$this->assertSame(2, $run->counts()['fieldCodesStripped']);
		$this->assertSame(0, $run->counts()['hyperlinksFlattened']);

		$this->assertSame([], $run->overridePartNames());
		$run->dropOverride('word/comments.xml');
		$run->dropDocumentRelTarget('comments.xml');
		$this->assertSame(['/word/comments.xml'], $run->overridePartNames());
		$this->assertSame(['comments.xml'], $run->documentRelTargets());
	}//end testDocxRunTalliesAndDropLists()
}//end class
