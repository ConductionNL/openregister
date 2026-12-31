<?php

declare(strict_types=1);

/**
 * PartyMergeMemos Unit Tests.
 *
 * Reading, writing and removing the merge memo in a link's JSON metadata, with absent, empty
 * and malformed metadata read as no metadata at all.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Listener\Support\PartyMergeMemos;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PartyMergeMemos.
 */
class PartyMergeMemosTest extends TestCase {

	/**
	 * The memo is read from the partyMerge key.
	 *
	 * @return void
	 */
	public function testMemoIsRead(): void {
		$memos = new PartyMergeMemos();

		$this->assertSame(
			['mergeId' => 'm-1', 'from' => 'p-2'],
			$memos->memoOf('{"partyMerge":{"mergeId":"m-1","from":"p-2"},"role":"owner"}')
		);
	}//end testMemoIsRead()

	/**
	 * Absent, empty, malformed or non-object metadata, and a memo that is not an object, read as no memo.
	 *
	 * @return void
	 */
	public function testNoMemo(): void {
		$memos = new PartyMergeMemos();

		$this->assertSame([], $memos->memoOf(null));
		$this->assertSame([], $memos->memoOf(''));
		$this->assertSame([], $memos->memoOf('{not json'));
		$this->assertSame([], $memos->memoOf('"a string"'));
		$this->assertSame([], $memos->memoOf('{"role":"owner"}'));
		$this->assertSame([], $memos->memoOf('{"partyMerge":"m-1"}'));
	}//end testNoMemo()

	/**
	 * Writing a memo keeps the other metadata and replaces an earlier memo.
	 *
	 * @return void
	 */
	public function testWithMemoKeepsOtherMetadata(): void {
		$memos = new PartyMergeMemos();

		$this->assertSame(
			'{"role":"owner","partyMerge":{"mergeId":"m-2"}}',
			$memos->withMemo('{"role":"owner","partyMerge":{"mergeId":"m-1"}}', ['mergeId' => 'm-2'])
		);
	}//end testWithMemoKeepsOtherMetadata()

	/**
	 * Writing a memo onto absent or malformed metadata starts from empty metadata.
	 *
	 * @return void
	 */
	public function testWithMemoOnNoMetadata(): void {
		$memos = new PartyMergeMemos();

		$this->assertSame('{"partyMerge":{"mergeId":"m-1"}}', $memos->withMemo(null, ['mergeId' => 'm-1']));
		$this->assertSame('{"partyMerge":{"mergeId":"m-1"}}', $memos->withMemo('{oops', ['mergeId' => 'm-1']));
	}//end testWithMemoOnNoMetadata()

	/**
	 * Taking the memo out keeps the rest, and leaves null when nothing is left.
	 *
	 * @return void
	 */
	public function testWithoutMemo(): void {
		$memos = new PartyMergeMemos();

		$this->assertSame('{"role":"owner"}', $memos->withoutMemo('{"role":"owner","partyMerge":{"mergeId":"m-1"}}'));
		$this->assertNull($memos->withoutMemo('{"partyMerge":{"mergeId":"m-1"}}'));
		$this->assertNull($memos->withoutMemo(null));
		$this->assertNull($memos->withoutMemo('{oops'));
	}//end testWithoutMemo()
}//end class
