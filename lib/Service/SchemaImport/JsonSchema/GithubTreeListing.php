<?php

/**
 * Schema import: lists the JSON Schema files of a GitHub folder and reads its upstream version.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\JsonSchema;

use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * Reads a GitHub trees listing (one call) and the head commit of a `json-schema-tree` provider.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 */
class GithubTreeListing
{
    private const API = 'https://api.github.com/repos/';

    private const RAW = 'https://raw.githubusercontent.com/';

    /**
     * @param SchemaDocumentFetcher $fetcher Guarded, cached fetcher.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function __construct(private readonly SchemaDocumentFetcher $fetcher)
    {
    }//end __construct()

    /**
     * The schema files under the provider path, or the direct children of a folder.
     *
     * Items are `{id, label, kind, path}`: `folder` entries when no search term is given, `schema` files otherwise or inside a folder.
     *
     * @param SchemaProvider $provider The tree provider.
     * @param BrowseQuery    $query    Search term and folder.
     *
     * @return array<int, array<string, string>> The candidates.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function candidates(SchemaProvider $provider, BrowseQuery $query): array
    {
        $files = $this->files(provider: $provider);
        if ($query->query !== '') {
            $needle = strtolower($query->query);
            return $this->items(files: array_filter($files, static fn (string $file): bool => str_contains(strtolower($file), $needle)));
        }

        $prefix = '';
        if ($query->path !== '') {
            $prefix = $query->path . '/';
        }

        $inFolder = array_filter($files, static fn (string $file): bool => str_starts_with($file, $prefix));
        return $this->described(items: $this->folderListing(files: $inFolder, prefix: $prefix), provider: $provider);
    }//end candidates()

    /**
     * The items with the provider's readable description on each folder its `folderLabels` names by path.
     *
     * @param array<int, array<string, string>> $items    The folder listing.
     * @param SchemaProvider                    $provider The provider, whose config may carry `folderLabels`.
     *
     * @return array<int, array<string, string>>
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
     */
    private function described(array $items, SchemaProvider $provider): array
    {
        $labels = array_filter((array) ($provider->config['folderLabels'] ?? []), 'is_string');
        foreach ($items as $i => $item) {
            if ($item['kind'] === 'folder' && isset($labels[$item['path']]) === true) {
                $items[$i]['description'] = $labels[$item['path']];
            }
        }

        return $items;
    }//end described()

    /**
     * The direct children of a folder: its sub-folders first, then its schema files.
     *
     * @param array<int, string> $files  The files under the folder.
     * @param string             $prefix The folder path with a trailing slash, empty for the provider path.
     *
     * @return array<int, array<string, string>> The candidates.
     */
    private function folderListing(array $files, string $prefix): array
    {
        [$out, $folders] = [[], []];
        foreach ($files as $file) {
            $rest  = substr($file, strlen($prefix));
            $slash = strpos($rest, '/');
            if ($slash === false) {
                $out[] = $this->item(file: $file);
                continue;
            }

            $label = substr($rest, 0, $slash);
            $folders[$prefix . $label] = ['id' => $prefix . $label, 'label' => $label, 'kind' => 'folder', 'path' => $prefix . $label];
        }

        return array_merge(array_values($folders), $out);
    }//end folderListing()

    /**
     * Schema file paths relative to the provider path.
     *
     * @param SchemaProvider $provider The tree provider.
     *
     * @return array<int, string> Sorted relative paths of `*.json` files.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function files(SchemaProvider $provider): array
    {
        $tail     = 'git/trees/' . $this->ref(provider: $provider) . '?recursive=1';
        $document = $this->fetcher->get(provider: $provider, url: $this->apiUrl(provider: $provider, tail: $tail));
        $decoded  = json_decode($document->body, true);
        $base     = trim((string) ($provider->config['path'] ?? ''), '/');
        $prefix = '';
        if ($base !== '') {
            $prefix = $base . '/';
        }

        return $this->schemaPaths(tree: (array) ($decoded['tree'] ?? []), prefix: $prefix);
    }//end files()

    /**
     * The `*.json` blobs of a git tree under a prefix, relative to it and sorted.
     *
     * @param array<int, mixed> $tree   The tree entries.
     * @param string            $prefix The provider path with a trailing slash, empty for the root.
     *
     * @return array<int, string> The relative paths.
     */
    private function schemaPaths(array $tree, string $prefix): array
    {
        $files = [];
        foreach ($tree as $entry) {
            $path = (string) ($entry['path'] ?? '');
            if (($entry['type'] ?? '') === 'blob' && str_starts_with($path, $prefix) === true && str_ends_with($path, '.json') === true) {
                $files[] = substr($path, strlen($prefix));
            }
        }

        sort($files);
        return $files;
    }//end schemaPaths()

