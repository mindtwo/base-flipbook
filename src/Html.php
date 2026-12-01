<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

/**
 * Renders the viewer markup for any PHP platform. The header with the download link and the text
 * version are rendered on the server, so screen readers, search engines and visitors without
 * JavaScript get the content, also when the viewer fails to load.
 */
final class Html
{
    private const DOWNLOAD_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 4v11M7.5 10.5L12 15l4.5-4.5M5 19h14"/></svg>';

    /**
     * heading_level (2 to 6, default 2) fits the page headings of the text version into the outline
     * of the page around the flipbook.
     *
     * @param  array{
     *     id?: string,
     *     class?: string,
     *     title?: string,
     *     pdf_url?: string|null,
     *     pdf_size?: string|null,
     *     hash_key?: string|null,
     *     heading_level?: int,
     *     lang?: string,
     * }  $options
     */
    public static function viewer(Manifest $manifest, string $manifestUrl, array $options = []): string
    {
        $lang = self::lang($options['lang'] ?? 'de');
        $title = ($options['title'] ?? '') !== '' ? (string) $options['title'] : $manifest->title;
        $attributes = [
            'class' => trim('mt-flipbook '.($options['class'] ?? '')),
            'id' => $options['id'] ?? null,
            'data-flipbook-src' => $manifestUrl,
            'data-title' => $title,
            'data-pdf' => $options['pdf_url'] ?? null,
            'data-pdf-size' => ($options['pdf_url'] ?? null) ? ($options['pdf_size'] ?? null) : null,
            'data-hash-key' => $options['hash_key'] ?? null,
        ];

        $html = '<div'.self::attributes($attributes).'><div class="mt-flipbook__header">';
        $html .= $title !== '' ? '<p class="mt-flipbook__title">'.self::e($title).'</p>' : '';

        if (! empty($options['pdf_url'])) {
            $html .= '<a class="mt-flipbook__download" href="'.self::e($options['pdf_url']).'" download>'.self::DOWNLOAD_ICON
                .'<span class="mt-flipbook__download-label">'.self::e($lang['download']).'</span>'
                .'<span class="mt-flipbook__download-size">'.self::e((string) ($options['pdf_size'] ?? '')).'</span></a>';
        }

        $html .= '</div><section class="mt-flipbook__text" data-flipbook-text hidden aria-label="'.self::e($lang['text'].': '.$title).'">';
        $heading = 'h'.min(6, max(2, (int) ($options['heading_level'] ?? 2)));

        foreach ($manifest->pages as $page) {
            $html .= '<article data-page="'.$page['number'].'"><'.$heading.'>'.self::e($lang['page'].' '.$page['number']).'</'.$heading.'>';
            $paragraphs = array_filter(explode("\n\n", $page['text']), fn (string $p): bool => trim($p) !== '');
            foreach ($paragraphs ?: [$lang['no_text']] as $paragraph) {
                $html .= '<p>'.self::e($paragraph).'</p>';
            }
            $html .= '</article>';
        }

        return $html.'</section></div>';
    }

    /**
     * Shown while a flipbook is not converted yet: the PDF stays reachable.
     *
     * @param  array{id?: string, class?: string, title?: string, pdf_url?: string|null, pdf_size?: string|null, processing?: bool, lang?: string}  $options
     */
    public static function placeholder(array $options): string
    {
        $lang = self::lang($options['lang'] ?? 'de');
        $title = $options['title'] ?? '';
        $html = '<div'.self::attributes([
            'class' => trim('mt-flipbook mt-flipbook--placeholder '.($options['class'] ?? '')),
            'id' => $options['id'] ?? null,
        ]).'><p class="mt-flipbook__notice">';
        $html .= self::e(($options['processing'] ?? false) ? sprintf($lang['processing'], $title) : $title);

        if (! empty($options['pdf_url'])) {
            $label = $lang['download'].(empty($options['pdf_size']) ? '' : ' ('.$options['pdf_size'].')');
            $html .= ' <a href="'.self::e($options['pdf_url']).'" download>'.self::e($label).'</a>';
        }

        return $html.'</p></div>';
    }

    /**
     * Script and stylesheet tags for the published viewer files.
     */
    public static function assets(string $baseUrl, ?string $version = null): string
    {
        $version ??= Assets::version();
        $base = rtrim($baseUrl, '/');

        return '<link rel="stylesheet" href="'.self::e("{$base}/flipbook.css?v={$version}").'">'
            .'<script src="'.self::e("{$base}/flipbook.js?v={$version}").'" defer></script>';
    }

    /**
     * E.g. "2,6 MB"; '' for 0 bytes, an unknown size (e.g. offloaded media) that is not shown.
     */
    public static function fileSize(int $bytes, string $lang = 'de'): string
    {
        if ($bytes <= 0) {
            return '';
        }

        [$decimal, $thousands] = str_starts_with($lang, 'de') ? [',', '.'] : ['.', ','];

        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1, $decimal, $thousands).' MB'
            : number_format(max(1, $bytes / 1024), 0, $decimal, $thousands).' KB';
    }

    /**
     * @return array{text: string, page: string, no_text: string, processing: string, download: string}
     */
    private static function lang(string $locale): array
    {
        return str_starts_with(strtolower($locale), 'de')
            ? ['text' => 'Textversion', 'page' => 'Seite', 'no_text' => 'Diese Seite enthält keinen Text.', 'processing' => '%s wird gerade vorbereitet und ist in Kürze als Blätteransicht verfügbar.', 'download' => 'PDF herunterladen']
            : ['text' => 'Text version', 'page' => 'Page', 'no_text' => 'This page contains no text.', 'processing' => '%s is being prepared and will be available as a flipbook shortly.', 'download' => 'Download PDF'];
    }

    /**
     * @param  array<string, string|null>  $attributes
     */
    private static function attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            if ($value !== null && $value !== '') {
                $html .= ' '.$name.'="'.self::e($value).'"';
            }
        }

        return $html;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
