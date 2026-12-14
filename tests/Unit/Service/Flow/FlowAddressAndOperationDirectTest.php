<?php

/**
 * A webhook trigger names its address; an object write step reads its operation.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteConfigValidator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Calls FlowWebhookSecrets::address() and ObjectWriteConfigValidator::operation() by name.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class FlowAddressAndOperationDirectTest extends TestCase {

	/**
	 * A webhook flow is called on the app's hooks route with its token.
	 *
	 * @return void
	 */
	public function testTheWebhookAddressCarriesTheToken(): void {
		$this->assertSame(
			expected: '/index.php/apps/openregister/api/v1/flows/hooks/a1b2c3',
			actual: FlowWebhookSecrets::address(token: 'a1b2c3')
		);
	}//end testTheWebhookAddressCarriesTheToken()

	/**
	 * Each configured operation with what the validator reads from it.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function operations(): array {
		return [
			'plain'          => [['operation' => 'create'], 'create'],
			'case and space' => [['operation' => '  UpDate '], 'update'],
			'missing'        => [[], ''],
			'not a string'   => [['operation' => ['create']], ''],
			'null'           => [['operation' => null], ''],
		];
	}//end operations()

	/**
	 * The operation is read trimmed and lower-cased, and empty when absent or not text.
	 *
	 * @param array<string, mixed> $config   The step config.
	 * @param string               $expected The operation read.
	 *
	 * @return void
	 */
	#[DataProvider('operations')]
	public function testTheOperationIsReadNormalised(array $config, string $expected): void {
		$validator = new ObjectWriteConfigValidator(l10n: $this->createMock(originalClassName: IL10N::class));

		$this->assertSame(expected: $expected, actual: $validator->operation(config: $config));
	}//end testTheOperationIsReadNormalised()
}//end class
