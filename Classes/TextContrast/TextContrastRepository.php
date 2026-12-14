<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\TextContrast;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

use Doctrine\DBAL\ParameterType;
use FGTCLB\A11yByDefault\Exception\TextContrastResultCorruptException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Database\ConnectionPool;

#[Autoconfigure(public: true)]
class TextContrastRepository
{
    private const TABLE = 'tx_a11ybydefault_text_contrast';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * UPDATE first, INSERT only if no row was touched, and on a unique
     * violation UPDATE again. MySQL/MariaDB report the rows a UPDATE
     * *changed*, not the rows it *found*: with identical values it returns 0
     * although the row exists. Two checks of the same file running at once
     * both see 0 rows as well. Either case would end in a unique violation,
     * which the controller would report as a failed analysis (502) although
     * the result is stored.
     */
    public function save(TextContrastAnalysis $analysis): void
    {
        $values = [
            'sha1' => $analysis->sha1,
            'file_mtime' => $analysis->fileModificationTime,
            'severity' => $analysis->severity->value,
            'details' => json_encode($analysis->detailsToArray(), JSON_THROW_ON_ERROR),
            'tstamp' => $analysis->analyzedAt,
        ];

        if ($this->update($analysis->fileUid, $values) > 0) {
            return;
        }

        try {
            $this->connectionPool->getConnectionForTable(self::TABLE)->insert(
                self::TABLE,
                ['file_uid' => $analysis->fileUid] + $values,
                ['file_uid' => ParameterType::INTEGER, 'file_mtime' => ParameterType::INTEGER, 'tstamp' => ParameterType::INTEGER],
            );
        } catch (UniqueConstraintViolationException) {
            $this->update($analysis->fileUid, $values);
        }
    }

    public function findByFileUid(int $fileUid): ?TextContrastAnalysis
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $row = $queryBuilder->select('*')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('file_uid', $queryBuilder->createNamedParameter($fileUid, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        try {
            return TextContrastAnalysis::fromRow($row);
        } catch (TextContrastResultCorruptException $exception) {
            $this->logger->warning('Ignoring corrupt stored text contrast analysis', ['fileUid' => $fileUid, 'exception' => $exception]);

            return null;
        }
    }

    /**
     * The stored result belongs to the file; without the file nobody can see it again, so it must not stay.
     */
    public function deleteByFileUid(int $fileUid): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->delete(
            self::TABLE,
            ['file_uid' => $fileUid],
            ['file_uid' => ParameterType::INTEGER],
        );
    }

    /**
     * @param array<string, int|string> $values
     */
    private function update(int $fileUid, array $values): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->update(self::TABLE)
            ->where($queryBuilder->expr()->eq('file_uid', $queryBuilder->createNamedParameter($fileUid, ParameterType::INTEGER)));
        foreach ($values as $column => $value) {
            $queryBuilder->set($column, $value);
        }

        return (int)$queryBuilder->executeStatement();
    }
}
