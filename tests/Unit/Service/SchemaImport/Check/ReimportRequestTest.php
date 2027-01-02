<?php

/**
 * ReimportRequest tests: the parameters of a re-import are read once, with
 * flags accepted as strings, lists cleaned to names and a change notice that
 * is refused when it is not a short text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Schema\SchemaChangeNote;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests ReimportRequest.
 */
#[CoversClass(ReimportRequest::class)]
#[UsesClass(SchemaChangeNote::class)]
class ReimportRequestTest extends TestCase
{
	/**
	 * No parameters is a preview with nothing acknowledged, confirmed or relinked.
	 *
	 * @return void
	 */
	public function testNoParametersIsAPreview(): void
	{
		$request = new ReimportRequest(params: []);

		$this->assertFalse($request->apply);
		$this->assertFalse($request->acknowledgeBreaking);
		$this->assertNull($request->changeNotice);
		$this->assertSame([], $request->resolvedConflicts);
		$this->assertSame([], $request->keptConflicts);
		$this->assertSame([], $request->addProperties);
		$this->assertSame('', $request->relink);

	}//end testNoParametersIsAPreview()

	/**
	 * The ways a flag can be sent, and what each reads as.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function flags(): array
	{
		return [
			'true'             => [true, true],
			'the string true'  => ['true', true],
			'the string 1'     => ['1', true],
			'the string yes'   => ['yes', true],
			'false'            => [false, false],
			'the string false' => ['false', false],
			'the string 0'     => ['0', false],
			'a word'           => ['maybe', false],
			'null'             => [null, false],
		];

	}//end flags()

	/**
	 * Both flags accept a boolean or its string form.
	 *
	 * @param mixed $sent     The value sent.
	 * @param bool  $expected What it reads as.
	 *
	 * @return void
	 */
	#[DataProvider('flags')]
	public function testFlagsAcceptBooleansAndTheirStringForms(mixed $sent, bool $expected): void
	{
		$request = new ReimportRequest(params: ['apply' => $sent, 'acknowledgeBreaking' => $sent]);

		$this->assertSame($expected, $request->apply);
		$this->assertSame($expected, $request->acknowledgeBreaking);

	}//end testFlagsAcceptBooleansAndTheirStringForms()

	/**
	 * The lists keep the property names and drop everything that is not a string.
	 *
	 * @return void
	 */
	public function testListsKeepOnlyStringNamesAndAreReindexed(): void
	{
		$request = new ReimportRequest(
			params: [
				'resolvedConflicts' => [5 => 'name', 6 => 12, 7 => 'email', 8 => null, 9 => ['x']],
				'keptConflicts'     => 'not a list',
				'addProperties'     => ['phone'],
			]
		);

		$this->assertSame(['name', 'email'], $request->resolvedConflicts);
		$this->assertSame([], $request->keptConflicts);
		$this->assertSame(['phone'], $request->addProperties);

	}//end testListsKeepOnlyStringNamesAndAreReindexed()

	/**
	 * The older `resolveConflicts` name still fills the confirmed conflicts, and the newer name wins.
	 *
	 * @return void
	 */
	public function testResolveConflictsIsTheOlderNameOfResolvedConflicts(): void
	{
		$older = new ReimportRequest(params: ['resolveConflicts' => ['a']]);
		$both  = new ReimportRequest(params: ['resolveConflicts' => ['a'], 'resolvedConflicts' => ['b']]);

		$this->assertSame(['a'], $older->resolvedConflicts);
		$this->assertSame(['b'], $both->resolvedConflicts);

	}//end testResolveConflictsIsTheOlderNameOfResolvedConflicts()

	/**
	 * The relink reference is trimmed, and a value that is not a text is empty.
	 *
	 * @return void
	 */
	public function testRelinkIsTrimmedAndNonTextIsEmpty(): void
	{
		$this->assertSame('ggm:other', (new ReimportRequest(params: ['relink' => "  ggm:other\n"]))->relink);
		$this->assertSame('', (new ReimportRequest(params: ['relink' => 42]))->relink);
		$this->assertSame('', (new ReimportRequest(params: ['relink' => ['x']]))->relink);

	}//end testRelinkIsTrimmedAndNonTextIsEmpty()

	/**
	 * A short change notice is kept for the people who build on the schema.
	 *
	 * @return void
	 */
	public function testChangeNoticeIsKept(): void
	{
		$request = new ReimportRequest(params: ['changeNotice' => 'The email field is now required']);

		$this->assertSame('The email field is now required', $request->changeNotice);

	}//end testChangeNoticeIsKept()

	/**
	 * A change notice that is not a text is refused.
	 *
	 * @return void
	 */
	public function testAChangeNoticeThatIsNotATextIsRefused(): void
	{
		$this->expectException(InvalidArgumentException::class);

		new ReimportRequest(params: ['changeNotice' => ['not', 'text']]);

	}//end testAChangeNoticeThatIsNotATextIsRefused()

	/**
	 * A change notice over the limit is refused.
	 *
	 * @return void
	 */
	public function testAChangeNoticeOverTheLimitIsRefused(): void
	{
		$this->expectException(InvalidArgumentException::class);

		new ReimportRequest(params: ['changeNotice' => str_repeat('a', (SchemaChangeNote::MAX + 1))]);

	}//end testAChangeNoticeOverTheLimitIsRefused()
}//end class
