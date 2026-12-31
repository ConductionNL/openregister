<?php

/**
 * OpenRegister Schema Import dialect from a class constant
 *
 * The dialect() method of an importer that names its dialect in a DIALECT constant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * Answers dialect() with the using class's DIALECT constant.
 *
 * The JSON Schema and RDF importers both used to carry the same method; this is its one home.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 */
trait DialectFromConstant
{
    /**
     * The dialect this importer reads.
     *
     * @return string The dialect key, the using class's DIALECT constant.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    public function dialect(): string
    {
        return self::DIALECT;
    }//end dialect()
}//end trait
