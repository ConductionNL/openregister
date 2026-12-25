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
        $this->guard(body: $body);

        $title = 'Upload';
        if ($fileName !== '') {
            $title = $fileName;
        }

        $record = ['id' => self::PROVIDER_ID, 'preset' => null, 'enabled' => true, 'license' => [], 'kind' => self::KIND, 'title' => $title];
        $record['dialect'] = RdfImporter::DIALECT;
        $record['config']  = ['body' => $body, 'fileName' => basename($fileName), 'format' => $format];
        return new SchemaProvider(record: $record);
    }//end provider()

    /**
     * Refuses a body over 8 MiB or an empty one.
     *
     * @param string $body The document text.
     *
     * @return void
     *
     * @throws SchemaFetchException document_too_large or rdf_parse_failed (422).
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function guard(string $body): void
    {
        if (strlen($body) > self::MAX_BYTES) {
            throw $this->refused(code: 'document_too_large', message: 'The file is larger than 8 MiB and cannot be imported.');
        }

        if (trim($body) === '') {
            throw $this->refused(code: 'rdf_parse_failed', message: 'The file is empty.');
        }
    }//end guard()

    /**
     * The 422 refusal of an upload.
     *
     * @param string $code    The error code.
     * @param string $message The message.
     *
     * @return SchemaFetchException The refusal.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function refused(string $code, string $message): SchemaFetchException
    {
        return new SchemaFetchException(record: ['errorCode' => $code, 'httpStatus' => 422, 'message' => $message]);
    }//end provider()
}//end class
