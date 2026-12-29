<?php

/**
 * Unit tests for DashboardPanelAnswers — the panel selection and answers of the dashboard's panels endpoint.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Controller\Support\DashboardPanelAnswers;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DashboardPanelAnswersTest extends TestCase {

	/**
	 * Three panel reads: two answering, one throwing.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 */
	private function reads(): array {
		return [
			'a' => fn (): JSONResponse => new JSONResponse(['n' => 1]),
			'b' => fn (): JSONResponse => new JSONResponse(['error' => 'no'], 403),
			'c' => fn (): JSONResponse => throw new RuntimeException('bad date'),
		];
	}

	public function testNoListOrAnEmptyListAsksForEveryPanel(): void {
		$answers = new DashboardPanelAnswers();

		$this->assertSame(['a', 'b', 'c'], array_keys($answers->only(reads: $this->reads(), panels: null)));
		$this->assertSame(['a', 'b', 'c'], array_keys($answers->only(reads: $this->reads(), panels: ' , ')));
	}

	public function testOnlyTheNamedPanelsAreKeptAndAnUnknownKeyIsLeftOut(): void {
		$picked = (new DashboardPanelAnswers())->only(reads: $this->reads(), panels: ' c, a ,zzz');

		$this->assertSame(['a', 'c'], array_keys($picked));
	}

	public function testEachReadAnswersItsStatusAndDataAndAThrowAnswers500(): void {
		$this->assertSame(
			[
				'a' => ['status' => 200, 'data' => ['n' => 1]],
				'b' => ['status' => 403, 'data' => ['error' => 'no']],
				'c' => ['status' => 500, 'data' => ['error' => 'bad date']],
			],
			(new DashboardPanelAnswers())->of(reads: $this->reads())
		);
	}

	public function testAMissingRegisterOrSchemaAnswers404(): void {
		$answers = new DashboardPanelAnswers();
		$notFound = new DoesNotExistException('row');

		$register = $answers->calculationFailure(error: new RuntimeException('Register not found: 7', 0, $notFound));
		$this->assertSame([404, ['error' => 'Register not found']], [$register->getStatus(), $register->getData()]);

		$schema = $answers->calculationFailure(error: new RuntimeException('Schema lookup', 0, $notFound));
		$this->assertSame([404, ['error' => 'Schema not found']], [$schema->getStatus(), $schema->getData()]);
	}

	public function testAnyOtherFailureAnswers500WithTheMessage(): void {
		$answer = (new DashboardPanelAnswers())->calculationFailure(error: new RuntimeException('disk'));

		$this->assertSame(500, $answer->getStatus());
		$this->assertSame(['status' => 'error', 'message' => 'disk'], array_slice($answer->getData(), 0, 2));
		$this->assertArrayHasKey('timestamp', $answer->getData());
	}
}
