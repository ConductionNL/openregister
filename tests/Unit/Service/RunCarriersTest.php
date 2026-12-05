<?php

/**
 * Two run carriers with reads of their own: the joined side of an aggregation
 * join and an approved erasure being run
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Db\ErasurePreview;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\JoinedAggregation;
use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService;
use OCA\OpenRegister\Service\Gdpr\Erasure\ApprovedErasureRun;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The joined side answers its join fields, whether the key spans several
 * fields and its select aliases; the erasure run answers the subject and mode
 * the preview was approved for.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class RunCarriersTest extends TestCase {

	/**
	 * Join maps with the joined fields they answer and whether the key spans
	 * more than one field.
	 *
	 * @return array<string, array{0: array<string, string>, 1: list<string>, 2: bool}>
	 */
	public static function joinMaps(): array {
		return [
			'no join key'         => [[], [], false],
			'one field'           => [['zaak' => 'uuid'], ['uuid'], false],
			'two fields in order' => [['jaar' => 'year', 'gemeente' => 'municipality'], ['year', 'municipality'], true],
			'same joined twice'   => [['a' => 'code', 'b' => 'code'], ['code', 'code'], true],
		];
	}//end joinMaps()

	/**
	 * The joined fields come back as a list in join-key order, and the key is
	 * multi-field only with more than one of them.
	 *
	 * @param array<string, string> $onMap    Parent group field => joined field.
	 * @param list<string>          $expected The joined fields.
	 * @param bool                  $multi    Whether the key spans several fields.
	 *
	 * @return void
	 */
	#[DataProvider('joinMaps')]
	public function testTheJoinedFieldsFollowTheJoinKey(array $onMap, array $expected, bool $multi): void {
		$joined        = $this->joined();
		$joined->onMap = $onMap;

		$this->assertSame($expected, $joined->getJoinedFields());
		$this->assertSame($multi, $joined->isMultiKey());
	}//end testTheJoinedFieldsFollowTheJoinKey()

	/**
	 * The aliases are the select entries' aliases in select order; with no
	 * select there are none.
	 *
	 * @return void
	 */
	public function testTheAliasesFollowTheSelectOrder(): void {
		$joined = $this->joined();

		$this->assertSame([], $joined->getAliases());

		$joined->selectEntries = [
			['alias' => 'total', 'field' => 'amount', 'metric' => 'sum'],
			['alias' => 'cases', 'field' => 'id', 'metric' => 'count'],
		];

		$this->assertSame(['total', 'cases'], $joined->getAliases());
	}//end testTheAliasesFollowTheSelectOrder()

	/**
	 * The joined side starts with no join, select or filter and keeps the
	 * gate's verdict read-only.
	 *
	 * @return void
	 */
	public function testAJoinedSideStartsEmptyAndKeepsTheGateReadOnly(): void {
		$schema   = new Schema();
		$register = new Register();
		$joined   = new JoinedAggregation('zaken', $schema, $register, true);

		$this->assertSame('zaken', $joined->through);
		$this->assertSame($schema, $joined->schema);
		$this->assertSame($register, $joined->register);
		$this->assertTrue($joined->rowRbac);
		$this->assertSame([], $joined->onMap);
		$this->assertSame([], $joined->selectEntries);
		$this->assertSame([], $joined->filter);

		$this->expectException(Error::class);
		$joined->rowRbac = false;
	}//end testAJoinedSideStartsEmptyAndKeepsTheGateReadOnly()

	/**
	 * The erasure run answers the approved subject and mode as text.
	 *
	 * @return void
	 */
	public function testAnErasureRunAnswersTheApprovedSubjectAndMode(): void {
		$preview = new ErasurePreview();
		$preview->setSubject('999993653');
		$preview->setEraseMode('hard-delete');

		$run = new ApprovedErasureRun($preview);

		$this->assertSame('999993653', $run->subject());
		$this->assertSame('hard-delete', $run->mode());
		$this->assertSame($preview, $run->record);
		$this->assertSame([], $run->hits);
		$this->assertSame([], $run->outcome);
	}//end testAnErasureRunAnswersTheApprovedSubjectAndMode()

	/**
	 * A preview without a subject answers an empty subject, and one without
	 * a mode is pseudonymised, the conservative default.
	 *
	 * @return void
	 */
	public function testAnUnsetPreviewIsAnEmptySubjectAndPseudonymised(): void {
		$run = new ApprovedErasureRun(new ErasurePreview());

		$this->assertSame('', $run->subject());
		$this->assertSame(DataSubjectRequestService::ERASE_MODE_PSEUDONYMISE, $run->mode());
	}//end testAnUnsetPreviewIsAnEmptySubjectAndPseudonymised()

	/**
	 * A joined side over a fresh schema and register, row RBAC off.
	 *
	 * @return JoinedAggregation
	 */
	private function joined(): JoinedAggregation {
		return new JoinedAggregation('through', new Schema(), new Register(), false);
	}//end joined()
}//end class
