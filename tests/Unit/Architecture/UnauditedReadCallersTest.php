<?php

/**
 * Every caller of findSilent() in lib/ is a reviewed one.
 *
 * findSilent() reads an object without writing an audit-trail row. That is
 * right for a re-read inside a write that is itself audited, for a system job
 * and for a lookup whose result is not handed to anyone; it is wrong for a
 * read whose object is served to a caller. Nothing in the signature tells the
 * two apart, so this test scans lib/ for calls of findSilent( and refuses any
 * file that is not in ALLOWED below, each with the reason it may skip the
 * audit row.
 *
 * The list may only shrink: a new caller uses the audited find(), or is added
 * here after review with its reason; an entry whose file no longer calls
 * findSilent() must be removed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-sensitive-data-reads-must-be-audited
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class UnauditedReadCallersTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The files under lib/ that may call findSilent(), each with why the read needs no audit row.
	 *
	 * @var array<string, string>
	 */
	private const ALLOWED = [
		'lib/Service/ObjectService.php' => 'The facade of findSilent() itself, delegating to the GetObject handler.',
		'lib/Controller/ObjectsController.php' => 'PUT and PATCH read the stored object before the write; the write is audited and its result is what the caller gets.',
		'lib/Mcp/BuiltIn/SchemaDerivedToolProvider.php' => 'The update tool reads the stored object to merge into; the save that follows is audited.',
		'lib/Service/Object/ScopedObjectReads.php' => 'The scoped twin of findSilent(): forwards to ObjectService::findSilent() with the scope\'s flags, for callers already listed here.',
		'lib/Service/Object/CorrectionService.php' => 'Reads the record a correction rewrites; the correction is saved and recorded on the audit trail.',
		'lib/BackgroundJob/OriginalRetentionJob.php' => 'System job deciding whether an original may go; the deletion it makes is audited.',
		'lib/Service/Operations/ReindexSelectionService.php' => 'System reindex; the object goes to the search index, not to a caller.',
		'lib/Service/Import/BaseImportFiles.php' => 'An import attaching a file to an object it just wrote; the file write is the event.',
		'lib/Service/Flow/Nodes/WriteFileNode.php' => 'Resolves the object a flow writes a file on, after the write right is checked; nothing is read out.',
		'lib/Service/Flow/Nodes/AuditTrailNode.php' => 'Resolves the object only to its uuid, to read its trail as the acting identity; the object is not handed on.',
		'lib/Listener/SlotOccupantAuditListener.php' => 'Reads the object for the audit entry this listener writes itself.',
		'lib/Search/FileHitSearch.php' => 'A search hit, checked as the caller, the way a list or search result is; per-object reads are not audited for lists.',
	];

	/**
	 * The detector counts real calls and ignores declarations, comments, strings and other names.
	 *
	 * @return void
	 */
	public function testTheDetectorCountsOnlyCalls(): void {
		$source = <<<'PHP'
		<?php
		interface I { public function findSilent(string $id): object; }
		// $this->objects->findSilent($id) in a comment
		/** @see ObjectService::findSilent() */
		$a = $this->objects->findSilent(id: $id);
		$b = $service?->findSilent ($id);
		$c = Facade::findSilent($id);
		$d = 'findSilent(';
		$e = $this->objects->findSilentLater($id);
		$f = $this->objects->find($id);
		PHP;

		$this->assertSame(3, self::callsIn(source: $source));
	}//end testTheDetectorCountsOnlyCalls()

	/**
	 * Every file in lib/ that calls findSilent() is on the reviewed list.
	 *
	 * @return void
	 */
	public function testEveryCallerIsReviewed(): void {
		$unreviewed = array_diff(array_keys(self::callers()), array_keys(self::ALLOWED));

		$this->assertSame(
			[],
			array_values($unreviewed),
			"These files read an object with findSilent(), which writes no audit-trail row:\n  "
			. implode("\n  ", $unreviewed)
			. "\nUse the audited find() when the object is served to a caller. Only when skipping the"
			. ' audit row is right (a re-read inside an audited write, a system job, a lookup that hands'
			. ' nothing on) add the file to ALLOWED in ' . basename(__FILE__) . ' with a one-line reason after review.'
		);
	}//end testEveryCallerIsReviewed()

	/**
	 * Every reviewed entry still calls findSilent() and carries a reason, so the list only shrinks.
	 *
	 * @return void
	 */
	public function testTheListHoldsNoStaleOrUnexplainedEntry(): void {
		$stale = array_diff(array_keys(self::ALLOWED), array_keys(self::callers()));

		$this->assertSame(
			[],
			array_values($stale),
			'These files no longer call findSilent(); remove them from ALLOWED in ' . basename(__FILE__) . ".\n  " . implode("\n  ", $stale)
		);

		foreach (self::ALLOWED as $file => $reason) {
			$this->assertNotSame('', trim($reason), $file . ' is allowed without a reason.');
		}
	}//end testTheListHoldsNoStaleOrUnexplainedEntry()

	/**
	 * The files under lib/ that call findSilent(), keyed by their path from the app root.
	 *
	 * @return array<string, int> Calls per file.
	 */
	private static function callers(): array {
		$root    = realpath(self::ROOT);
		$callers = [];
		$files   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			if (str_contains($source, 'findSilent') === false) {
				continue;
			}

			$calls = self::callsIn(source: $source);
			if ($calls > 0) {
				$callers[substr($file->getPathname(), strlen($root) + 1)] = $calls;
			}
		}

		ksort($callers);
		return $callers;
	}//end callers()

	/**
	 * The calls of findSilent in one PHP source: the name after ->, ?-> or ::, followed by (.
	 *
	 * @param string $source The PHP source.
	 *
	 * @return int The number of calls.
	 */
	private static function callsIn(string $source): int {
		$tokens = array_values(
			array_filter(
				token_get_all($source),
				static fn ($token): bool => (is_array($token) === false || in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) === false)
			)
		);

		$calls = 0;
		foreach ($tokens as $i => $token) {
			if (is_array($token) === false || $token[0] !== T_STRING || $token[1] !== 'findSilent') {
				continue;
			}

			$before = ($tokens[$i - 1] ?? null);
			$after  = ($tokens[$i + 1] ?? null);
			$member = (is_array($before) === true && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true));
			if ($member === true && $after === '(') {
				$calls++;
			}
		}

		return $calls;
	}//end callsIn()
}//end class
