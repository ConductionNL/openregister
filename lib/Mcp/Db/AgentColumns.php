<?php

/**
 * OpenRegister Agent columns
 *
 * The column types of the Agent entity and the way hydrate() reads each
 * column from an input array.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Entity
 * @package  OCA\OpenRegister\Mcp\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Db;

use Symfony\Component\Uid\Uuid;

/**
 * Column map of the Agent entity.
 */
final class AgentColumns
{
    /**
     * The value of every hydrated column, read camelCase first, then the
     * snake_case fallback, then the default. A missing or empty uuid gets a
     * fresh v4 uuid.
     *
     * @param array<string, mixed> $object The input array
     *
     * @return array<string, mixed> Column => value, uuid first
     */
    public static function hydrationValues(array $object): array
    {
        $uuid = Uuid::v4()->toRfc4122();
        if (empty($object['uuid'] ?? null) === false) {
            $uuid = $object['uuid'];
        }

        $values = ['uuid' => $uuid];
        foreach (self::tables()['hydrated'] as $column => [$fallback, $default]) {
            $values[$column] = $object[$column] ?? $object[$fallback ?? $column] ?? $default;
        }

        return $values;
    }//end hydrationValues()

    /**
     * Column name => entity type, in declaration order.
     *
     * @return array<string, string> The column types
     */
    public static function types(): array
    {
        return self::tables()['types'];
    }//end types()

    /**
     * The column tables, read once per process from agent-columns.json beside this class.
     *
     * `types` maps each column to its entity type; `hydrated` maps each column
     * hydrate() sets (after the uuid), in that order, to [snake_case fallback key
     * or null, default].
     *
     * @return array{types: array<string, string>, hydrated: array<string, array{0: string|null, 1: mixed}>} The tables
     */
    private static function tables(): array
    {
        static $tables = null;
        if ($tables === null) {
            $tables = json_decode((string) file_get_contents(__DIR__.'/agent-columns.json'), true, 4, JSON_THROW_ON_ERROR);
        }

        return $tables;
    }//end tables()
}//end class
