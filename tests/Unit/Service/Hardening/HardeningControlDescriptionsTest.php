<?php

/**
 * HardeningControlDescriptionsTest: what each control reports beside its value comes from its JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\Hardening\HardeningReportService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The control descriptions HardeningReportService::CONTROLS held, now in hardening-controls.json.
 */
class HardeningControlDescriptionsTest extends TestCase {

	/**
	 * The control ids the file describes.
	 *
	 * @return list<string>
	 */
	private function ids(): array {
		$file = dirname(__DIR__, 4) . '/lib/Service/Hardening/hardening-controls.json';

		return array_keys(json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR));
	}//end ids()

	/**
	 * Every description equals the constant it replaced, field for field and in order.
	 *
	 * @return void
	 */
	public function testTheDescriptionsEqualTheConstantTheyReplaced(): void {
		$describe     = new ReflectionMethod(HardeningReportService::class, 'describe');
		$descriptions = [];
		foreach ($this->ids() as $id) {
			$descriptions[$id] = $describe->invoke(null, $id);
		}

		$this->assertCount(expectedCount: 14, haystack: $descriptions);
		$hash = hash(algo: 'sha256', data: json_encode(value: $descriptions, flags: JSON_THROW_ON_ERROR));
		$this->assertSame(expected: '6d3171b9fd81183045c1b65c3435f4842d4ac58429b628b5eaf38bf89a9a984c', actual: $hash);
	}//end testTheDescriptionsEqualTheConstantTheyReplaced()

	/**
	 * Every described control is one the policy knows.
	 *
	 * @return void
	 */
	public function testEveryDescribedControlIsAPolicyControl(): void {
		$known = [...array_keys(HardeningPolicy::CONTROLS), ...array_keys(HardeningPolicy::REPORTED_CONTROLS)];

		$this->assertSame(expected: [], actual: array_values(array_diff($this->ids(), $known)));
	}//end testEveryDescribedControlIsAPolicyControl()
}//end class
