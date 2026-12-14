<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast\View;

use FGTCLB\A11yByDefault\ImageCheck\CheckResult;
use FGTCLB\A11yByDefault\ImageCheck\CheckScope;
use FGTCLB\A11yByDefault\ImageCheck\CheckSeverity;
use FGTCLB\A11yByDefault\ImageCheck\PageCheck\FindingDescriber;
use FGTCLB\A11yByDefault\ImageCheck\Rule\TextContrastCheck;
use FGTCLB\A11yByDefault\PageCheck\FindingPresentation;
use FGTCLB\A11yByDefault\TextContrast\TextContrastAnalysis;
use FGTCLB\A11yByDefault\TextContrast\TextContrastLabels;
use FGTCLB\A11yByDefault\TextContrast\TextLine;
use FGTCLB\A11yByDefault\TextContrast\UnmeasurableReason;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Finished, translated template variables for the full result view and the
 * compact hint row. Translation happens here, as for the page module panel, so
 * the templates need no request.
 *
 * A line's colour is deliberately not part of the model: for lines the
 * measurement could not handle it is only what the model claimed, and showing
 * it next to the measured values would present a guess as a result.
 */
final class ResultViewModelBuilder
{
    private const MODULE_LABELS = 'LLL:EXT:a11y_by_default/Resources/Private/Language/locallang.xlf:';

    public function __construct(private readonly FindingDescriber $describer) {}

    /**
     * Model of the full result view, including the preview with the boxes.
     *
     * @return array<string, mixed>
     */
    public function build(File $file, ?TextContrastAnalysis $analysis, bool $mayAnalyze, LanguageService $lang): array
    {
        return $this->model($file, $analysis, $mayAnalyze, $lang, true);
    }

