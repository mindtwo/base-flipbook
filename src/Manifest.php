<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

use JsonException;

/**
 * The flipbook.json read by the viewer. Image paths are relative to the manifest; width and height
 * give the proportions of the pages (the first page image in pixels).
 *
 * @phpstan-type Page array{number: int, src: string, srcset: string, text: string}
 */
final class Manifest
{
    public const FILENAME = 'flipbook.json';

    /**
     * @param  list<Page>  $pages
     */
    public function __construct(
        public readonly string $title,
        public readonly int $width,
        public readonly int $height,
        public readonly bool $tagged,
        public readonly array $pages,
    ) {}

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * @return array{title: string, width: int, height: int, tagged: bool, pages: list<Page>}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'width' => $this->width,
            'height' => $this->height,
            'tagged' => $this->tagged,
            'pages' => $this->pages,
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function fromJson(string $json): ?self
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data) || ! isset($data['pages']) || ! is_array($data['pages'])) {
            return null;
        }

        $pages = [];
        foreach ($data['pages'] as $page) {
            if (is_array($page) && isset($page['src'])) {
                $pages[] = [
                    'number' => (int) ($page['number'] ?? count($pages) + 1),
                    'src' => (string) $page['src'],
                    'srcset' => (string) ($page['srcset'] ?? ''),
                    'text' => (string) ($page['text'] ?? ''),
                ];
            }
        }

        return new self(
            (string) ($data['title'] ?? ''),
            (int) ($data['width'] ?? 595),
            (int) ($data['height'] ?? 842),
            (bool) ($data['tagged'] ?? false),
            $pages,
        );
    }
}
