<?php

/**
 * The per-batch capacity suggester of the anonymisation pass (officials
 * register first, then role words, else unknown) and the small accessors of
 * an RBAC access call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\PersonDetectionSourcesInterface;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * PersonCapacity::forBatch and RbacAccessCall.
 */
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\PersonCapacity::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\CapacitySuggester::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PersonCapacityAndAccessCallTest extends TestCase {

	public function testWithoutSettingsOrOfficialsANameWithoutRoleWordsIsUnknown(): void {
		$suggest = (new PersonCapacity())->forBatch();

		$this->assertSame(
			['capacity' => CapacityPolicy::UNKNOWN, 'capacitySource' => 'none'],
			$suggest('J. Bakker', 'J. Bakker schreef een brief.')
		);
	}//end testWithoutSettingsOrOfficialsANameWithoutRoleWordsIsUnknown()

	public function testTheOfficialsFromTheConfiguredSourceDecideFirst(): void {
		$source   = ['register' => 'medewerkers', 'schema' => 'functionaris'];
		$settings = $this->createMock(PersonDetectionSourcesInterface::class);
		$settings->method('capacityPolicy')->willReturn(CapacityPolicy::fromStored(stored: null));
		$settings->method('officialsSource')->willReturn($source);
		$officials = $this->createMock(OfficialsDirectory::class);
		$officials->expects($this->once())->method('officials')->with($source)
			->willReturn([['name' => 'Marit de Vries', 'capacity' => CapacityPolicy::PUBLIC_OFFICE]]);

		$suggest = (new PersonCapacity($settings, $officials))->forBatch();

		$this->assertSame(
			['capacity' => CapacityPolicy::PUBLIC_OFFICE, 'capacitySource' => 'officials-register'],
			$suggest('Marit de Vries', 'Marit de Vries')
		);
		$this->assertSame('none', $suggest('Piet Jansen', 'Piet Jansen')['capacitySource']);
	}//end testTheOfficialsFromTheConfiguredSourceDecideFirst()

	public function testWithoutSettingsTheOfficialsAreAskedWithoutASource(): void {
		$officials = $this->createMock(OfficialsDirectory::class);
		$officials->expects($this->once())->method('officials')->with(null)->willReturn([]);

		(new PersonCapacity(null, $officials))->forBatch();
	}//end testWithoutSettingsTheOfficialsAreAskedWithoutASource()

	public function testTheSuggestionCarriesOnlyCapacityAndSource(): void {
		$suggestion = (new PersonCapacity())->forBatch()('X', 'X');

		$this->assertSame(['capacity', 'capacitySource'], array_keys($suggestion));
	}//end testTheSuggestionCarriesOnlyCapacityAndSource()

	public function testTheAuthorizationColumnCarriesTheTablePrefix(): void {
		$this->assertSame('t._authorization', (new RbacAccessCall(new Schema(), 't.'))->authorizationColumn());
		$this->assertSame('_authorization', (new RbacAccessCall(new Schema()))->authorizationColumn());
	}//end testTheAuthorizationColumnCarriesTheTablePrefix()

	public function testActionAndTableAreSetFluently(): void {
		$call = new RbacAccessCall(new Schema());

		$this->assertSame('read', $call->action);
		$this->assertSame($call, $call->forAction('update')->onTable('or_r1_s2'));
		$this->assertSame('update', $call->action);
		$this->assertSame('or_r1_s2', $call->tableName);
	}//end testActionAndTableAreSetFluently()

	public function testTheCallerIsAdminByTheAdminGroupUnlessSaidExplicitly(): void {
		$call = new RbacAccessCall(new Schema());
		$call->userGroups = ['staff', 'admin'];
		$this->assertTrue($call->callerIsAdmin());

		$call->userGroups = ['Admin', 'staff'];
		$this->assertFalse($call->callerIsAdmin());

		$call->administrator = true;
		$this->assertTrue($call->callerIsAdmin());

		$call->userGroups    = ['admin'];
		$call->administrator = false;
		$this->assertFalse($call->callerIsAdmin());
	}//end testTheCallerIsAdminByTheAdminGroupUnlessSaidExplicitly()
}//end class
