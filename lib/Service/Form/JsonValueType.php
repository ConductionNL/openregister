<?php

/**
 * OpenRegister JsonValueType
 *
 * Names the JSON type of a PHP value, for judging a form's fixed values.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * The JSON type of a PHP value: null, boolean, integer, number, string,
 * array for a list, and object for anything else.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */
final class JsonValueType
{

    /**
     * The JSON type of each PHP type a fixed value can have, by get_debug_type().
     *
     * Anything else is an object, or an array when it is a list.
     *
     * @var array<string, string>
     */
    private const JSON_TYPES = [
        'null'   => 'null',
        'bool'   => 'boolean',
        'int'    => 'integer',
        'float'  => 'number',
        'string' => 'string',
    ];

    /**
     * The JSON type of a PHP value.
     *
     * @param mixed $value The value.
     *
     * @return string The JSON type name.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
     */
    public function of(mixed $value): string
    {
        $type = (self::JSON_TYPES[get_debug_type($value)] ?? 'object');
        if (is_array($value) === true && array_is_list($value) === true) {
            return 'array';
        }

        return $type;
    }//end of()
}//end class
