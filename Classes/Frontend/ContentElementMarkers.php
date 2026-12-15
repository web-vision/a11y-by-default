<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Frontend;

/**
 * The HTML comments around every rendered content element in the frontend request of a page scan. The scan assigns
 * a finding inside them to the content element, whatever markup the templates of the site render.
 */
final class ContentElementMarkers
{
    /**
     * Set to true on the request of a scan with a valid {@see ScanSignature}.
     */
    public const REQUEST_ATTRIBUTE = 'a11y_by_default.content_element_markers';

    /**
     * The property of "tt_content.stdWrap" that makes the content element rendering reach the markers.
     */
    public const TYPOSCRIPT_PROPERTY = 'a11yByDefaultContentElementMarkers';

    private const MARKER_PATTERN = '#<!--/?a11y-ce:\d+-->#';

    public function wrap(string $content, int $contentElementUid): string
    {
        return sprintf('<!--a11y-ce:%1$d-->%2$s<!--/a11y-ce:%1$d-->', $contentElementUid, $content);
    }

    public function strip(string $content): string
    {
        return (string)preg_replace(self::MARKER_PATTERN, '', $content);
    }
}
