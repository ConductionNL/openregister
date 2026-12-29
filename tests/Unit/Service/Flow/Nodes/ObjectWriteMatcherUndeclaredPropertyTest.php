<?php

/**
 * A match naming a property the schema does not declare fails before any query runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-match-that-could-never-resolve-is-refused
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteMatcher;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTemplate;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The matcher, with a lookup that must never be reached.
 */
class ObjectWriteMatcherUndeclaredPropertyTest extends TestCase {

	public function testAMatchThatCouldNeverResolveIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('runAs');
		$objects->expects($this->never())->method('findAll');

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args=[]): string => vsprintf(str_replace(['%1$s', '%2$s'], ['%s', '%s'], $text), $args)
		);

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setProperties(['kenteken' => ['type' => 'string'], 'merk' => ['type' => 'string']]);
		$plan        = new ObjectWritePlan(config: [], owner: $this->createMock(IUser::class), register: $register, schema: $schema);
		$plan->pairs = [['property' => 'nonsense', 'value' => '{{ id }}']];

		try {
			(new ObjectWriteMatcher($objects, new ObjectWriteTemplate(), $l10n))->find($plan, ['id' => 'AB-12-CD']);
			$this->fail('a match on an undeclared property must fail');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('"nonsense"', $e->getMessage(), 'the error names the property');
		}
	}
}//end class
