<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Box;
use FGTCLB\A11yByDefault\TextContrast\Measurement\LineMeasurement;
use FGTCLB\A11yByDefault\TextContrast\Measurement\Rgb;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * $reason is set exactly when $measurement is null.
 */
#[Exclude]
final readonly class TextLine
{
    public function __construct(
        public string $text,
        public Box $box,
        public ?Rgb $color,
        public bool $isLogo,
        public ?LineMeasurement $measurement,
        public ?UnmeasurableReason $reason,
        public CheckSeverity $severity,
    ) {}

    /**
     * @return array{text: string, bbox: list<int>, color: ?string, isLogo: bool, worst: ?float, best: ?float, failShare: ?float, reason: ?string, severity: string}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'bbox' => $this->box->toArray(),
            'color' => $this->color?->toHex(),
            'isLogo' => $this->isLogo,
            'worst' => $this->measurement !== null ? round($this->measurement->worst, 4) : null,
            'best' => $this->measurement !== null ? round($this->measurement->best, 4) : null,
            'failShare' => $this->measurement !== null ? round($this->measurement->failShare, 4) : null,
            'reason' => $this->reason?->value,
            'severity' => $this->severity->value,
        ];
    }

    /**
     * The strip count is not persisted, so a restored measurement reports 0.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $box = Box::fromArray($data['bbox'] ?? null);
        $severity = is_string($data['severity'] ?? null) ? CheckSeverity::tryFrom($data['severity']) : null;
        if ($box === null || $severity === null || !is_string($data['text'] ?? null) || !is_bool($data['isLogo'] ?? null)) {
            return null;
        }

        $color = null;
        if (isset($data['color'])) {
            $color = is_string($data['color']) ? Rgb::fromHex($data['color']) : null;
            if ($color === null) {
                return null;
            }
        }

        $reason = null;
        if (isset($data['reason'])) {
            $reason = is_string($data['reason']) ? UnmeasurableReason::tryFrom($data['reason']) : null;
            if ($reason === null) {
                return null;
            }
        }

        $measurement = null;
        if ($reason === null) {
            if (!is_numeric($data['worst'] ?? null) || !is_numeric($data['best'] ?? null) || !is_numeric($data['failShare'] ?? null)) {
                return null;
            }
            $measurement = new LineMeasurement((float)$data['worst'], (float)$data['best'], (float)$data['failShare'], 0);
        }

        return new self($data['text'], $box, $color, $data['isLogo'], $measurement, $reason, $severity);
    }
}
