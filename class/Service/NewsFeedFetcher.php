<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — NewsFeedFetcher
 *
 * Default NewsFeedFetcherInterface: fetches an admin-configured RSS URL and
 * parses its <channel><item> entries.
 *
 * HTTPS only (rejected before any request), short timeout, requests made
 * through HttpClient. Node access is null-safe and failures always throw
 * \RuntimeException, since feeds don't guarantee every field.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

require_once __DIR__ . '/../Http/HttpClient.php';

class NewsFeedFetcher implements NewsFeedFetcherInterface
{
    private const TIMEOUT_SECONDS = 8;

    /** Hard cap on parsed items — defends against a pathologically large feed. */
    private const MAX_ITEMS = 20;

    private readonly HttpClientInterface $http;

    public function __construct(?HttpClientInterface $http = null)
    {
        $this->http = $http ?? new HttpClient();
    }

    public function fetch(string $url): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new \RuntimeException('Refused to fetch a non-HTTPS news feed URL.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \RuntimeException('Invalid news feed URL.');
        }

        try {
            $response = $this->http->send(new HttpRequest(
                $url,
                headers: ['User-Agent' => 'FanUpdateRedux-NewsFeed'],
                timeoutSeconds: self::TIMEOUT_SECONDS,
                connectTimeoutSeconds: self::TIMEOUT_SECONDS,
            ));
        } catch (HttpException $e) {
            throw new \RuntimeException('Could not connect to news feed: ' . $e->getMessage(), 0, $e);
        }

        if (!$response->isSuccess()) {
            throw new \RuntimeException('News feed request failed with HTTP status ' . $response->status . '.');
        }

        return $this->parseFeed($response->body);
    }

    /** @return array<int, array{title: string, link: string, date: string, description: string}> */
    private function parseFeed(string $xml): array
    {
        $doc              = new \DOMDocument();
        $previousSetting  = libxml_use_internal_errors(true);
        $loaded           = $doc->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        if (!$loaded) {
            throw new \RuntimeException('Could not parse news feed XML.');
        }

        $channels = $doc->getElementsByTagName('channel');
        if ($channels->length === 0) {
            return [];
        }

        $channel = $channels->item(0);
        if (!$channel instanceof \DOMElement) {
            return [];
        }

        $items = [];
        foreach ($channel->getElementsByTagName('item') as $itemNode) {
            if (count($items) >= self::MAX_ITEMS) {
                break;
            }

            // The Dashboard links to this, so no "javascript:" or other schemes.
            $link = $this->firstChildText($itemNode, 'link');

            $items[] = [
                'title'       => $this->firstChildText($itemNode, 'title'),
                'link'        => preg_match('!^https?://!i', $link) ? $link : '',
                'date'        => $this->firstChildText($itemNode, 'pubDate'),
                'description' => $this->firstChildText($itemNode, 'description'),
            ];
        }

        return $items;
    }

    private function firstChildText(\DOMElement $parent, string $tagName): string
    {
        $nodes = $parent->getElementsByTagName($tagName);

        return $nodes->length > 0 ? trim((string) $nodes->item(0)?->nodeValue) : '';
    }
}