    /**
     * Model of the compact hint row. It renders with every content element
     * form and never shows the preview, so it does not process the image.
     *
     * @return array<string, mixed>
     */
    public function buildRow(File $file, ?TextContrastAnalysis $analysis, bool $mayAnalyze, LanguageService $lang): array
    {
        return $this->model($file, $analysis, $mayAnalyze, $lang, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function model(File $file, ?TextContrastAnalysis $analysis, bool $mayAnalyze, LanguageService $lang, bool $withPreview): array
    {
        $model = [
            'fileUid' => $file->getUid(),
            'state' => 'unchecked',
            'previewUrl' => null,
            'noText' => false,
            'severity' => null,
            'variant' => 'info',
            'icon' => 'status-dialog-information',
            'severityLabel' => '',
            'summary' => $this->label($lang, 'textContrast.unchecked'),
            'lines' => [],
            'analyzedAt' => '',
            'mayAnalyze' => $mayAnalyze,
            'labels' => [
                'title' => $this->label($lang, 'textContrast.title'),
                'analyze' => $this->label($lang, 'textContrast.button.analyze'),
                'recheck' => $this->label($lang, 'textContrast.button.recheck'),
                'details' => $this->label($lang, 'textContrast.button.details'),
            ],
        ];
        if ($analysis === null || !$analysis->isCurrentFor($file)) {
            return $model;
        }

        $model['state'] = 'checked';
        // The template only shows the preview next to a current result.
        $model['previewUrl'] = $withPreview ? $this->previewUrl($file) : null;
        $model['noText'] = $analysis->lines === [];
        $model['severity'] = $analysis->severity->value;
        $model['variant'] = $this->variant($analysis->severity);
        $model['icon'] = $this->icon($analysis->severity);
        // Only a finding gets a level badge; "OK" is the summary itself.
        $model['severityLabel'] = $analysis->severity === CheckSeverity::OK || $analysis->lines === []
            ? ''
            : $this->severityText($analysis->severity, $lang);
        $model['summary'] = $this->summary($analysis, $lang);
        $model['lines'] = $this->lines($analysis, $lang);
        $model['analyzedAt'] = sprintf(
            $this->label($lang, 'textContrast.checkedAt'),
            BackendUtility::datetime($analysis->analyzedAt),
        );

        return $model;
    }

    /**
     * The numbered list carries the result; a preview that cannot be processed
     * (missing file on disk, storage without write access to its processing
     * folder) must not take the whole view down with it.
     */
    private function previewUrl(File $file): ?string
    {
        try {
            $url = $file->process(ProcessedFile::CONTEXT_IMAGEPREVIEW, ['width' => 600, 'height' => 600])->getPublicUrl();

            // The public URL is relative to the site root, not to /typo3/.
            return $url !== null ? PathUtility::getAbsoluteWebPath($url) : null;
        } catch (\Exception) {
            return null;
        }
    }

    private function summary(TextContrastAnalysis $analysis, LanguageService $lang): string
    {
        if ($analysis->lines === []) {
            return $this->label($lang, 'textContrast.noText');
        }
        if ($analysis->severity === CheckSeverity::OK) {
            return $this->label($lang, 'textContrast.ok');
        }

        $worst = $analysis->weakestRatio();

        return $this->describer->describe(
            new CheckResult(
                TextContrastCheck::IDENTIFIER,
                $analysis->fileUid,
                null,
                CheckScope::FILE,
                $analysis->severity,
                '',
                ['count' => $analysis->countAtOverallLevel(), 'worst' => $worst],
            ),
            $lang,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(TextContrastAnalysis $analysis, LanguageService $lang): array
    {
        $separator = $this->label($lang, 'format.decimalSeparator');
        $width = max(1, $analysis->imageWidth);
        $height = max(1, $analysis->imageHeight);

        $lines = [];
        foreach ($analysis->lines as $index => $line) {
            $failShare = $line->measurement !== null ? $this->percent($line->measurement->failShare) : null;
            $lines[] = [
                'number' => $index + 1,
                'text' => $line->text,
                'ratio' => $line->measurement !== null ? RatioFormatter::format($line->measurement->worst, $separator) : null,
                'failShare' => $failShare,
                'failShareLabel' => $failShare !== null ? sprintf($this->label($lang, 'textContrast.failShare'), $failShare) : null,
                'severity' => $line->severity->value,
                'variant' => $this->variant($line->severity),
                'icon' => $this->icon($line->severity),
                'severityLabel' => $this->severityLabel($line, $lang),
                'isLogo' => $line->isLogo,
                'unmeasurableLabel' => $line->reason !== null ? $this->unmeasurableLabel($line->reason, $lang) : null,
                'left' => round($line->box->x1 / $width * 100, 2),
                'top' => round($line->box->y1 / $height * 100, 2),
                'width' => round(($line->box->x2 - $line->box->x1) / $width * 100, 2),
                'height' => round(($line->box->y2 - $line->box->y1) / $height * 100, 2),
            ];
        }

        return $lines;
    }

    /**
     * A single weak strip in a long line must not read as 0 %, nor a single
     * passing strip as 100 %.
     */
    private function percent(float $share): int
    {
        $percent = (int)round($share * 100);
        if ($share > 0.0 && $share < 1.0) {
            return max(1, min(99, $percent));
        }

        return $percent;
    }

    private function severityLabel(TextLine $line, LanguageService $lang): string
    {
        if ($line->isLogo) {
            return $this->label($lang, 'textContrast.logo');
        }

        return $line->severity === CheckSeverity::OK
            ? $this->label($lang, 'textContrast.ok')
            : $this->severityText($line->severity, $lang);
    }

    /**
     * Badge colour: the impact levels of the page module panel, green for OK.
     */
    private function variant(CheckSeverity $severity): string
    {
        if ($severity === CheckSeverity::OK) {
            return 'success';
        }

        return preg_replace('/^text-bg-/', '', FindingPresentation::forCheckSeverity($severity->value)['badge']) ?? 'secondary';
    }

    private function unmeasurableLabel(UnmeasurableReason $reason, LanguageService $lang): string
    {
        return $this->label($lang, 'textContrast.unmeasurable.' . $reason->value);
    }

    /**
     * The level as text, so the badge never carries it by colour alone.
     */
    private function severityText(CheckSeverity $severity, LanguageService $lang): string
    {
        return $lang->sL(self::MODULE_LABELS . FindingPresentation::forCheckSeverity($severity->value)['labelKey']);
    }

    private function icon(CheckSeverity $severity): string
    {
        return $severity === CheckSeverity::OK ? 'status-dialog-ok' : FindingPresentation::forCheckSeverity($severity->value)['icon'];
    }

    private function label(LanguageService $lang, string $key): string
    {
        return $lang->sL(TextContrastLabels::FILE . $key);
    }
}
