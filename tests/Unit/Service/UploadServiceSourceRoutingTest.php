<?php

/**
 * Covers UploadService's source-routing paths, which had no test at all.
 *
 * WHY THIS EXISTS. Until 2026-08-26 this class declared `private readonly
 * Client $client` and had NO CONSTRUCTOR, so `getUploadedJson()` died with
 * "Typed property UploadService::$client must not be accessed before
 * initialization" the moment an upload took the `url` branch. The class was
 * unreachable, so its four private helpers — removeInternalParameters,
 * validateUploadSource, processFileUpload, processUrlUpload — were never
 * exercised by anything.
 *
 * Now that it constructs, those paths are reachable and are pinned here. Every
 * one is driven through the PUBLIC entry point rather than by reflection: a
 * test that reaches past the public surface proves the helper works, not that
 * the routing to it does, and the routing is exactly what was broken.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Files\Service\UploadService;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * Source routing in UploadService::getUploadedJson().
 */
class UploadServiceSourceRoutingTest extends TestCase
{


    /**
     * The service under test, built through its real constructor.
     *
     * @return UploadService The service.
     */
    private function service(): UploadService
    {
        return new UploadService();

    }//end service()


    /**
     * No file/url/json key yields a 400 rather than a fatal.
     *
     * This is the branch `validateUploadSource()` owns, and the one an empty
     * POST body takes.
     *
     * @return void
     */
    public function testMissingEverySourceKeyReturnsA400(): void
    {
        $result = $this->service()->getUploadedJson([]);

        $this->assertInstanceOf(JSONResponse::class, $result);
        $this->assertSame(400, $result->getStatus());
        $this->assertSame(
            'Missing one of these keys in your POST body: file, url or json.',
            $result->getData()['error']
        );

    }//end testMissingEverySourceKeyReturnsA400()


    /**
     * Underscore-prefixed keys are stripped BEFORE the source check runs.
     *
     * This is the ordering that matters: `_limit` and friends are control
     * params, so a body carrying only those has no upload source and must be
     * rejected. If the strip ran after validation, `_limit=10` would read as a
     * source and the request would fall through to the json branch with no
     * json key.
     *
     * @return void
     */
    public function testInternalParametersAreStrippedBeforeValidation(): void
    {
        $result = $this->service()->getUploadedJson(
            [
                '_limit'  => 10,
                '_page'   => 2,
                '_search' => 'x',
            ]
        );

        $this->assertInstanceOf(JSONResponse::class, $result);
        $this->assertSame(
            400,
            $result->getStatus(),
            'a body of nothing but control params carries no upload source'
        );

    }//end testInternalParametersAreStrippedBeforeValidation()


    /**
     * A real source survives the strip alongside control params.
     *
     * The mirror of the test above: stripping must remove ONLY the underscore
     * keys, so `json` still routes.
     *
     * @return void
     */
    public function testAControlParamDoesNotHideARealSource(): void
    {
        $result = $this->service()->getUploadedJson(
            [
                '_limit' => 10,
                'json'   => ['title' => 'kept'],
            ]
        );

        $this->assertIsArray($result, 'the json source must still route after the strip');
        $this->assertSame('kept', $result['title']);

    }//end testAControlParamDoesNotHideARealSource()


    /**
     * A json body is returned as an array.
     *
     * @return void
     */
    public function testJsonArrayInputIsReturnedAsAnArray(): void
    {
        $result = $this->service()->getUploadedJson(['json' => ['a' => 1, 'b' => 2]]);

        $this->assertSame(['a' => 1, 'b' => 2], $result);

    }//end testJsonArrayInputIsReturnedAsAnArray()


    /**
     * A json STRING body is decoded.
     *
     * @return void
     */
    public function testJsonStringInputIsDecoded(): void
    {
        $result = $this->service()->getUploadedJson(['json' => '{"a":1}']);

        $this->assertSame(['a' => 1], $result);

    }//end testJsonStringInputIsDecoded()


    /**
     * An uploaded JSON or YAML file is read and parsed; it wins over url and json.
     *
     * @return void
     */
    public function testAnUploadedFileIsReadAsJsonOrYaml(): void
    {
        $json = $this->upload(content: '{"title":"Zaak","properties":{"a":{"type":"string"}}}', type: 'application/json');
        $this->assertSame(
            ['title' => 'Zaak', 'properties' => ['a' => ['type' => 'string']]],
            $this->service()->getUploadedJson(['file' => $json, 'json' => '{"title":"ignored"}'])
        );

        $yaml = $this->upload(content: "title: Zaak\nversion: 2\n", type: 'application/x-yaml');
        $this->assertSame(['title' => 'Zaak', 'version' => 2], $this->service()->getUploadedJson(['file' => $yaml]));

        $sniffed = $this->upload(content: "title: Sniffed\n", type: '');
        $this->assertSame(['title' => 'Sniffed'], $this->service()->getUploadedJson(['file' => $sniffed]));

    }//end testAnUploadedFileIsReadAsJsonOrYaml()


    /**
     * A failed, empty, missing or unparsable upload answers 400, never a 500.
     *
     * @return void
     */
    public function testABadUploadIsRefusedWith400(): void
    {
        $cases = [
            'upload error' => ['error' => UPLOAD_ERR_PARTIAL] + $this->upload(content: '{}', type: 'application/json'),
            'no tmp file' => ['name' => 'x.json', 'tmp_name' => '/nonexistent/upload', 'error' => UPLOAD_ERR_OK],
            'empty' => $this->upload(content: '  ', type: 'application/json'),
            'bad json' => $this->upload(content: '{nope', type: 'application/json'),
            'bad yaml' => $this->upload(content: "a: [unclosed\n", type: 'application/yaml'),
            'scalar' => $this->upload(content: '42', type: 'application/json'),
            'no upload entry' => ['name' => 'x.json'],
        ];
        foreach ($cases as $name => $file) {
            $result = $this->service()->getUploadedJson(['file' => $file]);
            $this->assertInstanceOf(JSONResponse::class, $result, $name);
            $this->assertSame(400, $result->getStatus(), $name);
        }

    }//end testABadUploadIsRefusedWith400()


    /**
     * A temporary file shaped as the $_FILES entry of an upload.
     *
     * @param string $content The file content.
     * @param string $type    The declared media type.
     *
     * @return array<string, mixed> The upload entry.
     */
    private function upload(string $content, string $type): array
    {
        $path = tempnam(sys_get_temp_dir(), 'or-upload');
        file_put_contents($path, $content);
        register_shutdown_function(static fn () => @unlink($path));

        return ['name' => 'schema', 'type' => $type, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];

    }//end upload()


}//end class
