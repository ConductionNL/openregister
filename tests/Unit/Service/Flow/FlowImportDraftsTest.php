<?php

/**
 * Unit tests for FlowImportDrafts.
 *
 * Pins that an imported flow's draft and save run in one transaction: draft
 * first, then the save, then commit; a failure in either rolls back and is
 * rethrown unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowImportDrafts;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins the transaction around an imported flow's draft and save.
 */
final class FlowImportDraftsTest extends TestCase {

	/**
	 * The calls made, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * A connection that records begin, commit and rollback.
	 *
	 * @return IDBConnection
	 */
	private function db(): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('beginTransaction')->willReturnCallback(function (): void { $this->calls[] = 'begin'; });
		$db->method('commit')->willReturnCallback(function (): void { $this->calls[] = 'commit'; });
		$db->method('rollBack')->willReturnCallback(function (): void { $this->calls[] = 'rollback'; });

		return $db;
	}//end db()

	/**
	 * A version service whose draft records the call, or throws.
	 *
	 * @param Flow                  $flow    The flow the draft must be for.
	 * @param RuntimeException|null $failure What the draft throws, if anything.
	 *
	 * @return FlowVersionServiceInterface
	 */
	private function versions(Flow $flow, ?RuntimeException $failure=null): FlowVersionServiceInterface {
		$versions = $this->createMock(originalClassName: FlowVersionServiceInterface::class);
		$versions->expects($this->once())->method('createDraft')->with($flow)->willReturnCallback(
			function () use ($failure): FlowVersion {
				$this->calls[] = 'draft';
				if ($failure !== null) {
					throw $failure;
				}

				return new FlowVersion();
			}
		);

		return $versions;
	}//end versions()

	/**
	 * The draft comes first, then the save, then the commit; the saved flow is returned.
	 *
	 * @return void
	 */
	public function testDraftThenSaveCommitsAndReturnsTheSavedFlow(): void {
		$flow  = new Flow();
		$saved = new Flow();

		$drafts = new FlowImportDrafts(versions: $this->versions(flow: $flow), db: $this->db());
		$result = $drafts->draftThenSave(
			flow: $flow,
			save: function () use ($saved): Flow {
				$this->calls[] = 'save';
				return $saved;
			}
		);

		$this->assertSame(expected: $saved, actual: $result);
		$this->assertSame(expected: ['begin', 'draft', 'save', 'commit'], actual: $this->calls);
	}//end testDraftThenSaveCommitsAndReturnsTheSavedFlow()

	/**
	 * A failing draft rolls back, skips the save and is rethrown.
	 *
	 * @return void
	 */
	public function testAFailingDraftRollsBackWithoutSaving(): void {
		$flow    = new Flow();
		$failure = new RuntimeException('no draft');
		$drafts  = new FlowImportDrafts(versions: $this->versions(flow: $flow, failure: $failure), db: $this->db());

		try {
			$drafts->draftThenSave(
				flow: $flow,
				save: function (): Flow {
					$this->calls[] = 'save';
					return new Flow();
				}
			);
			$this->fail(message: 'The draft failure was swallowed.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: $failure, actual: $e);
		}

		$this->assertSame(expected: ['begin', 'draft', 'rollback'], actual: $this->calls);
	}//end testAFailingDraftRollsBackWithoutSaving()

	/**
	 * A failing save rolls back the draft too and is rethrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveRollsBackTheDraft(): void {
		$flow    = new Flow();
		$failure = new RuntimeException('no save');
		$drafts  = new FlowImportDrafts(versions: $this->versions(flow: $flow), db: $this->db());

		try {
			$drafts->draftThenSave(
				flow: $flow,
				save: function () use ($failure): Flow {
					$this->calls[] = 'save';
					throw $failure;
				}
			);
			$this->fail(message: 'The save failure was swallowed.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: $failure, actual: $e);
		}

		$this->assertSame(expected: ['begin', 'draft', 'save', 'rollback'], actual: $this->calls);
	}//end testAFailingSaveRollsBackTheDraft()
}//end class
