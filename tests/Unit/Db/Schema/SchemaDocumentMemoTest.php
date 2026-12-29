<?php

declare(strict_types=1);

/**
 * SchemaDocumentMemo unit tests
 *
 * The memo keeps one rendered schema document per fingerprint of the fields it
 * is rendered from. These tests lock that a document is rendered once per
 * distinct set of fields, that different fields never share a document, that
 * fields without a JSON fingerprint are rendered every time and never kept, and
 * that a full memo starts over.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\SchemaDocumentMemo;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the per-process memo of rendered schema documents.
 */
class SchemaDocumentMemoTest extends TestCase {

	/**
	 * Start every test with an empty memo.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new SchemaDocumentMemo())->forget();
	}//end setUp()

	/**
	 * Leave an empty memo for the next test class.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new SchemaDocumentMemo())->forget();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The same fields render once; the second ask is answered from the memo.
	 *
	 * @return void
	 */
	public function testTheSameFieldsRenderOnce(): void {
		$calls = 0;
		$render = function () use (&$calls): array {
			$calls++;
			return ['title' => 'Zaak', 'call' => $calls];
		};

		$first = (new SchemaDocumentMemo())->document(fields: ['a', 1], render: $render);
		$second = (new SchemaDocumentMemo())->document(fields: ['a', 1], render: $render);

		$this->assertSame(1, $calls);
		$this->assertSame(['title' => 'Zaak', 'call' => 1], $first);
		$this->assertSame($first, $second);
		$this->assertSame(1, (new SchemaDocumentMemo())->size());
	}//end testTheSameFieldsRenderOnce()

	/**
	 * Different fields get their own document, even when only one value differs.
	 *
	 * @return void
	 */
	public function testDifferentFieldsDoNotShareADocument(): void {
		$one = (new SchemaDocumentMemo())->document(fields: ['a', ['x' => 1]], render: fn (): array => ['n' => 1]);
		$two = (new SchemaDocumentMemo())->document(fields: ['a', ['x' => 2]], render: fn (): array => ['n' => 2]);

		$this->assertSame(['n' => 1], $one);
		$this->assertSame(['n' => 2], $two);
		$this->assertSame(2, (new SchemaDocumentMemo())->size());
	}//end testDifferentFieldsDoNotShareADocument()

	/**
	 * Fields that do not encode as JSON are rendered on every ask and never kept.
	 *
	 * @return void
	 */
	public function testFieldsWithoutAFingerprintAreNeverKept(): void {
		$calls = 0;
		$render = function () use (&$calls): array {
			$calls++;
			return ['call' => $calls];
		};
		$invalid = ["\xB1\x31"];

		$this->assertSame(['call' => 1], (new SchemaDocumentMemo())->document(fields: $invalid, render: $render));
		$this->assertSame(['call' => 2], (new SchemaDocumentMemo())->document(fields: $invalid, render: $render));
		$this->assertSame(0, (new SchemaDocumentMemo())->size());
	}//end testFieldsWithoutAFingerprintAreNeverKept()

	/**
	 * A caller that changes its copy does not change the remembered document.
	 *
	 * @return void
	 */
	public function testACallersCopyIsItsOwn(): void {
		$copy = (new SchemaDocumentMemo())->document(fields: ['c'], render: fn (): array => ['required' => ['naam']]);
		$copy['required'][] = 'extra';

		$again = (new SchemaDocumentMemo())->document(fields: ['c'], render: fn (): array => ['required' => ['other']]);

		$this->assertSame(['required' => ['naam']], $again);
	}//end testACallersCopyIsItsOwn()

	/**
	 * A full memo starts over: the document past the limit is the only one kept.
	 *
	 * @return void
	 */
	public function testAFullMemoStartsOver(): void {
		for ($i = 0; $i < SchemaDocumentMemo::LIMIT; $i++) {
			(new SchemaDocumentMemo())->document(fields: [$i], render: fn (): array => ['i' => $i]);
		}

		$this->assertSame(SchemaDocumentMemo::LIMIT, (new SchemaDocumentMemo())->size());

		$overflow = (new SchemaDocumentMemo())->document(fields: ['overflow'], render: fn (): array => ['i' => 'overflow']);

		$this->assertSame(['i' => 'overflow'], $overflow);
		$this->assertSame(1, (new SchemaDocumentMemo())->size());
		$this->assertSame(['i' => 'again'], (new SchemaDocumentMemo())->document(fields: [0], render: fn (): array => ['i' => 'again']));
	}//end testAFullMemoStartsOver()

	/**
	 * Forgetting empties the memo, so the next ask renders again.
	 *
	 * @return void
	 */
	public function testForgetEmptiesTheMemo(): void {
		(new SchemaDocumentMemo())->document(fields: ['f'], render: fn (): array => ['v' => 1]);
		(new SchemaDocumentMemo())->forget();

		$this->assertSame(0, (new SchemaDocumentMemo())->size());
		$this->assertSame(['v' => 2], (new SchemaDocumentMemo())->document(fields: ['f'], render: fn (): array => ['v' => 2]));
	}//end testForgetEmptiesTheMemo()
}//end class
