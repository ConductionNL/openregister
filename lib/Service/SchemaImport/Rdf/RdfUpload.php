<?php

/**
 * OpenRegister RDF Upload
 *
 * The provider an uploaded Turtle or JSON-LD file is read through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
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

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Wraps an uploaded document in a virtual provider (kind rdf-upload, id upload), capped at 8 MiB.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfUpload
{

    /**
     * The provider kind of an upload.
     *
     * @var string
     */
    public const KIND = 'rdf-upload';

    /**
     * The largest body accepted, in bytes.
     *
     * @var int
     */
    public const MAX_BYTES = 8388608;

    /**
     * The provider id an upload records in its provenance.
     *
     * @var string
     */
    public const PROVIDER_ID = 'upload';

    /**
     * The virtual provider for an uploaded document.
     *
     * @param string $body     The document text.
     * @param string $fileName The uploaded file name.
     * @param string $format   turtle, jsonld or auto.
     *
     * @return SchemaProvider The provider; its config carries the body.
     *
     * @throws SchemaFetchException document_too_large (422) over 8 MiB, rdf_parse_failed when the body is empty.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function provider(string $body, string $fileName, string $format='auto'): SchemaProvider
    {
        if (strlen($body) > self::MAX_BYTES) {
            throw new SchemaFetchException(
                record: [
                    'errorCode'  => 'document_too_large',
                    'httpStatus' => 422,
                    'message'    => 'The file is larger than 8 MiB and cannot be imported.',
                ]
            );
        }

        if (trim($body) === '') {
            throw new SchemaFetchException(
                record: [
                    'errorCode'  => 'rdf_parse_failed',
                    'httpStatus' => 422,
                    'message'    => 'The file is empty.',
                ]
            );
        }

        $title = 'Upload';
        if ($fileName !== '') {
            $title = $fileName;
        }

        return new SchemaProvider(
            record: [
                'id'      => self::PROVIDER_ID,
                'preset'  => null,
                'enabled' => true,
                'license' => [],
                'kind'    => self::KIND,
                'dialect' => RdfImporter::DIALECT,
                'title'   => $title,
                'config'  => ['body' => $body, 'fileName' => basename($fileName), 'format' => $format],
            ]
        );
    }//end provider()
}//end class
