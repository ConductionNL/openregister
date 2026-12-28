<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateProvider;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRequest;
use PHPUnit\Framework\TestCase;

/**
 * The request and the provider of an aggregate run carry what they were given.
 */
class HandoffAggregateValuesTest extends TestCase {

	/**
	 * Both value objects keep their parts.
	 *
	 * @return void
	 */
	public function testTheValuesKeepTheirParts(): void {
		$request  = new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'time-to-invoice');
		$schema   = new Schema();
		$register = new Register();
		$provider = new HandoffAggregateProvider(schema: $schema, register: $register, fieldMap: ['members' => 'lines']);

		self::assertSame(expected: ['hours', 'time-entry', 'time-to-invoice'], actual: [$request->register, $request->schema, $request->handoffId]);
		self::assertSame(expected: $schema, actual: $provider->schema);
		self::assertSame(expected: $register, actual: $provider->register);
		self::assertSame(expected: ['members' => 'lines'], actual: $provider->fieldMap);
	}//end testTheValuesKeepTheirParts()
}//end class
