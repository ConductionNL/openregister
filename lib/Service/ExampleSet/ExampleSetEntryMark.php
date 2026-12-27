<?php

/**
 * OpenRegister ExampleSetEntryMark
 *
 * Marks a written app config record entry for the kind of value it holds.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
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

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * A secret entry keeps only a fingerprint of the value written, never the
 * value; a floor entry says it is one.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-config-and-undo-exactly-that-req-exs-015
 */
final class ExampleSetEntryMark
{
    /**
     * Mark a written entry for its kind: a secret keeps only a fingerprint, a floor says so.
     *
     * @param ExampleSetConfigValue $target The value that was written.
     * @param array<string, mixed>  $entry  The entry so far.
     *
     * @return array<string, mixed> The entry, marked.
     *
     * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-config-and-undo-exactly-that-req-exs-015
     */
    public function marked(ExampleSetConfigValue $target, array $entry): array
    {
        if ($target->kind === ExampleSetConfigValue::KIND_SECRET) {
            // The record never holds the run password: a fingerprint tells the written value from a later one.
            $entry['new']         = '';
            $entry['secret']      = true;
            $entry['fingerprint'] = hash('sha256', $target->value);
        }

        if ($target->kind === ExampleSetConfigValue::KIND_FLOOR) {
            $entry['atLeast'] = true;
        }

        return $entry;
    }//end marked()
}//end class