    /**
     * Where a listed file is fetched from: `fetchBase + path`, else the raw GitHub URL.
     *
     * @param SchemaProvider $provider The tree provider.
     * @param string         $file     Path relative to the provider path.
     *
     * @return string The URL.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function urlOf(SchemaProvider $provider, string $file): string
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $file)));
        $base    = (string) ($provider->config['fetchBase'] ?? '');
        if ($base !== '') {
            return rtrim($base, '/') . '/' . $encoded;
        }

        $path = trim((string) ($provider->config['path'] ?? ''), '/');
        if ($path !== '') {
            $path .= '/';
        }

        return self::RAW . $provider->config['repository'] . '/' . $this->ref(provider: $provider) . '/' . $path . $encoded;
    }//end urlOf()

    /**
     * Where a listed file is read from the repository itself, at the commit the listing came from.
     *
     * Used when the published site answers 404 for a file the repository lists.
     *
     * @param SchemaProvider $provider The tree provider.
     * @param string         $file     Path relative to the provider path.
     *
     * @return string The raw GitHub URL at the listed commit.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function repositoryUrlOf(SchemaProvider $provider, string $file): string
    {
        $commit  = $this->version(provider: $provider)->commit ?? $this->ref(provider: $provider);
        $encoded = implode('/', array_map('rawurlencode', explode('/', $file)));
        $path    = trim((string) ($provider->config['path'] ?? ''), '/');
        if ($path !== '') {
            $path .= '/';
        }

        return self::RAW . $provider->config['repository'] . '/' . rawurlencode($commit) . '/' . $path . $encoded;
    }//end repositoryUrlOf()

    /**
     * The head commit of the tracked ref as the upstream version (commit date and short SHA).
     *
     * @param SchemaProvider $provider The tree provider.
     *
     * @return UpstreamVersion The version.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function version(SchemaProvider $provider): UpstreamVersion
    {
        $url      = $this->apiUrl(provider: $provider, tail: 'commits/' . $this->ref(provider: $provider));
        $document = $this->fetcher->get(provider: $provider, url: $url);
        $commit   = (array) json_decode($document->body, true);
        $sha      = (string) ($commit['sha'] ?? '');
        $date     = substr((string) ($commit['commit']['committer']['date'] ?? ''), 0, 10);
        $record   = ['version' => trim($date . ' ' . substr($sha, 0, 7)), 'commit' => $sha];
        return new UpstreamVersion(record: $record + ['url' => $url, 'etag' => $document->etag, 'fetchedAt' => gmdate('c')]);
    }//end version()

    /**
     * @param array<int, string> $files Relative paths.
     *
     * @return array<int, array<string, string>> Schema items.
     */
    private function items(array $files): array
    {
        return array_map(fn (string $file): array => $this->item(file: $file), array_values($files));
    }//end items()

    /**
     * @param string $file Relative path.
     *
     * @return array<string, string> One schema candidate.
     */
    private function item(string $file): array
    {
        $label = (string) preg_replace('/(\.schema)?\.json$/', '', basename($file));
        return ['id' => $file, 'label' => $label, 'kind' => 'schema', 'path' => $file];
    }//end item()

    /**
     * @param SchemaProvider $provider The tree provider.
     * @param string         $tail     Path under `repos/<repository>/`.
     *
     * @return string The GitHub API URL.
     */
    private function apiUrl(SchemaProvider $provider, string $tail): string
    {
        return self::API . $provider->config['repository'] . '/' . $tail;
    }//end apiUrl()

    /**
     * @param SchemaProvider $provider The tree provider.
     *
     * @return string The tracked branch or tag.
     */
    private function ref(SchemaProvider $provider): string
    {
        return rawurlencode((string) ($provider->config['ref'] ?? 'main'));
    }//end ref()
}//end class
