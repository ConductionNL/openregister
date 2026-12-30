<?php

/**
 * How a written app config record entry is marked for its kind.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-config-and-undo-exactly-that-req-exs-015
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryMark;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A secret keeps only a fingerprint, a floor says so, an exact value is left as it is.
 */
#[CoversClass(ExampleSetEntryMark::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue::class)]
final class ExampleSetEntryMarkTest extends TestCase
{
    /**
     * A secret entry drops the value and keeps its SHA-256 fingerprint.
     *
     * @return void
     */
    public function testASecretKeepsOnlyAFingerprint(): void
    {
        $target = new ExampleSetConfigValue(at: new ExampleSetConfigKey(app: 'app', key: 'pw'), value: 's3cret', kind: ExampleSetConfigValue::KIND_SECRET);

        $entry = (new ExampleSetEntryMark())->marked(target: $target, entry: ['app' => 'app', 'key' => 'pw', 'new' => 's3cret']);

        self::assertSame(
            ['app' => 'app', 'key' => 'pw', 'new' => '', 'secret' => true, 'fingerprint' => hash('sha256', 's3cret')],
            $entry
        );
    }//end testASecretKeepsOnlyAFingerprint()

    /**
     * A floor entry keeps its value and is marked atLeast.
     *
     * @return void
     */
    public function testAFloorIsMarkedAtLeast(): void
    {
        $target = new ExampleSetConfigValue(at: new ExampleSetConfigKey(app: 'app', key: 'max'), value: '5', kind: ExampleSetConfigValue::KIND_FLOOR);

        self::assertSame(['new' => '5', 'atLeast' => true], (new ExampleSetEntryMark())->marked(target: $target, entry: ['new' => '5']));
    }//end testAFloorIsMarkedAtLeast()

    /**
     * An exact entry is left as it is.
     *
     * @return void
     */
    public function testAnExactValueIsLeftAsItIs(): void
    {
        $target = new ExampleSetConfigValue(at: new ExampleSetConfigKey(app: 'app', key: 'k'), value: 'v');

        self::assertSame(['new' => 'v'], (new ExampleSetEntryMark())->marked(target: $target, entry: ['new' => 'v']));
    }//end testAnExactValueIsLeftAsItIs()
}//end class
