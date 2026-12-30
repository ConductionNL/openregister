<?php

/**
 * Tests for ConnectionHealthTemplateMail.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Connection\ConnectionHealthTemplateMail;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The connection report's mail, read from the engine's json render.
 */
#[CoversClass(ConnectionHealthTemplateMail::class)]
final class ConnectionHealthTemplateMailTest extends TestCase {

	/**
	 * The mail under test.
	 *
	 * @var ConnectionHealthTemplateMail
	 */
	private ConnectionHealthTemplateMail $mail;

	/**
	 * Set up the mail with a pass-through translator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$this->mail = new ConnectionHealthTemplateMail(l10n: $l10n);
	}//end setUp()

	/**
	 * A render with something in every section.
	 *
	 * @return string The json render.
	 */
	private static function busyRender(): string {
		$connectionColumns = ['app', 'name', 'status', 'statusMessage', 'checkedAt', 'settingsUrl'];
		return (string)json_encode([
			'sections' => [
				[
					'key' => 'attention-connections', 'title' => 'Connections that need attention', 'type' => 'rows',
					'table' => ['columns' => $connectionColumns, 'rows' => [['opencatalogi', 'Mail', 'error', 'SMTP refused', '2026-11-13T06:00:00+00:00', null]]],
				],
				['key' => 'attention-failed', 'title' => 'Synchronizations with a failed run', 'type' => 'grouped', 'groups' => [['key' => 'sync-1', 'value' => 2]]],
				['key' => 'attention-stopped', 'title' => 'Synchronizations that stopped running', 'type' => 'grouped', 'groups' => [['key' => 'sync-3', 'value' => 0]]],
				[
					'key' => 'attention-stuck', 'title' => 'Runs still running after 6 hours', 'type' => 'rows',
					'table' => ['columns' => ['synchronizationId', 'startedAt'], 'rows' => [['sync-2', '2026-11-12T20:00:00+00:00'], ['Showing the first 1 of 2 runs (limit 1).']]],
				],
				[
					'key' => 'runs-per-source', 'title' => 'Runs per source system', 'type' => 'grouped',
					'groups' => [['key' => 'sync-1'], ['key' => 'sync-2']],
					'table' => ['columns' => ['synchronizationId', 'Runs', 'Found', 'Created', 'Updated', 'Invalid'], 'rows' => [['sync-1', 5, 40, 3, 7, 1], ['sync-2', 1, 0, 0, 0, 0]]],
				],
				['key' => 'runs-succeeded', 'title' => 'Successful runs per source system', 'type' => 'grouped', 'groups' => [['key' => 'sync-1', 'value' => 3]]],
				[
					'key' => 'connections', 'title' => 'Connections', 'type' => 'rows',
					'table' => ['columns' => ['app', 'name', 'status', 'checkedAt'], 'rows' => [['opencatalogi', 'Mail', 'error', ''], ['pipelinq', 'KvK', 'ok', '']]],
				],
			],
		]);
	}//end busyRender()

	/**
	 * Every attention row counts once, the limit note does not, and the subject states the count.
	 *
	 * @return void
	 */
	public function testAttentionCountsEveryAttentionRowButNotTheLimitNote(): void {
		$mail = $this->mail->mail(json: self::busyRender(), now: new DateTimeImmutable(datetime: '2026-11-13T07:00:00+00:00'));

		$this->assertSame(expected: 4, actual: $mail['attention']);
		$this->assertSame(expected: 'Connection report 2026-11-13: 4 need attention', actual: $mail['subject']);
	}//end testAttentionCountsEveryAttentionRowButNotTheLimitNote()

	/**
	 * The lines keep the old mail's order: attention, runs per source, all connections, then notes.
	 *
	 * @return void
	 */
	public function testTheLinesKeepTheOldOrder(): void {
		$lines = $this->mail->mail(json: self::busyRender(), now: new DateTimeImmutable(datetime: '2026-11-13T07:00:00+00:00'))['lines'];

		$this->assertSame(
			expected: [
				'Needs attention',
				'Connections that need attention: opencatalogi: Mail (error) SMTP refused 2026-11-13T06:00:00+00:00',
				'Synchronizations with a failed run: sync-1',
				'Synchronizations that stopped running: sync-3',
				'Runs still running after 6 hours: sync-2 2026-11-12T20:00:00+00:00',
				'Runs per source system',
				'sync-1: 5 runs, 3 succeeded, 2 failed, 40 found, 3 created, 7 updated, 1 invalid.',
				'sync-2: 1 runs, 0 succeeded, 0 failed, 0 found, 0 created, 0 updated, 0 invalid.',
				'All connections',
				'opencatalogi: Mail (error)',
				'pipelinq: KvK (ok)',
				'Showing the first 1 of 2 runs (limit 1).',
			],
			actual: $lines
		);
	}//end testTheLinesKeepTheOldOrder()

	/**
	 * A render with nothing in it is all clear and says so.
	 *
	 * @return void
	 */
	public function testAnEmptyRenderIsAllClear(): void {
		$mail = $this->mail->mail(json: '{"sections":[]}', now: new DateTimeImmutable(datetime: '2026-11-13T07:00:00+00:00'));

		$this->assertSame(expected: 0, actual: $mail['attention']);
		$this->assertSame(expected: 'Connection report 2026-11-13: all clear', actual: $mail['subject']);
		$this->assertSame(
			expected: ['Needs attention', 'Nothing needs attention.', 'Runs per source system', 'No scheduled pulls ran in this period.', 'All connections'],
			actual: $mail['lines']
		);
	}//end testAnEmptyRenderIsAllClear()

	/**
	 * A render that is not a json report document is refused.
	 *
	 * @return void
	 */
	public function testARenderThatIsNotAReportDocumentIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->mail->mail(json: 'not json', now: new DateTimeImmutable(datetime: '2026-11-13T07:00:00+00:00'));
	}//end testARenderThatIsNotAReportDocumentIsRefused()
}//end class
