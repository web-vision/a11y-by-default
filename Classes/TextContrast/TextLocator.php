<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\Exception\TextLocatorAnswerInvalidException;

use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use FGTCLB\A11yByDefault\Vision\VisionServiceFactory;

final class TextLocator
{
    private const SCHEMA_NAME = 'image_text_lines';

    private const PROMPT = 'Locate every piece of visible text in this image, one entry per line of text. The image is %1$d x %2$d pixels. Give each bounding box as absolute pixel coordinates [x1, y1, x2, y2] of this image (origin top left), tight around the glyphs; for rotated text use the axis-aligned box around the rotated glyphs. Give the fill colour of the glyphs as #RRGGBB (not an outline or shadow colour). Set is_logo to true only for text that is part of a logo or brand mark. Return an empty list if there is no text.';

    public function __construct(private readonly VisionServiceFactory $visionServiceFactory) {}

    public function locate(VisionPayload $payload): LocatorResult
    {
        $result = $this->visionServiceFactory->getStructured()->generateStructured(
            $payload->data,
            $payload->mimeType,
            sprintf(self::PROMPT, $payload->width, $payload->height),
            self::schema(),
            self::SCHEMA_NAME,
        );

        // Without a text list the answer says nothing about the image; stored,
        // it would read as "No text found". Single malformed entries are
        // dropped instead, so one bad line does not cost the whole (paid) check.
        $texts = $result->data['texts'] ?? null;
        if (!is_array($texts) || !array_is_list($texts)) {
            throw new TextLocatorAnswerInvalidException('The vision model answered without a list of texts.', 1797261005);
        }

        $lines = [];
        foreach ($texts as $entry) {
            $line = $this->parseEntry($entry, $payload);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return new LocatorResult($lines, $result->provider, $result->model);
    }

    private function parseEntry(mixed $entry, VisionPayload $payload): ?LocatedLine
    {
        if (!is_array($entry) || !is_string($entry['text'] ?? null)) {
            return null;
        }
        $box = Box::fromArray($entry['bbox'] ?? null)?->clampTo($payload->width, $payload->height);
        if ($box === null) {
            return null;
        }
        $color = $entry['color'] ?? null;

        return new LocatedLine(
            $entry['text'],
            $box,
            is_string($color) ? Rgb::fromHex($color) : null,
            ($entry['is_logo'] ?? false) === true,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['texts'],
            'properties' => [
                'texts' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['text', 'bbox', 'color', 'is_logo'],
                        'properties' => [
                            'text' => ['type' => 'string'],
                            'bbox' => ['type' => 'array', 'items' => ['type' => 'integer']],
                            'color' => ['type' => 'string'],
                            'is_logo' => ['type' => 'boolean'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
