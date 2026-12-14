<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\FileName;

final class FileNameConventionAnalyzer
{
    private const GENERIC_NAMES = [
        'image',
        'img',
        'picture',
        'pic',
        'photo',
        'foto',
        'bild',
        'screenshot',
        'bildschirmfoto',
        'untitled',
        'unbenannt',
        'grafik',
        'graphic',
        'background',
        'hintergrund',
        'banner',
        'header',
        'thumbnail',
        'thumb',
    ];

    public function analyze(string $fileName): ?FileNameConventionPattern
    {
        $baseName = pathinfo($fileName, PATHINFO_FILENAME);

        if ($this->isCameraGenerated($baseName)) {
            return FileNameConventionPattern::CAMERA;
        }

        if ($this->isNumericOnly($baseName)) {
            return FileNameConventionPattern::NUMERIC;
        }

        if ($this->isRandomHash($baseName)) {
            return FileNameConventionPattern::HASH;
        }

        if ($this->isGenericName($baseName)) {
            return FileNameConventionPattern::GENERIC;
        }

        return null;
    }

    private function isCameraGenerated(string $baseName): bool
    {
        if (preg_match('/^(IMG|DSC[FN]?|DCIM|MVI|MOV|VID|WP_|GOPR|GP|SAM_|P\d{2,})[\W_]?\d+$/i', $baseName)) {
            return true;
        }

        if (preg_match('/^\d{8}[\W_]\d{4,6}$/', $baseName)) {
            return true;
        }

        return false;
    }

    private function isRandomHash(string $baseName): bool
    {
        return (bool)preg_match('/^[a-f0-9\-]{8,}$/i', $baseName);
    }

    private function isGenericName(string $baseName): bool
    {
        $normalized = strtolower(trim($baseName));

        return in_array($normalized, self::GENERIC_NAMES, true);
    }

    private function isNumericOnly(string $baseName): bool
    {
        return (bool)preg_match('/^\d+$/', $baseName);
    }
}
