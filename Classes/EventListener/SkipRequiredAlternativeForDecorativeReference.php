<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\EventListener;

use FGTCLB\FileRequiredAttributes\Event\PostRequiredFieldCheckEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;

/**
 * Takes the alternative text out of the required columns of an image reference marked as decorative, so
 * fgtclb/file-required-attributes does not hide it. Registered by attribute, because Services.yaml is loaded
 * after Services.php and would replace a tagged definition set there. The event class is only named, never
 * loaded, so the listener is inert where that extension is not installed.
 */
#[AsEventListener(
    identifier: 'a11y-by-default/skip-required-alternative-for-decorative-reference',
    event: PostRequiredFieldCheckEvent::class,
)]
final class SkipRequiredAlternativeForDecorativeReference
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function __invoke(PostRequiredFieldCheckEvent $event): void
    {
        $requiredColumns = $event->getRequiredColumns();
        if (!in_array('alternative', $requiredColumns, true) || !$this->isDecorative($event)) {
            return;
        }

        $event->setRequiredColumns(array_values(array_diff($requiredColumns, ['alternative'])));
    }

    private function isDecorative(PostRequiredFieldCheckEvent $event): bool
    {
        $data = $event->getData();
        if (array_key_exists('tx_a11ybydefault_decorative', $data)) {
            return (int)$data['tx_a11ybydefault_decorative'] === 1;
        }

        // The datamap of an import, the list module or a command line call may leave the toggle out. Versions
        // of the extension that tell the id of the reference allow to read the stored flag.
        if (!method_exists($event, 'getRecordId')) {
            return false;
        }
        $recordId = $event->getRecordId();

        return is_int($recordId) && $this->isStoredDecorative($recordId);
    }

    private function isStoredDecorative(int $referenceUid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        // The check runs before a reference is saved visible, so a hidden one has to be found too.
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);

        $flag = $queryBuilder
            ->select('tx_a11ybydefault_decorative')
            ->from('sys_file_reference')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($referenceUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne();

        return (int)$flag === 1;
    }
}
