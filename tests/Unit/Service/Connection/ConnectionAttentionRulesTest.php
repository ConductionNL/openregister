<?php

/**
 * ConnectionAttentionRules unit tests.
 *
 * Each attention rule on its own: connection statuses, simulated connections,
 * failed runs, stopped and stuck synchronizations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use OCA\OpenRegister\Service\Connection\ConnectionAttentionRules;
use OCA\OpenRegister\Service\Connection\ConnectionRunWindow;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which rows of the connection health report need attention.
 */
#[CoversClass(\OCA\OpenRegister\Service\Connection\ConnectionAttentionRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Connection\ConnectionRowValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Connection\ConnectionRunWindow::class)]
final class ConnectionAttentionRulesTest extends TestCase {

	/**
	 * Unix time of the report: 2026-11-13T07:00:00Z.
	 */
	private const NOW = 1794553200;

	/**
	 * The rules, with sentences filled in as given.
	 *
	 * @return ConnectionAttentionRules
	 */
	private function rules(): ConnectionAttentionRules {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ConnectionAttentionRules(l10n: $l10n);
	}//end rules()

	/**
	 * A window with the given runs and the names of synchronization s1.
	 *
	 * @param array<int, array<string, mixed>> $current  The runs of the lookback.
	 * @param array<int, array<string, mixed>> $previous The runs of the window before.
	 *
	 * @return ConnectionRunWindow
	 */
	private function window(array $current = [], array $previous = []): ConnectionRunWindow {
		return new ConnectionRunWindow(
			current: $current,
			previous: $previous,
			now: self::NOW,
			names: ['s1' => ['name' => 'Pull persons', 'source' => 'BRP']]
		);
	}//end window()

	/**
	 * Error, unavailable and limited need attention; configured does not; simulated only when not reported-only.
	 *
	 * @return void
	 */
	public function testConnectionStatusesThatNeedAttention(): void {
		$connections = [
			['app' => 'a', 'title' => 'Err', 'status' => 'error', 'statusMessage' => ' down ', 'checkedAt' => 't1', 'settingsUrl' => '/s'],
			['app' => 'a', 'key' => 'ok', 'status' => 'configured'],
			['app' => 'b', 'key' => 'sim', 'status' => 'simulated'],
			['app' => 'b', 'key' => 'demo', 'status' => 'simulated', 'reportedOnly' => true],
			['app' => 'c', 'key' => 'lim', 'status' => 'limited'],
		];

		$rows = $this->rules()->rows(connections: $connections, sources: [], window: $this->window());

		$this->assertSame(['Err', 'sim', 'lim'], array_column($rows, 'name'));
		$this->assertSame(
			['app' => 'a', 'name' => 'Err', 'status' => 'error', 'message' => 'down', 'since' => 't1', 'link' => '/s'],
			$rows[0]
		);
		$this->assertSame('', $rows[1]['link']);
	}//end testConnectionStatusesThatNeedAttention()

	/**
	 * A source with a failed run is one attention row that counts the failures; one without is none.
	 *
	 * @return void
	 */
	public function testFailedRunsNeedAttention(): void {
		$sources = [
			's1' => ['source' => 'BRP', 'name' => 'Pull persons', 'runs' => 3, 'failed' => 2, 'message' => 'timeout', 'last' => 't9'],
			's2' => ['source' => 'KVK', 'name' => 'Pull firms', 'runs' => 1, 'failed' => 0, 'message' => '', 'last' => 't8'],
		];

		$rows = $this->rules()->rows(connections: [], sources: $sources, window: $this->window());

		$this->assertCount(1, $rows);
		$this->assertSame('2 of 3 runs failed', $rows[0]['status']);
		$this->assertSame('timeout', $rows[0]['message']);
		$this->assertSame('t9', $rows[0]['since']);
	}//end testFailedRunsNeedAttention()

	/**
	 * A synchronization that ran before the lookback and not in it has stopped; its latest earlier start is named.
	 *
	 * @return void
	 */
	public function testASynchronizationThatStoppedRunningNeedsAttention(): void {
		$previous = [
			['synchronizationId' => 's1', 'startedAt' => '2026-11-12T03:00:00+00:00'],
			['synchronizationId' => 's1', 'startedAt' => '2026-11-12T01:00:00+00:00'],
			['synchronizationId' => 's2', 'startedAt' => '2026-11-12T02:00:00+00:00'],
		];
		$current = [['synchronizationId' => 's2', 'status' => 'success', 'startedAt' => '2026-11-13T02:00:00+00:00']];

		$rows = $this->rules()->rows(connections: [], sources: [], window: $this->window(current: $current, previous: $previous));

		$this->assertCount(1, $rows);
		$this->assertSame('BRP', $rows[0]['app']);
		$this->assertSame('Pull persons', $rows[0]['name']);
		$this->assertSame('stopped running', $rows[0]['status']);
		$this->assertSame('2026-11-12T03:00:00+00:00', $rows[0]['since']);
	}//end testASynchronizationThatStoppedRunningNeedsAttention()

	/**
	 * A run running for more than six hours is stuck; one running for less, or finished, is not.
	 *
	 * @return void
	 */
	public function testARunRunningOverSixHoursIsStuck(): void {
		$current = [
			['synchronizationId' => 's1', 'status' => 'running', 'startedAt' => '2026-11-13T00:30:00+00:00'],
			['synchronizationId' => 's1', 'status' => 'running', 'startedAt' => '2026-11-13T01:30:00+00:00'],
			['synchronizationId' => 'sX', 'status' => 'success', 'startedAt' => '2026-11-12T08:00:00+00:00'],
		];

		$rows = $this->rules()->rows(connections: [], sources: [], window: $this->window(current: $current));

		$this->assertCount(1, $rows);
		$this->assertSame('stuck', $rows[0]['status']);
		$this->assertSame('2026-11-13T00:30:00+00:00', $rows[0]['since']);
		$this->assertSame(6 * 3600, ConnectionAttentionRules::STUCK_SECONDS);
	}//end testARunRunningOverSixHoursIsStuck()
}//end class
