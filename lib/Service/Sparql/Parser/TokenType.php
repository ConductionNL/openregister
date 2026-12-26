<?php

/**
 * OpenRegister TokenType.
 *
 * The kinds of token the SPARQL 1.1 grammar's terminals produce.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * A SPARQL 1.1 terminal kind.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */
enum TokenType: string {
	case IRI      = 'iri';
	case PNAME    = 'pname';
	case BNODE    = 'bnode';
	case VARIABLE = 'variable';
	case STRING   = 'string';
	case LANGTAG  = 'langtag';
	case INTEGER  = 'integer';
	case DECIMAL  = 'decimal';
	case DOUBLE   = 'double';
	case KEYWORD  = 'keyword';
	case PUNCT    = 'punct';
	case EOF      = 'eof';
}//end enum
