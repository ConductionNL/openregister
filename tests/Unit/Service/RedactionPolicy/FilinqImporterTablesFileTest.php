<?php

/**
 * The fixed tables FilinqRuleMapper reads from filinq-importer-tables.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\FilinqRuleMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Each list reads its own filinq fields, anything but `always` reads the consent fields, and the
 * match types are the four the engine knows.
 */
#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\FilinqRuleMapper::class)]
class FilinqImporterTablesFileTest extends TestCase {
	private static function call(string $method, mixed ...$args): array {
		return (new ReflectionMethod(FilinqRuleMapper::class, $method))->invoke(null, ...$args);
	}

	public function testEachListReadsItsOwnFields(): void {
		$this->assertSame(['name' => 'primaryName', 'authority' => 'legalAuthority', 'reason' => 'reason'], self::call('listFields', 'always'));
		$this->assertSame(['name' => 'entityText', 'authority' => 'legalBasis', 'reason' => 'notes'], self::call('listFields', 'never'));
		$this->assertSame(self::call('listFields', 'never'), self::call('listFields', 'anything else'));
	}

	public function testTheMatchTypesAreTheFourTheEngineKnows(): void {
		$this->assertSame(['exact', 'normalized', 'bsn', 'kvk'], self::call('tables')['matchTypes']);
	}
}
