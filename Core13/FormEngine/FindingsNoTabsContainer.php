<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Core13\FormEngine;

use FGTCLB\A11yByDefault\FormEngine\Container\ContentElementFindingsBox;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\Container\NoTabsContainer;

/**
 * The core NoTabsContainer of TYPO3 13 with the image findings of the content element above it, see
 * ContentElementFindingsResolver. Not shared: FormEngine sets the data of every node on its instance.
 */
#[Autoconfigure(public: true, shared: false)]
class FindingsNoTabsContainer extends NoTabsContainer
{
    public function __construct(
        private readonly ContentElementFindingsBox $box,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        return $this->box->prepend(parent::render(), $this->data, $GLOBALS['BE_USER'], $GLOBALS['LANG']);
    }
}
